<?php

namespace Tests\Feature;

use App\Enums\TicketType;
use App\Filament\Admin\Resources\Projects\Pages\ManageProjectPrd;
use App\Filament\Admin\Resources\Projects\Pages\ProjectBoard;
use App\Filament\Admin\Resources\Projects\Pages\ProjectTickets;
use App\Models\PrdFeature;
use App\Models\PrdValue;
use App\Models\Pic;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Support\AiPrompt;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AiPromptTest extends TestCase
{
    use RefreshDatabase;

    protected Project $project;

    protected Pic $pic;

    protected User $admin;

    protected PrdFeature $feature;

    protected PrdValue $criterion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, SuperAdminSeeder::class]);
        $this->admin = User::query()->where('email', 'superadmin@gmail.com')->firstOrFail();

        $this->project = Project::factory()->create(['name' => 'SMILE ERP']);
        $this->pic = Pic::factory()->for($this->project->client)->create();
        $this->project->pics()->attach($this->pic);

        $version = $this->project->currentPrdVersion();
        $this->feature = $version->prdFeatures()->create(['title' => 'Login', 'description' => 'Masuk ke aplikasi.', 'position' => 1]);
        $variable = $this->feature->prdVariables()->create(['name' => 'Kata sandi', 'question' => 'Bagaimana bila salah?', 'position' => 1]);
        $this->criterion = $variable->prdValues()->create(['value_label' => 'salah 3x', 'decision' => 'akun dikunci 15 menit', 'verification_method' => 'Uji manual', 'position' => 1]);
        $variable->prdValues()->create(['value_label' => 'kosong', 'exclusion_reason' => 'Dicegah validasi form', 'position' => 2]);
        $variable->prdValues()->create(['value_label' => 'kedaluwarsa', 'position' => 3]);
        $version->prdScopeItems()->create(['type' => 'tidak_dikerjakan', 'text' => 'Login dengan Google.', 'position' => 1]);
    }

    public function test_feature_prompt_carries_acs_exclusions_open_questions_and_scope(): void
    {
        $prompt = AiPrompt::forFeature($this->feature);

        $this->assertStringContainsString('# Tugas: implementasi fitur "Login"', $prompt);
        $this->assertStringContainsString('Proyek: SMILE ERP', $prompt);
        $this->assertStringContainsString('Dengan kondisi kata sandi = salah 3x, ketika login dijalankan, maka akun dikunci 15 menit.', $prompt);
        $this->assertStringContainsString('Cara verifikasi: Uji manual', $prompt);
        $this->assertStringContainsString('Kata sandi = kosong: Dicegah validasi form', $prompt);
        $this->assertStringContainsString("## Belum diputuskan (tanyakan dulu, jangan berasumsi)\n- Kata sandi = kedaluwarsa", $prompt);
        $this->assertStringContainsString("## Di luar lingkup (jangan dikerjakan)\n- Login dengan Google.", $prompt);
        $this->assertStringContainsString('## Instruksi', $prompt);
    }

    public function test_ticket_prompt_carries_the_report_steps_errors_and_broken_ac(): void
    {
        $ticket = Ticket::open($this->project, $this->pic->user, 'Tidak terkunci', 'Salah sandi 5x tetap bisa coba.');
        $ticket->update(['type' => TicketType::Bug]);
        $ticket->ticketAc()->create(['ac_lineage_key' => $this->criterion->lineage_key]);
        $ticket->ticketRecordings()->create([
            'steps' => [['action' => 'Isi “Sandi” dengan “••••••”', 'url' => 'https://erp.test/login', 'note' => 'diulang 5x']],
            'technical' => ['user_agent' => 'Chrome 140', 'console_errors' => ['TypeError: lock is undefined']],
            'idempotency_key' => 'k-1',
        ]);

        $prompt = AiPrompt::forTicket($ticket->fresh());

        $this->assertStringContainsString('# Tugas: perbaiki bug tiket #1 "Tidak terkunci"', $prompt);
        $this->assertStringContainsString('Salah sandi 5x tetap bisa coba.', $prompt);
        $this->assertStringContainsString('1. Isi “Sandi” dengan “••••••” (https://erp.test/login) — diulang 5x', $prompt);
        $this->assertStringContainsString("```\nTypeError: lock is undefined\n```", $prompt);
        $this->assertStringContainsString("## AC yang dilanggar\n- Dengan kondisi kata sandi = salah 3x", $prompt);
        $this->assertStringContainsString('tulis test yang gagal', $prompt);
    }

    public function test_task_prompt_uses_its_feature_or_falls_back_to_its_own_text(): void
    {
        $featureTask = Task::factory()->for($this->project)->create(['title' => 'Kerjakan login', 'feature_lineage_key' => $this->feature->lineage_key]);
        $featureTask->checklistItems()->create(['label' => 'Halaman login', 'position' => 1]);

        $prompt = AiPrompt::forTask($featureTask);
        $this->assertStringContainsString('implementasi fitur "Login"', $prompt);
        $this->assertStringContainsString("## Task: Kerjakan login", $prompt);
        $this->assertStringContainsString('- [ ] Halaman login', $prompt);

        $plain = AiPrompt::forTask(Task::factory()->for($this->project)->create(['title' => 'Rapikan menu', 'description' => 'Urutkan sesuai abjad.']));
        $this->assertStringContainsString('# Tugas: Rapikan menu', $plain);
        $this->assertStringContainsString('Urutkan sesuai abjad.', $plain);
    }

    public function test_admin_pages_offer_the_copy_button_and_the_box_escapes_text(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin);

        Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()])->assertActionExists('copyPrompts');

        Ticket::open($this->project, $this->pic->user, 'Tes', 'Isi');
        Livewire::test(ProjectTickets::class, ['record' => $this->project->getKey()])->assertTableActionExists('copyTicketPrompt');

        $html = view('filament.partials.copy-prompt', ['prompts' => [['title' => 'Login', 'prompt' => '<script>alert(1)</script>']]])->render();
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_task_slide_over_opens_the_prompt(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin);
        $task = Task::factory()->for($this->project)->create(['title' => 'Kerjakan login', 'feature_lineage_key' => $this->feature->lineage_key]);

        Livewire::test(ProjectBoard::class, ['record' => $this->project->getKey()])
            ->mountAction(TestAction::make('editTask')->arguments(['task' => $task->getKey()]))
            ->mountAction(TestAction::make('copyTaskPrompt')->table(false))
            ->assertHasNoErrors()
            ->assertActionMounted('copyTaskPrompt');
    }
}
