<?php

namespace Tests\Feature;

use App\Enums\TicketSource;
use App\Models\Pic;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExtensionApiTest extends TestCase
{
    use RefreshDatabase;

    private const RedirectUri = 'https://abcdefghijklmnopabcdefghijklmnop.chromiumapp.org/';

    protected Project $project;

    protected Pic $pic;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, SuperAdminSeeder::class]);
        $this->admin = User::query()->where('email', 'superadmin@gmail.com')->firstOrFail();

        $this->project = Project::factory()->create();
        $this->pic = Pic::factory()->for($this->project->client)->create();
        $this->project->pics()->attach($this->pic);

        config(['services.extension.ids' => ['abcdefghijklmnopabcdefghijklmnop']]);
    }

    private function token(?User $user = null, array $abilities = ['ext']): string
    {
        return ($user ?? $this->pic->user)->createToken('extension', $abilities, now()->addDays(90))->plainTextToken;
    }

    /**
     * @return array<string, mixed>
     */
    private function ticketPayload(array $overrides = []): array
    {
        return [
            'idempotency_key' => 'rec-0001-abcdef',
            'title' => 'Simpan bahan tidak merespons',
            'steps' => [
                ['action' => 'Klik "Master Bahan"', 'url' => 'https://erp.test/bahan', 'screenshot' => UploadedFile::fake()->image('1.png')],
                ['action' => 'Klik "Simpan"', 'note' => 'Tidak ada reaksi', 'screenshot' => UploadedFile::fake()->image('2.png')],
            ],
            'technical' => ['user_agent' => 'Chrome 140', 'viewport' => '1440x900', 'console_errors' => ['TypeError: x is undefined']],
            ...$overrides,
        ];
    }

    public function test_connect_page_asks_guests_to_log_in_first(): void
    {
        $this->get(route('ext.connect', ['redirect_uri' => self::RedirectUri, 'state' => 'state-1234567890ab']))
            ->assertRedirect();

        $this->actingAs($this->pic->user, 'client')
            ->get(route('ext.connect', ['redirect_uri' => self::RedirectUri, 'state' => 'state-1234567890ab']))
            ->assertOk()
            ->assertSee('Hubungkan ekstensi pelapor')
            ->assertSee($this->pic->user->email);
    }

    public function test_allowing_hands_a_scoped_expiring_token_to_the_extension_only(): void
    {
        $this->actingAs($this->pic->user, 'client');

        $response = $this->post(route('ext.connect.store'), ['redirect_uri' => self::RedirectUri, 'state' => 'state-1234567890ab']);

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith(self::RedirectUri.'#', $location);
        parse_str((string) parse_url($location, PHP_URL_FRAGMENT), $fragment);
        $this->assertSame('state-1234567890ab', $fragment['state']);

        $token = $this->pic->user->tokens()->sole();
        $this->assertSame(['ext'], $token->abilities);
        $this->assertTrue($token->expires_at->between(now()->addDays(89), now()->addDays(91)));
        $this->assertNotSame($fragment['token'], $token->token, 'Only the hash is stored.');

        $this->post(route('ext.connect.store'), ['redirect_uri' => 'https://evil.example/cb', 'state' => 'state-1234567890ab'])
            ->assertForbidden();
    }

    public function test_admins_cannot_connect_the_client_extension(): void
    {
        $this->actingAs($this->admin, 'client')
            ->post(route('ext.connect.store'), ['redirect_uri' => self::RedirectUri, 'state' => 'state-1234567890ab'])
            ->assertForbidden();

        $this->assertSame(0, $this->admin->tokens()->count());
    }

    public function test_api_needs_a_valid_extension_token(): void
    {
        $this->getJson(route('ext.me'))->assertUnauthorized();
        $this->withToken('1|bogus')->getJson(route('ext.me'))->assertUnauthorized();
        $this->withToken($this->token(abilities: ['other']))->getJson(route('ext.me'))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken($this->token($this->admin))->getJson(route('ext.me'))->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($this->token())->getJson(route('ext.me'))
            ->assertOk()
            ->assertJsonPath('data.email', $this->pic->user->email);
    }

    public function test_projects_lists_only_the_pics_projects(): void
    {
        $other = Project::factory()->create();

        $ids = collect($this->withToken($this->token())->getJson(route('ext.projects'))->assertOk()->json('data'))->pluck('id');

        $this->assertTrue($ids->contains($this->project->getKey()));
        $this->assertFalse($ids->contains($other->getKey()));
    }

    public function test_sending_a_recording_creates_one_ticket_with_steps_and_screenshots(): void
    {
        Storage::fake('local');
        $token = $this->token();

        $response = $this->withToken($token)
            ->post(route('ext.tickets.store', $this->project), $this->ticketPayload(), ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.code', '#1');

        $ticket = Ticket::query()->findOrFail($response->json('data.id'));
        $this->assertSame(TicketSource::Ekstensi, $ticket->source);
        $this->assertTrue($ticket->reporter->is($this->pic->user));
        $this->assertCount(2, $ticket->attachments);

        $recording = $ticket->ticketRecordings()->sole();
        $this->assertSame('Klik "Simpan"', $recording->steps[1]['action']);
        $this->assertSame($ticket->attachments->pluck('id')->sort()->values()->all(), collect($recording->steps)->pluck('screenshot_file_id')->sort()->values()->all());
        $this->assertSame('1440x900', $recording->technical['viewport']);

        $this->withToken($token)
            ->post(route('ext.tickets.store', $this->project), $this->ticketPayload(), ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.id', $ticket->getKey());
        $this->assertSame(1, Ticket::query()->count());

        $html = view('filament.partials.ticket-thread', ['ticket' => $ticket->fresh(), 'team' => true])->render();
        $this->assertStringContainsString('Rekaman langkah (ekstensi)', $html);
        $this->assertStringContainsString('TypeError: x is undefined', $html);
    }

    public function test_tickets_cannot_go_to_other_projects_or_after_access_ends(): void
    {
        Storage::fake('local');
        $token = $this->token();

        $this->withToken($token)
            ->post(route('ext.tickets.store', Project::factory()->create()), $this->ticketPayload(), ['Accept' => 'application/json'])
            ->assertNotFound();

        $this->withToken($token)
            ->post(route('ext.tickets.store', $this->project), $this->ticketPayload(['steps' => [['action' => 'x', 'screenshot' => UploadedFile::fake()->create('a.php', 10, 'text/x-php')]]]), ['Accept' => 'application/json'])
            ->assertUnprocessable();

        $this->pic->update(['is_active' => false]);

        $this->withToken($token)
            ->post(route('ext.tickets.store', $this->project), $this->ticketPayload(), ['Accept' => 'application/json'])
            ->assertForbidden();
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_logout_revokes_the_token(): void
    {
        $token = $this->token();

        $this->withToken($token)->postJson(route('ext.logout'))->assertOk();
        $this->assertSame(0, $this->pic->user->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson(route('ext.me'))->assertUnauthorized();
    }

    public function test_switching_account_signs_out_of_the_client_portal_only(): void
    {
        $params = ['redirect_uri' => self::RedirectUri, 'state' => 'state-1234567890ab'];

        $this->actingAs($this->admin, 'web')->actingAs($this->pic->user, 'client');

        $this->get(route('ext.connect', $params))->assertSee('Bukan Anda? Ganti akun');

        $this->post(route('ext.connect.switch'), $params)->assertRedirect(route('ext.connect', $params));

        $this->assertGuest('client');
        $this->assertAuthenticatedAs($this->admin, 'web');
        $this->get(route('ext.connect', $params))->assertRedirect();
    }

    public function test_only_the_registered_extension_id_gets_a_token(): void
    {
        $this->actingAs($this->pic->user, 'client');
        $stranger = 'https://ponmlkjihgfedcbaponmlkjihgfedcba.chromiumapp.org/';

        $this->post(route('ext.connect.store'), ['redirect_uri' => $stranger, 'state' => 'state-1234567890ab'])
            ->assertForbidden();

        config(['services.extension.ids' => []]);
        $this->assertFalse(app()->environment('local'));
        $this->post(route('ext.connect.store'), ['redirect_uri' => self::RedirectUri, 'state' => 'state-1234567890ab'])
            ->assertForbidden();

        $this->assertSame(0, $this->pic->user->tokens()->count());
    }
}
