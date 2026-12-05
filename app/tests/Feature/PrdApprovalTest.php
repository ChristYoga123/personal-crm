<?php

namespace Tests\Feature;

use App\Enums\ApprovalParty;
use App\Enums\ForumThreadLabel;
use App\Enums\PrdVersionStatus;
use App\Filament\Admin\Resources\Projects\Pages\ManageProjectPrd;
use App\Filament\Client\Resources\Projects\Pages\ViewProjectPrd;
use App\Models\ForumThread;
use App\Models\Pic;
use App\Models\PrdVersion;
use App\Models\Project;
use App\Models\User;
use App\Services\Sealing;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PrdApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected Project $project;

    protected Pic $pic;

    protected User $admin;

    protected PrdVersion $version;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, SuperAdminSeeder::class]);
        $this->admin = User::query()->where('email', 'superadmin@gmail.com')->firstOrFail();

        $this->project = Project::factory()->create();
        $this->pic = Pic::factory()->for($this->project->client)->create();
        $this->project->pics()->attach($this->pic);

        $this->version = $this->project->currentPrdVersion();
        $feature = $this->version->prdFeatures()->create(['title' => 'Unggah bukti bayar', 'position' => 1]);
        $variable = $feature->prdVariables()->create(['name' => 'Ukuran file', 'position' => 1]);
        $variable->prdValues()->create(['value_label' => '≤ 10 MB', 'decision' => 'tersimpan beserta hash', 'position' => 1]);
        $variable->prdValues()->create(['value_label' => '> 10 MB', 'decision' => 'ditolak dengan pesan "maks 10 MB"', 'position' => 2]);
        $this->version->prdScopeItems()->create(['type' => 'tidak_dikerjakan', 'text' => 'Aplikasi mobile.', 'position' => 1]);
        $this->version->refreshDerivedState();
        $this->version->sendForReview();
    }

    private function asPic(): void
    {
        Filament::setCurrentPanel('client');
        $this->actingAs($this->pic->user, 'client');
    }

    private function asAdmin(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin, 'web');
    }

    private function approveAsPic(): void
    {
        $this->version->refresh()->approveByPic($this->pic, $this->pic->user, (string) $this->version->content_sha256, '10.0.0.1', 'PHPUnit');
    }

    public function test_canonical_json_is_stable_regardless_of_key_order(): void
    {
        $this->assertSame('{"a":1,"b":{"c":"é/x","d":[2,1]}}', Sealing::canonicalJson(['b' => ['d' => [2, 1], 'c' => 'é/x'], 'a' => 1]));
        $this->assertSame(Sealing::canonicalJson(Sealing::prdPayload($this->version)), Sealing::canonicalJson(Sealing::prdPayload($this->version->fresh())));
    }

    public function test_propose_final_is_blocked_by_open_comments_questions_and_requests(): void
    {
        $this->version->addComment($this->pic->user, 'Belum jelas.');
        ForumThread::start($this->project, $this->pic->user, 'Ekspor Excel', ForumThreadLabel::Kebutuhan, 'Tolong.');

        $blockers = $this->version->fresh()->finalBlockers();

        $this->assertContains('1 komentar belum ditandai selesai.', $blockers);
        $this->assertContains('1 permintaan klien belum diputuskan.', $blockers);

        $this->expectException(ValidationException::class);
        $this->version->fresh()->proposeFinal();
    }

    public function test_skipping_the_gate_lets_an_incomplete_prd_be_proposed_final(): void
    {
        $feature = $this->version->prdFeatures()->create(['title' => 'Laporan', 'position' => 99]);
        $feature->prdVariables()->create(['name' => 'Periode', 'position' => 1])->prdValues()->create(['value_label' => 'tahunan', 'position' => 1]);
        $this->version->refreshDerivedState();

        $this->assertContains('1 nilai belum diputuskan.', $this->version->fresh()->finalBlockers());

        $this->project->update(['skip_prd_gate' => true]);

        $this->assertSame([], $this->version->fresh()->finalBlockers());
    }

    public function test_admin_proposes_final_and_the_content_is_hashed(): void
    {
        $this->asAdmin();

        Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()])
            ->callAction('proposeFinal');

        $version = $this->version->fresh();
        $this->assertSame(PrdVersionStatus::KandidatFinal, $version->status);
        $this->assertSame(Sealing::hash($version->payload_json), $version->content_sha256);
    }

    public function test_pic_must_tick_the_statement_and_approval_is_recorded_once(): void
    {
        $this->version->proposeFinal();
        $this->asPic();

        Livewire::test(ViewProjectPrd::class, ['record' => $this->project->getKey()])
            ->callAction('approve', ['accepted' => false])
            ->assertHasFormErrors(['accepted']);

        $this->assertSame(0, $this->version->approvals()->count());

        Livewire::test(ViewProjectPrd::class, ['record' => $this->project->getKey()])
            ->callAction('approve', ['accepted' => true])
            ->assertHasNoFormErrors();

        $approval = $this->version->approvals()->sole();
        $this->assertSame(ApprovalParty::Pic, $approval->party);
        $this->assertTrue($approval->pic->is($this->pic));
        $this->assertSame($this->version->fresh()->content_sha256, $approval->content_sha256);
        $this->assertSame(hash('sha256', PrdVersion::ConsentText), $approval->consent_text_sha256);
        $this->assertNotNull($approval->ip);
        $this->assertNotNull($approval->chain_hash);

        $this->approveAsPic();
        $this->assertSame(1, $this->version->approvals()->count());
    }

    public function test_approval_with_a_stale_hash_is_rejected(): void
    {
        $this->version->proposeFinal();

        $this->expectException(ValidationException::class);
        $this->version->fresh()->approveByPic($this->pic, $this->pic->user, str_repeat('a', 64), '127.0.0.1', 'PHPUnit');
    }

    public function test_admin_cannot_approve_before_the_pic(): void
    {
        $this->version->proposeFinal();

        $this->expectException(ValidationException::class);
        $this->version->fresh()->approveByAdmin($this->admin, (string) $this->version->fresh()->content_sha256, '127.0.0.1', 'PHPUnit');
    }

    public function test_admin_approval_seals_the_version_and_records_baseline_one(): void
    {
        $this->version->proposeFinal();
        $this->approveAsPic();
        $this->asAdmin();

        Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()])
            ->callAction('approveAndSeal');

        $version = $this->version->fresh();
        $this->assertSame(PrdVersionStatus::Tersegel, $version->status);
        $this->assertSame('v1.0', $version->label);
        $this->assertNull($version->prev_chain_hash);
        $this->assertSame(Sealing::chainHash(null, $version->content_sha256), $version->chain_hash);
        $this->assertSame(Sealing::Valid, Sealing::verify($version));
        $this->assertSame(2, $version->validApprovals()->count());

        $baseline = $this->project->baselines()->sole();
        $this->assertSame(1, (int) $baseline->number);
        $this->assertTrue($baseline->prdVersion->is($version));
    }

    public function test_second_seal_chains_to_the_first_and_tampering_is_detected(): void
    {
        $this->version->proposeFinal();
        $this->approveAsPic();
        $this->version->fresh()->approveByAdmin($this->admin, (string) $this->version->fresh()->content_sha256, '127.0.0.1', 'PHPUnit');
        $first = $this->version->fresh();

        $second = $first->createNextDraft();
        $this->assertSame(PrdVersionStatus::Tersegel, $first->fresh()->status);
        $second->prdScopeItems()->create(['type' => 'fase_berikutnya', 'text' => 'Laporan ekspor.', 'position' => 2]);
        $second->sendForReview();
        $second->proposeFinal();
        $second->fresh()->approveByPic($this->pic, $this->pic->user, (string) $second->fresh()->content_sha256, '127.0.0.1', 'PHPUnit');
        $second->fresh()->approveByAdmin($this->admin, (string) $second->fresh()->content_sha256, '127.0.0.1', 'PHPUnit');
        $second->refresh();

        $this->assertSame('v2.0', $second->label);
        $this->assertSame($first->chain_hash, $second->prev_chain_hash);
        $this->assertSame(Sealing::Valid, Sealing::verify($second));
        $this->assertSame(2, $this->project->baselines()->count());

        DB::table('prd_versions')->where('id', $first->getKey())->update(['payload_json' => $first->payload_json.' ']);
        $this->assertSame(Sealing::ContentMismatch, Sealing::verify($first->fresh()));

        DB::table('prd_versions')->where('id', $first->getKey())->update(['status' => PrdVersionStatus::Superseded->value]);
        $this->assertSame(Sealing::ChainBroken, Sealing::verify($second->fresh()));
    }

    public function test_pic_revokes_with_a_reason_and_a_new_version_is_needed(): void
    {
        $this->version->proposeFinal();
        $this->approveAsPic();
        $this->asPic();

        Livewire::test(ViewProjectPrd::class, ['record' => $this->project->getKey()])
            ->callAction('revokeApproval', ['reason' => null])
            ->assertHasFormErrors(['reason']);

        Livewire::test(ViewProjectPrd::class, ['record' => $this->project->getKey()])
            ->callAction('revokeApproval', ['reason' => 'Ada AC yang keliru.'])
            ->assertHasNoFormErrors();

        $old = $this->version->fresh();
        $this->assertSame(PrdVersionStatus::Superseded, $old->status);
        $this->assertNotNull($old->approvals()->sole()->revoked_at);
        $this->assertSame(PrdVersionStatus::Draf, $this->project->prd->fresh()->currentVersion->status);
    }

    public function test_one_pic_is_enough_and_other_pics_see_who_approved(): void
    {
        $other = Pic::factory()->for($this->project->client)->create(['name' => 'Bayu']);
        $this->project->pics()->attach($other);
        $this->version->proposeFinal();
        $this->approveAsPic();

        Filament::setCurrentPanel('client');
        $this->actingAs($other->user, 'client');

        Livewire::test(ViewProjectPrd::class, ['record' => $this->project->getKey()])
            ->assertSee('Disetujui oleh '.$this->pic->name)
            ->assertActionHidden('approve');
    }

    public function test_candidate_cannot_be_edited(): void
    {
        $this->version->proposeFinal();

        $this->assertFalse($this->version->fresh()->isEditable());
    }
}
