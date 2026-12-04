<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrivacyPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_privacy_page_is_public_and_uses_the_business_profile(): void
    {
        Setting::put(Setting::BusinessProfile, [...Setting::get(Setting::BusinessProfile), 'name' => 'Studio Yoga', 'email' => 'privasi@studio.test']);

        $this->get(route('privacy'))
            ->assertOk()
            ->assertSee('Kebijakan Privasi')
            ->assertSee('Studio Yoga')
            ->assertSee('privasi@studio.test')
            ->assertSee('Konten situs')
            ->assertSee('Kata sandi tidak pernah direkam');
    }
}
