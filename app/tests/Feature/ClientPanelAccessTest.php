<?php

namespace Tests\Feature;

use App\Models\Pic;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientPanelAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_pic_opens_client_pages(): void
    {
        $this->seed([RoleSeeder::class, SuperAdminSeeder::class]);
        $project = Project::factory()->create();
        $pic = Pic::factory()->for($project->client)->create();
        $project->pics()->attach($pic);

        $this->actingAs($pic->user, 'client');

        $this->get('/client')->assertOk();
        $this->get('/client/projects')->assertOk();
        $this->get("/client/projects/{$project->getKey()}/prd")->assertOk();
        $this->get("/client/projects/{$project->getKey()}/requests")->assertOk();
    }

    public function test_admin_session_does_not_block_the_client_panel(): void
    {
        $this->seed([RoleSeeder::class, SuperAdminSeeder::class]);
        $admin = User::query()->where('email', 'superadmin@gmail.com')->firstOrFail();

        $this->actingAs($admin);

        $this->get('/client')->assertRedirect('/client/login');
    }
}
