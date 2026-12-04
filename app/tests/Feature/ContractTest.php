<?php

namespace Tests\Feature;

use App\Enums\ContractVersionStatus;
use App\Enums\PaymentTermType;
use App\Filament\Admin\Pages\ClauseLibrary;
use App\Filament\Admin\Resources\Projects\Pages\ProjectContract as AdminProjectContract;
use App\Filament\Client\Resources\Projects\Pages\ProjectContract;
use App\Models\Clause;
use App\Models\ContractVersion;
use App\Models\Pic;
use App\Models\Project;
use App\Models\Setting;
use App\Models\User;
use App\Services\Sealing;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Livewire\Livewire;
use Tests\TestCase;

class ContractTest extends TestCase
{
    use RefreshDatabase;

    protected Project $project;

    protected Pic $pic;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, SuperAdminSeeder::class]);
        $this->admin = User::query()->where('email', 'superadmin@gmail.com')->firstOrFail();
        Setting::put(Setting::BusinessProfile, ['name' => 'Yoga Studio', 'address' => 'Jl. Kaliurang 5, Sleman', 'signer' => 'Yoga', 'signer_title' => 'Pemilik']);

        $this->project = Project::factory()->create(['name' => 'Portal Toko', 'contract_value' => 40_000_000, 'start_date' => '2027-01-04', 'end_date' => '2027-03-26']);
        $this->project->paymentTerms()->create(['label' => 'Uang muka', 'percent' => 30, 'type' => PaymentTermType::Dp, 'position' => 1]);
        $this->project->paymentTerms()->create(['label' => 'Milestone 1', 'percent' => 70, 'type' => PaymentTermType::Milestone, 'position' => 2]);
        $this->pic = Pic::factory()->for($this->project->client)->create(['name' => 'Rina']);
        $this->project->pics()->attach($this->pic);
    }

    private function sealPrd(): void
    {
        $version = $this->project->currentPrdVersion();
        $version->prdFeatures()->create(['title' => 'Login', 'position' => 1, 'payment_term_id' => $this->project->paymentTerms()->where('type', PaymentTermType::Milestone)->value('id')])
            ->prdVariables()->create(['name' => 'Kata sandi', 'position' => 1])
            ->prdValues()->create(['value_label' => 'benar', 'decision' => 'masuk', 'position' => 1]);
        $version->prdScopeItems()->create(['type' => 'tidak_dikerjakan', 'text' => 'Aplikasi mobile.', 'position' => 1]);
        $version->refreshDerivedState();
        $version->sendForReview();
        $version->proposeFinal();
        $version->fresh()->approveByPic($this->pic, $this->pic->user, (string) $version->fresh()->content_sha256, '127.0.0.1', 'PHPUnit');
        $version->fresh()->approveByAdmin($this->admin, (string) $version->fresh()->content_sha256, '127.0.0.1', 'PHPUnit');
    }

    private function readyDraft(): ContractVersion
    {
        $this->sealPrd();
        $draft = ContractVersion::startFor($this->project);
        $draft->updateDraft(['client_title' => 'Direktur', 'client_address' => 'Jl. Malioboro 1', 'city' => 'Yogyakarta']);

        return $draft->fresh();
    }

    private function sealed(): ContractVersion
    {
        $draft = $this->readyDraft();
        $draft->send();
        $draft->approveByPic($this->pic, $this->pic->user, (string) $draft->content_sha256, '127.0.0.1', 'PHPUnit');
        $draft->approveByAdmin($this->admin, (string) $draft->content_sha256, '127.0.0.1', 'PHPUnit');

        return $draft->fresh();
    }

    public function test_contract_needs_a_sealed_prd(): void
    {
        $this->expectException(ValidationException::class);

        ContractVersion::startFor($this->project);
    }

    public function test_draft_comes_from_the_library_and_required_clauses_need_a_reason_to_drop(): void
    {
        $this->sealPrd();
        $draft = ContractVersion::startFor($this->project);

        $this->assertSame(Clause::query()->count(), $draft->contractClauses()->count());
        $this->assertGreaterThan(10, Clause::query()->count());

        $portfolio = $draft->contractClauses()->whereRelation('clauseVersion.clause', 'code', 'PSL-20')->sole();
        $draft->setClauseUsed($portfolio, false);
        $this->assertSame('Tidak dipakai', $portfolio->fresh()->waived_reason);

        $scope = $draft->contractClauses()->whereRelation('clauseVersion.clause', 'code', 'PSL-03')->sole();

        try {
            $draft->setClauseUsed($scope, false);
            $this->fail('Pasal wajib tanpa alasan seharusnya ditolak.');
        } catch (ValidationException) {
            $this->assertNull($scope->fresh()->waived_reason);
        }
    }

    public function test_admin_page_shows_the_draft_with_clause_toggles_and_blockers(): void
    {
        $this->sealPrd();

        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin, 'web');

        $page = Livewire::test(AdminProjectContract::class, ['record' => $this->project->getKey()])
            ->callAction('startContract')
            ->assertSee('Sebelum dikirim ke klien')
            ->assertSee('Pasal 1 · Para Pihak')
            ->assertSee('Tidak dipakai');

        $portfolio = $this->project->contract()->latestVersion()->contractClauses()->whereRelation('clauseVersion.clause', 'code', 'PSL-20')->sole();

        $page->callAction('toggleClause', arguments: ['id' => $portfolio->getKey(), 'used' => true, 'required' => false])
            ->assertHasNoActionErrors();

        $this->assertNotNull($portfolio->fresh()->waived_reason);

        Filament::setCurrentPanel('client');
        $this->actingAs($this->pic->user, 'client');

        Livewire::test(ProjectContract::class, ['record' => $this->project->getKey()])
            ->assertSee('Kontrak belum dikirim');
    }

    public function test_sending_is_blocked_by_empty_fields_and_terms_not_totalling_100(): void
    {
        $this->sealPrd();
        $draft = ContractVersion::startFor($this->project);
        $this->project->paymentTerms()->where('type', PaymentTermType::Milestone)->update(['percent' => 60]);

        $blockers = implode(' ', $draft->sendBlockers());

        $this->assertStringContainsString('100%', $blockers);
        $this->assertStringContainsString('PSL-01', $blockers);

        $this->expectException(ValidationException::class);
        $draft->send();
    }

    public function test_sent_contract_is_frozen_hashed_and_bound_to_the_prd(): void
    {
        $draft = $this->readyDraft();
        $draft->send();

        $this->assertSame(ContractVersionStatus::Review, $draft->status);
        $this->assertNotEmpty($draft->number);
        $this->assertSame(Sealing::hash(Sealing::canonicalJson($draft->payload_json)), $draft->content_sha256);
        $this->assertSame($this->project->latestSealedPrdVersion()->chain_hash, $draft->payload_json['annexes'][0]['prd_chain_hash']);

        $scope = collect($draft->payload_json['clauses'])->firstWhere('code', 'PSL-03');
        $this->assertStringContainsString($this->project->latestSealedPrdVersion()->chain_hash, $scope['text']);
        $termsClause = collect($draft->payload_json['clauses'])->firstWhere('code', 'PSL-06');
        $this->assertStringContainsString('Rp 28.000.000', $termsClause['text']);
        $this->assertSame(1, $this->project->contractsNeedingClientCount());
    }

    public function test_client_approves_then_admin_seals_and_bast_gets_its_contract_basis(): void
    {
        $draft = $this->readyDraft();
        $draft->send();

        Filament::setCurrentPanel('client');
        $this->actingAs($this->pic->user, 'client');

        Livewire::test(ProjectContract::class, ['record' => $this->project->getKey()])
            ->callAction('approveContract', ['accepted' => true])
            ->assertHasNoActionErrors();

        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin, 'web');

        Livewire::test(AdminProjectContract::class, ['record' => $this->project->getKey()])
            ->callAction('approveAndSeal')
            ->assertNotified('Kontrak tersegel');

        $sealed = $draft->fresh();

        $this->assertSame(ContractVersionStatus::Tersegel, $sealed->status);
        $this->assertSame(Sealing::chainHash(null, $sealed->content_sha256), $sealed->chain_hash);
        $this->assertTrue($this->project->hasSealedContract());
        $this->assertTrue($this->project->baselines()->where('contract_version_id', $sealed->getKey())->exists());

        $this->expectException(LogicException::class);
        $sealed->update(['number' => 'X']);
    }

    public function test_client_asks_for_changes_and_the_contract_goes_back_to_draft(): void
    {
        $draft = $this->readyDraft();
        $draft->send();
        $draft->approveByPic($this->pic, $this->pic->user, (string) $draft->content_sha256, '127.0.0.1', 'PHPUnit');

        Filament::setCurrentPanel('client');
        $this->actingAs($this->pic->user, 'client');

        Livewire::test(ProjectContract::class, ['record' => $this->project->getKey()])
            ->callAction('requestRevision', ['reason' => 'Denda telat bayar terlalu besar.'])
            ->assertHasNoActionErrors();

        $draft->refresh();

        $this->assertSame(ContractVersionStatus::Draf, $draft->status);
        $this->assertSame('Denda telat bayar terlalu besar.', $draft->revision_note);
        $this->assertNull($draft->picApproval());
        $this->assertSame(1, $draft->approvals()->whereNotNull('revoked_at')->count());
    }

    public function test_library_changes_do_not_touch_a_sealed_contract_and_verification_works(): void
    {
        $sealed = $this->sealed();
        $original = collect($sealed->payload_json['clauses'])->firstWhere('code', 'PSL-17')['text'];

        Clause::query()->where('code', 'PSL-17')->sole()->revise('Teks hukum yang baru.');

        $this->assertSame($original, collect($sealed->fresh()->payload_json['clauses'])->firstWhere('code', 'PSL-17')['text']);

        $this->get(route('verify.show', ['hash' => $sealed->chain_hash]))->assertSee('Asli &amp; utuh', false)->assertSee('Perjanjian Kerja Sama');

        $payload = $sealed->payload_json;
        $payload['commercials']['contract_value'] = 1;
        DB::table('contract_versions')->where('id', $sealed->getKey())->update(['payload_json' => json_encode($payload)]);

        $this->get(route('verify.show', ['hash' => $sealed->chain_hash]))->assertSee('Isi tidak cocok');
    }

    public function test_amendment_chains_to_the_sealed_contract(): void
    {
        $first = $this->sealed();
        $amendment = $first->amend();
        $amendment->updateDraft(['city' => 'Sleman']);
        $amendment->send();
        $amendment->approveByPic($this->pic, $this->pic->user, (string) $amendment->content_sha256, '127.0.0.1', 'PHPUnit');
        $amendment->approveByAdmin($this->admin, (string) $amendment->content_sha256, '127.0.0.1', 'PHPUnit');

        $this->assertSame(ContractVersionStatus::Superseded, $first->fresh()->status);
        $this->assertSame($first->chain_hash, $amendment->prev_chain_hash);
        $this->assertSame('AMANDEMEN', $amendment->payload_json['doc_type']);
        $this->assertSame($first->number.'-A1', $amendment->number);
        $this->assertSame(Sealing::Valid, Sealing::verifyContract($amendment->fresh()));
        $this->assertSame(Sealing::Valid, Sealing::verifyContract($first->fresh()));
    }

    public function test_print_view_is_for_admin_and_the_projects_pic_only_after_sending(): void
    {
        $draft = $this->readyDraft();

        $this->actingAs($this->admin, 'web');
        $this->get(route('documents.contract', $draft))->assertOk()->assertSee('DRAF')->assertSee('Pasal 1');

        auth('web')->logout();
        $this->actingAs($this->pic->user, 'client');
        $this->get(route('documents.contract', $draft))->assertNotFound();

        $draft->send();
        $this->get(route('documents.contract', $draft))->assertOk()->assertSee($draft->fresh()->number);
    }

    public function test_editing_a_library_clause_makes_a_new_version(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin, 'web');

        $page = Livewire::test(ClauseLibrary::class);
        $clause = Clause::query()->where('code', 'PSL-09')->sole();

        $page->callAction(TestAction::make('editClause')->table($clause), [
            'title' => 'Kerahasiaan',
            'is_required' => false,
            'risk_level' => 'rendah',
            'body' => 'Teks kerahasiaan baru.',
            'reviewed_by' => 'Budi, S.H.',
        ])->assertHasNoActionErrors();

        $clause->refresh();

        $this->assertSame(2, $clause->currentVersion->version);
        $this->assertSame('Budi, S.H.', $clause->currentVersion->reviewed_by);
        $this->assertSame(2, $clause->clauseVersions()->count());
    }

    public function test_a_sealed_prd_revision_becomes_lampiran_a_without_an_amendment(): void
    {
        $contract = $this->sealed();
        $this->assertFalse($contract->hasNewerPrd());

        $revision = $this->project->latestSealedPrdVersion()->createNextDraft();
        $revision->prdScopeItems()->create(['type' => 'tidak_dikerjakan', 'text' => 'Integrasi printer.', 'position' => 2]);
        $revision->refreshDerivedState();
        $revision->sendForReview();
        $revision->proposeFinal();
        $revision->fresh()->approveByPic($this->pic, $this->pic->user, (string) $revision->fresh()->content_sha256, '127.0.0.1', 'PHPUnit');
        $revision->fresh()->approveByAdmin($this->admin, (string) $revision->fresh()->content_sha256, '127.0.0.1', 'PHPUnit');

        $contract = $contract->fresh();
        $this->assertTrue($contract->hasNewerPrd());
        $this->assertTrue($contract->effectivePrdVersion()->is($revision));
        $this->assertSame(ContractVersionStatus::Tersegel, $contract->status);

        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin);

        Livewire::test(AdminProjectContract::class, ['record' => $this->project->getKey()])
            ->assertSee('Lampiran A berlaku:')
            ->assertSee('PRD '.$revision->fresh()->label)
            ->assertSee('tanpa amandemen');
    }
}
