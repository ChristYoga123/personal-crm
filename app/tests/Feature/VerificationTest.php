<?php

namespace Tests\Feature;

use App\Models\AcceptanceSubmission;
use App\Models\Bast;
use App\Models\Pic;
use App\Models\PrdVersion;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VerificationTest extends TestCase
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

        $this->project = Project::factory()->create(['name' => 'Portal Toko Sinar', 'contract_value' => 40_000_000]);
        $this->pic = Pic::factory()->for($this->project->client)->create(['name' => 'Rina']);
        $this->project->pics()->attach($this->pic);

        $version = $this->project->currentPrdVersion();
        $version->prdFeatures()->create(['title' => 'Login', 'position' => 1])
            ->prdVariables()->create(['name' => 'Kata sandi', 'position' => 1])
            ->prdValues()->create(['value_label' => 'benar', 'decision' => 'masuk', 'position' => 1]);
        $version->prdScopeItems()->create(['type' => 'tidak_dikerjakan', 'text' => 'Aplikasi mobile.', 'position' => 1]);
        $version->refreshDerivedState();
        $version->sendForReview();
        $version->proposeFinal();
        $version->fresh()->approveByPic($this->pic, $this->pic->user, (string) $version->fresh()->content_sha256, '127.0.0.1', 'PHPUnit');
        $version->fresh()->approveByAdmin($this->admin, (string) $version->fresh()->content_sha256, '127.0.0.1', 'PHPUnit');
        $this->sealed = $version->fresh();
    }

    private function bast(): Bast
    {
        $submission = AcceptanceSubmission::submit($this->project, $this->admin, [
            'name' => 'Milestone 1',
            'feature_lineage_keys' => [$this->sealed->prdFeatures()->value('lineage_key')],
            'staging_url' => 'https://staging.contoh.id',
        ]);
        $submission->accept($this->pic);

        return $submission->bast();
    }

    public function test_sealed_prd_is_valid_by_chain_or_content_hash_without_login(): void
    {
        $this->get(route('verify.show', ['hash' => $this->sealed->chain_hash]))
            ->assertOk()
            ->assertSee('Asli &amp; utuh', false)
            ->assertSee('Portal Toko Sinar')
            ->assertSee('Versi '.$this->sealed->label)
            ->assertSee('Rina')
            ->assertSee('bukan bukti tanggal independen');

        $this->get(route('verify.show', ['hash' => $this->sealed->content_sha256]))->assertSee('Asli &amp; utuh', false);
    }

    public function test_issued_bast_is_valid_and_shows_no_money(): void
    {
        $bast = $this->bast();

        $this->get(route('verify.show', ['hash' => $bast->content_sha256]))
            ->assertOk()
            ->assertSee('Asli &amp; utuh', false)
            ->assertSee($bast->number)
            ->assertSee('Milestone 1')
            ->assertDontSee('40.000.000')
            ->assertDontSee('Rp');
    }

    public function test_tampered_documents_show_a_mismatch(): void
    {
        DB::table('prd_versions')->where('id', $this->sealed->getKey())->update(['payload_json' => str_replace('Login', 'Login palsu', (string) $this->sealed->payload_json)]);

        $this->get(route('verify.show', ['hash' => $this->sealed->chain_hash]))->assertSee('Isi tidak cocok');

        $bast = $this->bast();
        $payload = $bast->exclusions_snapshot;
        $payload['milestone'] = 'Milestone palsu';
        DB::table('basts')->where('id', $bast->getKey())->update(['exclusions_snapshot' => json_encode($payload)]);

        $this->get(route('verify.show', ['hash' => $bast->content_sha256]))->assertSee('Isi tidak cocok');
    }

    public function test_unknown_or_malformed_hash_is_not_found_without_error(): void
    {
        $this->get(route('verify.show', ['hash' => str_repeat('a', 64)]))->assertOk()->assertSee('Dokumen tidak ditemukan');
        $this->get(route('verify.show', ['hash' => 'bukan-hash']))->assertOk()->assertSee('Dokumen tidak ditemukan');
        $this->get(route('verify.index', ['hash' => ' '.strtoupper((string) $this->sealed->chain_hash)]))->assertRedirect(route('verify.show', ['hash' => $this->sealed->chain_hash]));
    }

    public function test_too_many_requests_are_rate_limited(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->get(route('verify.index'))->assertOk();
        }

        $this->get(route('verify.index'))->assertStatus(429)->assertHeader('Retry-After');
    }
}
