<?php

namespace Tests\Feature;

use App\Enums\ClientQuestionStatus;
use App\Enums\ForumProcessedAction;
use App\Enums\ForumThreadLabel;
use App\Enums\ForumThreadStatus;
use App\Enums\PrdVersionStatus;
use App\Filament\Admin\Resources\Projects\Pages\ProjectDiscussion;
use App\Filament\Admin\Resources\Projects\Pages\ProjectRequests as AdminProjectRequests;
use App\Filament\Client\Resources\Projects\Pages\ListProjects;
use App\Filament\Client\Resources\Projects\Pages\ProjectRequests;
use App\Filament\Client\Resources\Projects\Pages\ViewProjectPrd;
use App\Models\ClientQuestion;
use App\Models\Comment;
use App\Models\ForumThread;
use App\Models\Pic;
use App\Models\PrdValue;
use App\Models\PrdVersion;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ClientDiscussionTest extends TestCase
{
    use RefreshDatabase;

    protected Project $project;

    protected Pic $pic;

    protected PrdVersion $version;

    protected PrdValue $askedValue;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, SuperAdminSeeder::class]);

        $this->project = Project::factory()->create();
        $this->pic = Pic::factory()->for($this->project->client)->create();
        $this->project->pics()->attach($this->pic);

        $this->version = $this->project->currentPrdVersion();
        $feature = $this->version->prdFeatures()->create(['title' => 'Unggah bukti bayar', 'position' => 1]);
        $variable = $feature->prdVariables()->create(['name' => 'Ukuran file', 'question' => 'Berapa batas ukurannya?', 'position' => 1]);
        $variable->prdValues()->create(['value_label' => '≤ 10 MB', 'decision' => 'tersimpan', 'position' => 1]);
        $this->askedValue = $variable->prdValues()->create(['value_label' => '> 10 MB', 'position' => 2]);
        ClientQuestion::query()->create([
            'prd_value_id' => $this->askedValue->getKey(),
            'options' => ['Ditolak dengan pesan', 'Dikompres otomatis'],
            'status' => ClientQuestionStatus::Terbuka,
        ]);
        $this->version->prdScopeItems()->create(['type' => 'tidak_dikerjakan', 'text' => 'Aplikasi mobile.', 'position' => 1]);
        $this->version->refreshDerivedState();
    }

    private function actAsPic(): void
    {
        Filament::setCurrentPanel('client');
        $this->actingAs($this->pic->user, 'client');
    }

    private function actAsAdmin(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs(User::query()->where('email', 'superadmin@gmail.com')->firstOrFail(), 'web');
    }

    public function test_pic_only_sees_assigned_projects(): void
    {
        $other = Project::factory()->create();
        $this->actAsPic();

        Livewire::test(ListProjects::class)
            ->assertCanSeeTableRecords([$this->project])
            ->assertCanNotSeeTableRecords([$other]);

        $this->get(route('filament.client.resources.projects.prd', ['record' => $other]))->assertNotFound();
    }

    public function test_revoked_pic_loses_the_project(): void
    {
        $this->project->pics()->updateExistingPivot($this->pic->getKey(), ['revoked_at' => now()]);
        $this->actAsPic();

        Livewire::test(ListProjects::class)->assertCanNotSeeTableRecords([$this->project]);
    }

    public function test_draft_is_hidden_from_the_client(): void
    {
        $this->actAsPic();

        Livewire::test(ViewProjectPrd::class, ['record' => $this->project->getKey()])
            ->assertSee('PRD belum dikirim')
            ->assertDontSee('Unggah bukti bayar');
    }

    public function test_pic_comments_on_any_part_of_a_version_in_review(): void
    {
        $this->version->sendForReview();
        $this->actAsPic();

        $variable = $this->askedValue->prdVariable;

        Livewire::test(ViewProjectPrd::class, ['record' => $this->project->getKey()])
            ->assertSee('Unggah bukti bayar')
            ->callAction(TestAction::make('comment')->arguments(['type' => 'prd_variable', 'id' => $variable->getKey()]), ['body' => 'Bagaimana kalau 20 MB?'])
            ->assertHasNoFormErrors();

        $comment = Comment::query()->sole();

        $this->assertTrue($comment->commentable->is($variable));
        $this->assertSame($variable->lineage_key, $comment->target_lineage_key);
        $this->assertTrue($comment->author->is($this->pic->user));
    }

    public function test_pic_cannot_comment_on_a_part_of_another_version(): void
    {
        $this->version->sendForReview();
        $foreign = Project::factory()->create()->currentPrdVersion()->prdFeatures()->create(['title' => 'Lain', 'position' => 1]);
        $this->actAsPic();

        try {
            Livewire::test(ViewProjectPrd::class, ['record' => $this->project->getKey()])
                ->callAction(TestAction::make('comment')->arguments(['type' => 'prd_feature', 'id' => $foreign->getKey()]), ['body' => 'x']);
        } catch (\Throwable) {
            // Resolving a part outside this version aborts the action.
        }

        $this->assertSame(0, Comment::query()->count());
    }

    public function test_pic_answers_a_question_and_the_next_draft_uses_it_as_the_decision(): void
    {
        $this->version->sendForReview();
        $this->actAsPic();

        Livewire::test(ViewProjectPrd::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('answer')->arguments(['value' => $this->askedValue->getKey()]), ['option' => 'Dikompres otomatis'])
            ->assertHasNoFormErrors();

        $question = $this->askedValue->clientQuestion->fresh();
        $this->assertSame(ClientQuestionStatus::Dijawab, $question->status);
        $this->assertTrue($question->answeredByPic->is($this->pic));

        $next = $this->version->fresh()->createNextDraft();
        $copied = PrdValue::query()
            ->where('lineage_key', $this->askedValue->lineage_key)
            ->whereRelation('prdVariable.prdFeature', 'prd_version_id', $next->getKey())
            ->sole();

        $this->assertSame('Dikompres otomatis', $copied->decision);
        $this->assertTrue($copied->decidedByPic?->is($this->pic) ?? $copied->decided_by_pic_id === $this->pic->getKey());
    }

    public function test_free_text_answer_is_required_without_an_option(): void
    {
        $this->version->sendForReview();
        $this->actAsPic();

        Livewire::test(ViewProjectPrd::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('answer')->arguments(['value' => $this->askedValue->getKey()]), ['option' => null, 'text' => null])
            ->assertHasFormErrors(['text']);
    }

    public function test_admin_replies_and_resolves_a_comment(): void
    {
        $this->version->sendForReview();
        $comment = $this->version->addComment($this->pic->user, 'Kenapa 10 MB?', $this->askedValue);
        $this->actAsAdmin();

        Livewire::test(ProjectDiscussion::class, ['record' => $this->project->getKey()])
            ->assertCanSeeTableRecords([$comment])
            ->callTableAction('reply', $comment, ['body' => 'Batas server kami.'])
            ->callTableAction('resolve', $comment);

        $this->assertSame('Batas server kami.', $comment->replies()->sole()->body);
        $this->assertNotNull($comment->fresh()->resolved_at);
    }

    public function test_pic_submits_a_request_and_admin_decides_it(): void
    {
        $this->actAsPic();

        Livewire::test(ProjectRequests::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('submitRequest')->table(), [
                'title' => 'Tambah ekspor Excel',
                'body' => 'Kami perlu ekspor laporan.',
            ])
            ->assertHasNoFormErrors();

        $thread = ForumThread::query()->sole();
        $this->assertSame(ForumThreadLabel::Kebutuhan, $thread->label);
        $this->assertSame(1, $thread->forumPosts()->count());

        Livewire::test(ProjectRequests::class, ['record' => $this->project->getKey()])
            ->assertActionHidden(TestAction::make('decideRequest')->table($thread));

        $this->actAsAdmin();

        Livewire::test(AdminProjectRequests::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('openRequest')->table($thread), ['body' => 'Formatnya xlsx ya?'])
            ->callAction(TestAction::make('decideRequest')->table($thread), ['action' => ForumProcessedAction::ChangeRequest->value, 'reason' => null])
            ->assertHasFormErrors(['reason']);

        Livewire::test(AdminProjectRequests::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('decideRequest')->table($thread), ['action' => ForumProcessedAction::Bonus->value, 'reason' => null, 'done_criteria' => []])
            ->assertHasFormErrors(['done_criteria']);

        $undoRepeaterFake = Repeater::fake();

        Livewire::test(AdminProjectRequests::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('decideRequest')->table($thread), ['action' => ForumProcessedAction::Bonus->value, 'reason' => null, 'done_criteria' => [['text' => 'File .xlsx bisa diunduh']]])
            ->assertHasNoFormErrors();

        $undoRepeaterFake();
        $this->assertSame(['File .xlsx bisa diunduh'], $thread->fresh()->done_criteria);

        $thread->refresh();
        $this->assertSame(2, $thread->forumPosts()->count());
        $this->assertSame(ForumThreadStatus::Diproses, $thread->status);
        $this->assertSame(ForumProcessedAction::Bonus, $thread->processed_action);
    }

    public function test_decision_form_suggests_prd_change_before_seal(): void
    {
        $thread = ForumThread::start($this->project, $this->pic->user, 'Filter tanggal', ForumThreadLabel::Kebutuhan, 'Tolong ada filter.');
        $this->actAsAdmin();

        Livewire::test(AdminProjectRequests::class, ['record' => $this->project->getKey()])
            ->mountAction(TestAction::make('decideRequest')->table($thread))
            ->assertActionDataSet(['action' => ForumProcessedAction::PerubahanPrd]);
    }

    public function test_client_never_sees_draft_status_after_new_draft(): void
    {
        $this->version->sendForReview();
        $this->version->fresh()->createNextDraft();

        $this->assertSame(PrdVersionStatus::Superseded, $this->project->fresh()->clientVisiblePrdVersion()->status);
    }

    public function test_pic_reply_reopens_a_resolved_thread(): void
    {
        $this->version->sendForReview();
        $comment = $this->version->addComment($this->pic->user, 'Kenapa 10 MB?', $this->askedValue);
        $comment->update(['resolved_at' => now()]);
        $this->actAsPic();

        Livewire::test(ViewProjectPrd::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('comment')->arguments(['type' => 'prd_value', 'id' => $this->askedValue->getKey()]), [
                'parent_id' => $comment->getKey(),
                'body' => 'Masih kurang jelas.',
            ])
            ->assertHasNoFormErrors();

        $this->assertSame('Masih kurang jelas.', $comment->replies()->sole()->body);
        $this->assertNull($comment->fresh()->resolved_at);
        $this->assertSame(1, Comment::query()->whereNull('parent_id')->count());
    }
}
