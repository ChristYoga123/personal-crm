<?php

namespace Tests\Feature;

use App\Enums\DocumentType;
use App\Filament\Admin\Pages\Settings;
use App\Models\DocumentSequence;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, SuperAdminSeeder::class]);
        Filament::setCurrentPanel('admin');
        $this->actingAs(User::query()->where('email', 'superadmin@gmail.com')->firstOrFail());
    }

    public function test_settings_page_shows_defaults_and_saves_changes(): void
    {
        Livewire::test(Settings::class)
            ->assertSchemaStateSet([
                'acceptance_period_days' => 5,
                'ticket_auto_close_days' => 3,
                'document_formats.invoice' => 'INV/{YYYY}/{SEQ}',
            ])
            ->fillForm([
                'business_profile.name' => 'Yoga Studio',
                'acceptance_period_days' => 7,
                'document_formats.invoice' => 'YS-INV/{YY}{MM}/{SEQ}',
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $this->assertSame('Yoga Studio', Setting::get(Setting::BusinessProfile)['name']);
        $this->assertSame(7, Setting::get(Setting::AcceptancePeriodDays));
        $this->assertSame('YS-INV/{YY}{MM}/{SEQ}', Setting::get(Setting::DocumentFormats)['invoice']);
    }

    public function test_number_format_must_contain_sequence_token(): void
    {
        Livewire::test(Settings::class)
            ->fillForm(['document_formats.bast' => 'BAST/{YYYY}'])
            ->call('save')
            ->assertHasFormErrors(['document_formats.bast' => 'regex']);
    }

    public function test_document_numbers_are_sequential_per_type_and_year(): void
    {
        $issuedAt = Carbon::parse('2027-02-10', 'Asia/Jakarta');

        $this->assertSame('INV/2027/001', DocumentSequence::issue(DocumentType::Invoice, $issuedAt));
        $this->assertSame('INV/2027/002', DocumentSequence::issue(DocumentType::Invoice, $issuedAt));
        $this->assertSame('BAST/2027/001', DocumentSequence::issue(DocumentType::Bast, $issuedAt));
        $this->assertSame('INV/2028/001', DocumentSequence::issue(DocumentType::Invoice, $issuedAt->copy()->addYear()));
    }

    public function test_changing_the_format_only_affects_new_numbers(): void
    {
        $issuedAt = Carbon::parse('2027-02-10', 'Asia/Jakarta');
        $first = DocumentSequence::issue(DocumentType::Invoice, $issuedAt);

        Setting::put(Setting::DocumentFormats, [...Setting::get(Setting::DocumentFormats), 'invoice' => 'YS-{YY}{MM}-{SEQ}']);

        $this->assertSame('INV/2027/001', $first);
        $this->assertSame('YS-2702-002', DocumentSequence::issue(DocumentType::Invoice, $issuedAt));
    }
}
