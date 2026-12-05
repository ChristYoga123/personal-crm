<?php

namespace Tests\Feature;

use App\Enums\PrdAiProposalStatus;
use App\Exceptions\AiException;
use App\Filament\Admin\Resources\Projects\Pages\ProjectPrdAssistant;
use App\Jobs\AnswerPrdChat;
use App\Models\Brief;
use App\Models\PrdAiProposal;
use App\Models\Project;
use App\Models\User;
use App\Services\PrdAssistant;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PrdAssistantTest extends TestCase
{
    use RefreshDatabase;

    protected Project $project;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, SuperAdminSeeder::class]);
        $this->admin = User::query()->where('email', 'superadmin@gmail.com')->firstOrFail();
        $this->project = Project::factory()->create(['name' => 'SMILE ERP']);

        config(['services.ai' => ['url' => 'https://ai.test/v1', 'key' => 'sk-test', 'model' => 'test-model', 'timeout' => 5]]);
    }

    /**
     * @param  list<array{name: string, arguments: array<string, mixed>}>  $calls
     * @return array<string, mixed>
     */
    private function toolReply(array $calls, ?string $content = null): array
    {
        return [
            'choices' => [['message' => [
                'role' => 'assistant',
                'content' => $content,
                'tool_calls' => collect($calls)->values()->map(fn (array $call, int $index): array => [
                    'id' => 'call_'.$index,
                    'type' => 'function',
                    'function' => ['name' => $call['name'], 'arguments' => json_encode($call['arguments'])],
                ])->all(),
            ]]],
            'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 20],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function textReply(string $content): array
    {
        return ['choices' => [['message' => ['role' => 'assistant', 'content' => $content]]], 'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 30]];
    }

    public function test_assistant_reads_meeting_notes_and_proposes_without_touching_the_prd(): void
    {
        Brief::query()->create(['project_id' => $this->project->getKey(), 'title' => 'Kickoff', 'body' => 'Klien butuh login dan laporan stok.', 'meeting_at' => now()]);

        Http::fake(['ai.test/*' => Http::sequence()
            ->push($this->toolReply([
                ['name' => 'tambah_fitur', 'arguments' => ['title' => 'Login', 'description' => 'Masuk ke aplikasi']],
                ['name' => 'tambah_fitur', 'arguments' => ['title' => 'Laporan stok']],
            ]))
            ->push($this->textReply('Saya usulkan 2 fitur. Untuk **Login**, siapa saja yang boleh masuk?')),
        ]);

        $version = $this->project->currentPrdVersion();
        app(PrdAssistant::class)->send($version, $this->admin, 'Mulai dari catatan rapat.');

        Http::assertSent(function (Request $request): bool {
            $messages = collect($request['messages']);

            return $request->url() === 'https://ai.test/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer sk-test')
                && $request['model'] === 'test-model'
                && count($request['tools']) === 7
                && str_contains($messages[1]['content'], 'Klien butuh login dan laporan stok.')
                && $messages->last()['content'] === 'Mulai dari catatan rapat.';
        });

        $this->assertSame(0, $version->prdFeatures()->count());
        $proposals = PrdAiProposal::query()->orderBy('id')->get();
        $this->assertCount(2, $proposals);
        $this->assertSame('Tambah fitur “Login”: Masuk ke aplikasi', $proposals[0]->describe());

        $secondRequest = Http::recorded()[1][0];
        $toolMessages = collect($secondRequest['messages'])->where('role', 'tool')->values();
        $this->assertSame('call_0', $toolMessages[0]['tool_call_id']);
        $this->assertStringContainsString('menunggu admin', $toolMessages[0]['content']);
    }

    public function test_applying_walks_feature_variable_values_decision_into_an_ac(): void
    {
        $version = $this->project->currentPrdVersion();
        $queue = [];
        Http::fake(['ai.test/*' => function () use (&$queue) {
            return Http::response(array_shift($queue));
        }]);

        $queue = [$this->toolReply([['name' => 'tambah_fitur', 'arguments' => ['title' => 'Login']]]), $this->textReply('Oke.')];
        $assistant = app(PrdAssistant::class);
        $assistant->send($version, $this->admin, 'Ada fitur login.');
        PrdAiProposal::query()->sole()->apply($this->admin);
        $feature = $version->prdFeatures()->sole();

        $queue = [$this->toolReply([['name' => 'tambah_variabel', 'arguments' => ['feature_id' => $feature->getKey(), 'name' => 'Salah sandi', 'question' => 'Bagaimana bila salah?']]]), $this->textReply('Oke.')];
        $assistant->send($version, $this->admin, 'Variabelnya salah sandi.');
        PrdAiProposal::query()->where('status', PrdAiProposalStatus::Menunggu)->sole()->apply($this->admin);
        $variable = $feature->prdVariables()->sole();

        $queue = [$this->toolReply([['name' => 'tambah_nilai', 'arguments' => ['variable_id' => $variable->getKey(), 'values' => ['1-2x', '3x', '3x']]]]), $this->textReply('Oke.')];
        $assistant->send($version, $this->admin, 'Nilainya 1-2x dan 3x.');
        PrdAiProposal::query()->where('status', PrdAiProposalStatus::Menunggu)->sole()->apply($this->admin);
        $this->assertSame(['1-2x', '3x'], $variable->prdValues()->orderBy('position')->pluck('value_label')->all());
        $value = $variable->prdValues()->where('value_label', '3x')->sole();

        $queue = [$this->toolReply([['name' => 'tetapkan_keputusan', 'arguments' => ['value_id' => $value->getKey(), 'decision' => 'akun dikunci 15 menit', 'verification_method' => 'Uji manual']]]), $this->textReply('Oke.')];
        $assistant->send($version, $this->admin, '3x dikunci 15 menit.');
        PrdAiProposal::query()->where('status', PrdAiProposalStatus::Menunggu)->sole()->apply($this->admin);

        $value->refresh();
        $this->assertTrue($value->isAcceptanceCriterion());
        $this->assertSame('Dengan kondisi salah sandi = 3x, ketika login dijalankan, maka akun dikunci 15 menit.', $value->acceptanceCriterionText());
        $this->assertNotNull($value->ac_code);

        $this->assertStringContainsString('"keputusan": "akun dikunci 15 menit"', $assistant->context($version));
    }

    public function test_proposals_cannot_reach_other_prds_or_unknown_tools(): void
    {
        $version = $this->project->currentPrdVersion();
        $otherFeature = Project::factory()->create()->currentPrdVersion()->prdFeatures()->create(['title' => 'Asing', 'position' => 1]);

        Http::fake(['ai.test/*' => Http::sequence()
            ->push($this->toolReply([
                ['name' => 'tambah_variabel', 'arguments' => ['feature_id' => $otherFeature->getKey(), 'name' => 'X']],
                ['name' => 'hapus_semua', 'arguments' => []],
                ['name' => 'tambah_fitur', 'arguments' => ['title' => '']],
            ]))
            ->push($this->textReply('Maaf.')),
        ]);

        app(PrdAssistant::class)->send($version, $this->admin, 'Coba.');

        $this->assertSame(0, PrdAiProposal::query()->count());
        $toolResults = collect(Http::recorded()[1][0]['messages'])->where('role', 'tool')->pluck('content');
        $this->assertTrue($toolResults->every(fn (string $content): bool => str_starts_with($content, 'Ditolak:')));
    }

    public function test_applying_rechecks_state_and_sealed_prds_are_off_limits(): void
    {
        $version = $this->project->currentPrdVersion();
        $feature = $version->prdFeatures()->create(['title' => 'Login', 'position' => 1]);

        Http::fake(['ai.test/*' => Http::sequence()
            ->push($this->toolReply([['name' => 'tambah_variabel', 'arguments' => ['feature_id' => $feature->getKey(), 'name' => 'Peran']]]))
            ->push($this->textReply('Oke.')),
        ]);
        app(PrdAssistant::class)->send($version, $this->admin, 'Tambah variabel peran.');

        $feature->delete();

        try {
            PrdAiProposal::query()->sole()->apply($this->admin);
            $this->fail('Applying to a deleted feature should fail.');
        } catch (ValidationException) {
            $this->assertSame(PrdAiProposalStatus::Menunggu, PrdAiProposal::query()->sole()->status);
        }

        $version->update(['status' => 'tersegel']);
        $this->expectException(ValidationException::class);
        app(PrdAssistant::class)->send($version->fresh(), $this->admin, 'Halo');
    }

    public function test_provider_errors_are_friendly_and_page_needs_configuration(): void
    {
        Http::fake(['ai.test/*' => Http::response(['error' => ['message' => 'Invalid API key']], 401)]);

        try {
            app(PrdAssistant::class)->send($this->project->currentPrdVersion(), $this->admin, 'Halo');
            $this->fail('Expected an AI error.');
        } catch (AiException $exception) {
            $this->assertSame('Layanan AI menolak permintaan (401): Invalid API key', $exception->getMessage());
        }

        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin);

        Livewire::test(ProjectPrdAssistant::class, ['record' => $this->project->getKey()])
            ->assertSee('Mulai dari catatan rapat')
            ->set('draft', 'Halo')
            ->call('send')
            ->assertNotified('Asisten AI gagal menjawab');

        config(['services.ai.key' => null]);
        $this->assertFalse(ProjectPrdAssistant::canAccess(['record' => $this->project]));
        $this->get(ProjectPrdAssistant::getUrl(['record' => $this->project]))->assertNotFound();
    }

    public function test_page_shows_the_chat_and_applies_from_the_card(): void
    {
        Http::fake(['ai.test/*' => Http::sequence()
            ->push($this->toolReply([['name' => 'tambah_fitur', 'arguments' => ['title' => 'Login']]], 'Usulan pertama:'))
            ->push($this->textReply('Siapa yang boleh **login**? <script>alert(1)</script>')),
        ]);

        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin);

        $page = Livewire::test(ProjectPrdAssistant::class, ['record' => $this->project->getKey()])
            ->set('draft', 'Ada fitur login.')
            ->call('send')
            ->assertSet('draft', '')
            ->assertSee('Tambah fitur “Login”')
            ->assertSeeHtml('<strong>login</strong>')
            ->assertDontSeeHtml('<script>alert(1)</script>');

        $page->call('applyProposal', PrdAiProposal::query()->sole()->getKey())->assertSee('Diterapkan');
        $this->assertSame('Login', $this->project->currentPrdVersion()->prdFeatures()->sole()->title);
    }

    public function test_sending_answers_in_the_background_so_the_request_returns_at_once(): void
    {
        Queue::fake();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $page = Livewire::test(ProjectPrdAssistant::class, ['record' => $this->project->getKey()])
            ->set('draft', 'Ada fitur login.')
            ->call('send')
            ->assertSet('draft', '')
            ->assertSee('Ada fitur login.')
            ->assertSee('Asisten sedang berpikir');

        Queue::assertPushed(AnswerPrdChat::class);
        Http::assertNothingSent();

        $page->set('draft', 'Satu lagi.')->call('send')->assertNotified('Tunggu asisten selesai menjawab dulu.');
    }
}
