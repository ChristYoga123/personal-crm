<?php

namespace Tests\Feature;

use App\Enums\PaymentTermType;
use App\Models\AcceptanceSubmission;
use App\Models\PaymentTerm;
use App\Models\Pic;
use App\Models\PrdVersion;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MilestonePlanTest extends TestCase
{
    use RefreshDatabase;

    protected Project $project;

    protected Pic $pic;

    protected User $admin;

    protected PrdVersion $version;

    protected PaymentTerm $first;

    protected PaymentTerm $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, SuperAdminSeeder::class]);
        $this->admin = User::query()->where('email', 'superadmin@gmail.com')->firstOrFail();

        $this->project = Project::factory()->create();
        $this->pic = Pic::factory()->for($this->project->client)->create();
        $this->project->pics()->attach($this->pic);

        $this->project->paymentTerms()->create(['position' => 1, 'label' => 'DP', 'percent' => 30, 'type' => PaymentTermType::Dp]);
        $this->first = $this->project->paymentTerms()->create(['position' => 2, 'label' => 'Milestone 1', 'percent' => 30, 'type' => PaymentTermType::Milestone]);
        $this->second = $this->project->paymentTerms()->create(['position' => 3, 'label' => 'Milestone 2', 'percent' => 40, 'type' => PaymentTermType::Milestone]);

        $this->version = $this->project->currentPrdVersion();

        foreach (['Login' => 1, 'Transaksi' => 2] as $title => $position) {
            $this->version->prdFeatures()->create(['title' => $title, 'position' => $position])
                ->prdVariables()->create(['name' => 'Kondisi', 'position' => 1])
                ->prdValues()->create(['value_label' => 'valid', 'decision' => 'berhasil', 'position' => 1]);
        }

        $this->version->prdScopeItems()->create(['type' => 'tidak_dikerjakan', 'text' => 'Mobile.', 'position' => 1]);
        $this->version->refreshDerivedState();
        $this->version->sendForReview();
    }

    private function plan(string $feature, PaymentTerm $term): void
    {
        $this->version->prdFeatures()->where('title', $feature)->update(['payment_term_id' => $term->getKey()]);
    }

    private function seal(): PrdVersion
    {
        $version = $this->version->fresh();
        $version->proposeFinal();
        $version->fresh()->approveByPic($this->pic, $this->pic->user, (string) $version->fresh()->content_sha256, '127.0.0.1', 'PHPUnit');
        $version->fresh()->approveByAdmin($this->admin, (string) $version->fresh()->content_sha256, '127.0.0.1', 'PHPUnit');

        return $version->fresh();
    }

    public function test_feature_without_term_blocks_final(): void
    {
        $this->plan('Login', $this->first);

        $blockers = implode(' ', $this->version->fresh()->finalBlockers());

        $this->assertStringContainsString('Transaksi', $blockers);
        $this->assertStringContainsString('Milestone 2 belum punya fitur', $blockers);
    }

    public function test_complete_plan_has_no_plan_blockers_and_is_hashed(): void
    {
        $this->plan('Login', $this->first);
        $this->plan('Transaksi', $this->second);

        $this->assertSame([], $this->version->fresh()->milestonePlanProblems());

        $hashBefore = hash('sha256', json_encode(\App\Services\Sealing::prdPayload($this->version->fresh())));
        $this->plan('Transaksi', $this->first);
        $hashAfter = hash('sha256', json_encode(\App\Services\Sealing::prdPayload($this->version->fresh())));

        $this->assertNotSame($hashBefore, $hashAfter);
    }

    public function test_project_without_milestone_terms_is_not_blocked(): void
    {
        $this->project->paymentTerms()->delete();

        $this->assertSame([], $this->version->fresh()->milestonePlanProblems());
    }

    public function test_submission_picks_the_planned_term(): void
    {
        $this->plan('Login', $this->first);
        $this->plan('Transaksi', $this->second);
        $sealed = $this->seal();

        $submission = AcceptanceSubmission::submit($this->project, $this->admin, [
            'name' => 'Milestone 2',
            'feature_lineage_keys' => [$sealed->prdFeatures()->where('title', 'Transaksi')->value('lineage_key')],
            'staging_url' => 'https://staging.contoh.id',
        ]);

        $this->assertSame($this->second->getKey(), $submission->milestone->payment_term_id);
    }
}
