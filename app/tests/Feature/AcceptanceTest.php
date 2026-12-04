<?php

namespace Tests\Feature;

use App\Enums\AcceptanceStatus;
use App\Enums\ForumProcessedAction;
use App\Enums\ForumThreadLabel;
use App\Enums\OutboxStatus;
use App\Filament\Admin\Resources\Projects\Pages\ProjectAcceptance as AdminProjectAcceptance;
use App\Filament\Client\Resources\Projects\Pages\ProjectAcceptance;
use App\Models\AcceptanceSubmission;
use App\Models\ForumThread;
use App\Models\Pic;
use App\Models\PrdVersion;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AcceptanceTest extends TestCase
{
    use RefreshDatabase;

    protected Project $project;

    protected Pic $pic;

    protected User $admin;

    protected PrdVersion $sealed;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, SuperAdminSeeder::class]);
        $this->admin = User::query()->where('email', 'superadmin@gmail.com')->firstOrFail();

        $this->project = Project::factory()->create();
        $this->pic = Pic::factory()->for($this->project->client)->create();
        $this->project->pics()->attach($this->pic);

        $version = $this->project->currentPrdVersion();
        $feature = $version->prdFeatures()->create(['title' => 'Unggah bukti bayar', 'position' => 1]);
        $variable = $feature->prdVariables()->create(['name' => 'Ukuran file', 'position' => 1]);
        $variable->prdValues()->create(['value_label' => '≤ 10 MB', 'decision' => 'tersimpan', 'position' => 1]);
        $variable->prdValues()->create(['value_label' => '> 10 MB', 'decision' => 'ditolak', 'position' => 2]);
        $version->prdFeatures()->create(['title' => 'Laporan', 'position' => 2])
            ->prdVariables()->create(['name' => 'Periode', 'position' => 1])
            ->prdValues()->create(['value_label' => 'bulanan', 'decision' => 'tampil total', 'position' => 1]);
        $version->prdScopeItems()->create(['type' => 'tidak_dikerjakan', 'text' => 'Mobile.', 'position' => 1]);
        $version->refreshDerivedState();
        $version->sendForReview();
        $version->proposeFinal();
        $version->fresh()->approveByPic($this->pic, $this->pic->user, (string) $version->fresh()->content_sha256, '127.0.0.1', 'PHPUnit');
        $version->fresh()->approveByAdmin($this->admin, (string) $version->fresh()->content_sha256, '127.0.0.1', 'PHPUnit');
        $this->sealed = $version->fresh();
    }

    private function featureKey(string $title): string
    {
        return $this->sealed->prdFeatures()->where('title', $title)->value('lineage_key');
    }

    private function submit(array $overrides = []): AcceptanceSubmission
    {
        return AcceptanceSubmission::submit($this->project, $this->admin, [
            'name' => 'Milestone 1',
            'feature_lineage_keys' => [$this->featureKey('Unggah bukti bayar')],
            'staging_url' => 'https://staging.contoh.id',
            'access_notes' => 'Login demo@contoh.id',
            ...$overrides,
        ]);
    }

    private function asPic(): void
    {
        Filament::setCurrentPanel('client');
        $this->actingAs($this->pic->user, 'client');
    }

    public function test_admin_submits_features_with_link_notes_and_evidence(): void
    {
        Storage::fake('local');
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin, 'web');
        $acKey = $this->sealed->prdFeatures()->first()->prdVariables()->first()->prdValues()->first()->lineage_key;
        $undoRepeaterFake = Repeater::fake();

        Livewire::test(AdminProjectAcceptance::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('submitAcceptance')->table(), [
                'name' => 'Milestone 1',
                'feature_lineage_keys' => [$this->featureKey('Unggah bukti bayar')],
                'staging_url' => 'https://staging.contoh.id',
                'access_notes' => 'Menu Keuangan → Bukti Bayar',
                'evidences' => [[
                    'ac_lineage_key' => $acKey,
                    'files' => [UploadedFile::fake()->image('bukti.png')],
                    'note' => 'Tersimpan dengan hash.',
                ]],
            ])
            ->assertHasNoFormErrors();

        $undoRepeaterFake();

        $submission = AcceptanceSubmission::query()->sole();
        $this->assertSame(AcceptanceStatus::Menunggu, $submission->status);
        $this->assertSame(5, (int) $submission->period_days);
        $this->assertTrue($submission->deadline_at->equalTo($submission->notified_at->copy()->addWeekdays(5)));
        $this->assertSame(2, $submission->acceptanceCriteria()->count());

        $evidence = $submission->evidences()->sole();
        $this->assertSame($acKey, $evidence->ac_lineage_key);
        $this->assertSame(hash('sha256', Storage::disk('local')->get($evidence->file->path)), $evidence->file->sha256);
    }

    public function test_feature_waiting_for_response_cannot_be_submitted_again(): void
    {
        $this->submit();

        $this->expectException(ValidationException::class);
        $this->submit(['name' => 'Milestone 2']);
    }

    public function test_pic_accepts_a_submission(): void
    {
        $submission = $this->submit();
        $this->asPic();

        Livewire::test(ProjectAcceptance::class, ['record' => $this->project->getKey()])
            ->assertSee('Milestone 1')
            ->callAction(TestAction::make('acceptSubmission')->table($submission));

        $submission->refresh();
        $this->assertSame(AcceptanceStatus::Diterima, $submission->status);
        $this->assertTrue($submission->respondedByPic->is($this->pic));
    }

    public function test_rejection_must_point_at_an_ac_with_a_reason(): void
    {
        $submission = $this->submit();
        $acKey = $submission->acceptanceCriteria()->last()->lineage_key;
        $this->asPic();
        $undoRepeaterFake = Repeater::fake();

        Livewire::test(ProjectAcceptance::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('rejectSubmission')->table($submission), ['rejections' => [['ac_lineage_key' => $acKey, 'reason' => null]]])
            ->assertHasFormErrors(['rejections.0.reason']);

        Livewire::test(ProjectAcceptance::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('rejectSubmission')->table($submission), ['rejections' => [['ac_lineage_key' => $acKey, 'reason' => 'File 12 MB tetap tersimpan.']]])
            ->assertHasNoFormErrors();

        $undoRepeaterFake();

        $submission->refresh();
        $this->assertSame(AcceptanceStatus::Ditolak, $submission->status);
        $this->assertSame($acKey, $submission->acceptanceRejections()->sole()->ac_lineage_key);

        $this->expectException(ValidationException::class);
        $this->submit(['name' => 'Ulang'])->reject($this->pic, [['ac_lineage_key' => $this->featureKey('Laporan'), 'reason' => 'x']]);
    }

    public function test_rejected_submission_is_resubmitted_as_a_new_round_of_the_same_milestone(): void
    {
        $first = $this->submit();
        $first->reject($this->pic, [['ac_lineage_key' => $first->acceptanceCriteria()->first()->lineage_key, 'reason' => 'Gagal.']]);
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin, 'web');

        Livewire::test(AdminProjectAcceptance::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('resubmit')->table($first), ['fix_notes' => null])
            ->assertHasFormErrors(['fix_notes']);

        Livewire::test(AdminProjectAcceptance::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('resubmit')->table($first), ['fix_notes' => 'Validasi ukuran diperbaiki.'])
            ->assertHasNoFormErrors();

        $second = AcceptanceSubmission::query()->whereKeyNot($first->getKey())->sole();

        $this->assertTrue($second->milestone->is($first->milestone));
        $this->assertSame(1, $this->project->milestones()->count());
        $this->assertSame(2, $second->roundNumber());
        $this->assertSame('Validasi ukuran diperbaiki.', $second->fix_notes);
        $this->assertSame($first->staging_url, $second->staging_url);
        $this->assertSame(AcceptanceStatus::Menunggu, $second->status);
        $this->assertSame(AcceptanceStatus::Ditolak, $first->fresh()->status);
        $this->assertSame(1, $first->acceptanceRejections()->count());
        $this->assertFalse($first->fresh()->isLatestRound());

        $this->expectException(\LogicException::class);
        $first->fresh()->resubmit($this->admin, ['staging_url' => 'https://x.id', 'fix_notes' => 'lagi']);
    }

    public function test_silence_becomes_deemed_acceptance_at_the_deadline_not_at_job_time(): void
    {
        $submission = $this->submit();
        $deadline = $submission->deadline_at;

        $this->assertSame(0, AcceptanceSubmission::processDeemedAcceptance($deadline->copy()->subMinute()));
        $this->assertSame(1, AcceptanceSubmission::processDeemedAcceptance($deadline->copy()->addHours(3)));

        $submission->refresh();
        $this->assertSame(AcceptanceStatus::DeemedAccepted, $submission->status);
        $this->assertTrue($submission->responded_at->equalTo($deadline));
    }

    public function test_undelivered_notice_never_becomes_deemed_acceptance(): void
    {
        $submission = $this->submit();
        $submission->update(['notification_status' => OutboxStatus::Gagal]);

        $this->assertSame(0, AcceptanceSubmission::processDeemedAcceptance($submission->deadline_at->copy()->addDay()));
        $this->assertSame(AcceptanceStatus::Menunggu, $submission->fresh()->status);
    }

    public function test_other_projects_submissions_are_not_visible_to_the_pic(): void
    {
        $this->submit();
        $other = Project::factory()->create();
        $this->asPic();

        $this->get(route('filament.client.resources.projects.acceptance', ['record' => $other]))->assertNotFound();
    }

    public function test_bonus_requests_are_delivered_as_extras_and_never_block_acceptance(): void
    {
        $bonus = ForumThread::start($this->project, $this->pic->user, 'Ekspor Excel', ForumThreadLabel::Kebutuhan, 'Tolong.');
        $bonus->process(ForumProcessedAction::Bonus, null, ['Tombol ekspor menghasilkan file .xlsx']);
        $paid = ForumThread::start($this->project, $this->pic->user, 'Modul gudang', ForumThreadLabel::Kebutuhan, 'Tolong.');
        $paid->process(ForumProcessedAction::ChangeRequest, 'Estimasi 5 hari.', ['Laporan bisa diekspor'], 5_000_000);

        $this->assertSame([$bonus->getKey()], AcceptanceSubmission::deliverableBonusThreads($this->project)->pluck('id')->all());

        $submission = $this->submit(['extra_thread_ids' => [$bonus->getKey()]]);
        $extra = $submission->acceptanceExtras()->sole();

        $this->assertSame([], AcceptanceSubmission::deliverableBonusThreads($this->project)->pluck('id')->all());

        $this->asPic();

        Livewire::test(ProjectAcceptance::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('noteExtra')->table($submission), ['extra_id' => $extra->getKey(), 'note' => 'Kolom tanggal kurang.'])
            ->assertHasNoFormErrors()
            ->callAction(TestAction::make('acceptSubmission')->table($submission));

        $this->assertSame('Kolom tanggal kurang.', $extra->fresh()->client_note);
        $this->assertSame(AcceptanceStatus::Diterima, $submission->fresh()->status);
    }

    public function test_request_kept_for_a_later_phase_cannot_be_delivered(): void
    {
        $later = ForumThread::start($this->project, $this->pic->user, 'Aplikasi mobile', ForumThreadLabel::Kebutuhan, 'Tolong.');
        $later->process(ForumProcessedAction::OutOfScope, 'Fase 2.');

        $this->expectException(ValidationException::class);
        $this->submit(['extra_thread_ids' => [$later->getKey()]]);
    }

    public function test_bonus_only_submission_after_all_features_are_accepted(): void
    {
        $this->submit(['feature_lineage_keys' => [$this->featureKey('Unggah bukti bayar'), $this->featureKey('Laporan')]])->accept($this->pic);
        $bonus = ForumThread::start($this->project, $this->pic->user, 'Tombol cetak', ForumThreadLabel::Kebutuhan, 'Tolong.');
        $bonus->process(ForumProcessedAction::Bonus, null, ['Tombol Cetak menghasilkan PDF A4']);
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin, 'web');

        Livewire::test(AdminProjectAcceptance::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('submitAcceptance')->table(), [
                'name' => 'Bonus cetak',
                'extra_thread_ids' => [$bonus->getKey()],
                'staging_url' => 'https://staging.contoh.id',
            ])
            ->assertHasNoFormErrors();

        $submission = AcceptanceSubmission::query()->where('status', AcceptanceStatus::Menunggu)->sole();
        $this->assertFalse($submission->hasAcceptanceCriteria());
        $this->assertNull($submission->milestone->payment_term_id);

        $this->asPic();
        Livewire::test(ProjectAcceptance::class, ['record' => $this->project->getKey()])
            ->assertActionHidden(TestAction::make('rejectSubmission')->table($submission))
            ->callAction(TestAction::make('acceptSubmission')->table($submission));

        $this->assertSame(AcceptanceStatus::Diterima, $submission->fresh()->status);
        $this->assertNotNull($submission->fresh()->bast());
    }

    public function test_submission_needs_a_feature_or_a_bonus(): void
    {
        $this->expectException(ValidationException::class);
        $this->submit(['feature_lineage_keys' => []]);
    }
}
