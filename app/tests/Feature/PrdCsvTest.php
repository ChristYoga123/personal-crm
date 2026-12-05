<?php

namespace Tests\Feature;

use App\Enums\BriefItemKind;
use App\Enums\ScopeItemType;
use App\Filament\Admin\Resources\Projects\Pages\EditProject;
use App\Filament\Admin\Resources\Projects\Pages\ManageProjectPrd;
use App\Filament\Admin\Resources\Projects\RelationManagers\BriefsRelationManager;
use App\Models\Brief;
use App\Models\Project;
use App\Models\User;
use App\Services\PrdCsv;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PrdCsvTest extends TestCase
{
    use RefreshDatabase;

    protected Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, SuperAdminSeeder::class]);
        $this->project = Project::factory()->create(['name' => 'SMILE ERP']);
    }

    public function test_the_template_imports_into_features_variables_values_scope_and_nfr(): void
    {
        $version = $this->project->currentPrdVersion();

        $counts = PrdCsv::import($version, (string) file_get_contents(PrdCsv::templatePath()));

        $this->assertSame(['features' => 1, 'variables' => 2, 'values' => 4, 'scope' => 1, 'nfrs' => 1, 'deleted' => 0], $counts);

        $feature = $version->prdFeatures()->sole();
        $this->assertSame('Login', $feature->title);
        $this->assertStringStartsWith('Sebagai admin', $feature->description);

        $attempts = $feature->prdVariables()->where('name', 'Percobaan kata sandi salah')->sole();
        $this->assertSame('Bagaimana bila kata sandi salah berulang kali?', $attempts->question);

        $values = $attempts->prdValues()->orderBy('position')->get();
        $this->assertSame(['salah 1-2x', 'salah 3x', 'salah lebih dari 10x dalam sehari'], $values->pluck('value_label')->all());
        $this->assertSame('Tampilkan pesan "Email atau kata sandi salah" dan sisa percobaan', $values[0]->decision);
        $this->assertSame('AC-1-1-2', $values[1]->ac_code);
        $this->assertTrue($values[2]->isAmbiguous());

        $google = $feature->prdVariables()->where('name', 'Metode masuk')->sole()->prdValues()->sole();
        $this->assertSame('Tidak dibutuhkan klien pada fase ini', $google->exclusion_reason);

        $this->assertSame(ScopeItemType::FaseBerikutnya, $version->prdScopeItems()->sole()->type);
        $this->assertSame('< 2 detik pada 100 pengguna serentak', $version->prdNfrs()->sole()->threshold);
    }

    public function test_reimporting_makes_the_draft_match_the_csv_and_keeps_matched_items(): void
    {
        $version = $this->project->currentPrdVersion();
        PrdCsv::import($version, (string) file_get_contents(PrdCsv::templatePath()));
        $login = $version->prdFeatures()->sole();
        $kept = $login->prdVariables()->where('name', 'Percobaan kata sandi salah')->sole()->prdValues()->where('value_label', 'salah lebih dari 10x dalam sehari')->sole();

        $counts = PrdCsv::import($version, "no;jenis;fitur;deskripsi;variabel;pertanyaan;nilai;keputusan;verifikasi;alasan_dikecualikan;kategori;ambang;cara_ukur\n"
            .";fitur;Login;;;;;;;;;;\n"
            .";nilai;LOGIN;;percobaan kata sandi salah;;salah lebih dari 10x dalam sehari;Kirim email peringatan ke admin;;;;;\n");

        $this->assertSame(['features' => 1, 'variables' => 0, 'values' => 1, 'scope' => 0, 'nfrs' => 0, 'deleted' => 5], $counts);
        $this->assertSame([$login->getKey()], $version->prdFeatures()->pluck('id')->all());
        $this->assertNull($login->fresh()->description);
        $this->assertSame([$kept->getKey()], $login->prdVariables()->sole()->prdValues()->pluck('id')->all());
        $this->assertSame('Kirim email peringatan ke admin', $kept->fresh()->decision);
        $this->assertSame(0, $version->prdScopeItems()->count() + $version->prdNfrs()->count());

        PrdCsv::import($version, implode(',', PrdCsv::Columns)."\n,nilai,Login,,Percobaan kata sandi salah,,salah lebih dari 10x dalam sehari,,,,,,\n");
        $this->assertTrue($kept->fresh()->isAmbiguous());
    }

    public function test_export_round_trips(): void
    {
        $version = $this->project->currentPrdVersion();
        PrdCsv::import($version, (string) file_get_contents(PrdCsv::templatePath()));
        $exported = PrdCsv::export($version);

        $this->assertSame(['features' => 0, 'variables' => 0, 'values' => 0, 'scope' => 0, 'nfrs' => 0, 'deleted' => 0], PrdCsv::import($version, $exported));

        $other = Project::factory()->create()->currentPrdVersion();
        PrdCsv::import($other, $exported);
        $this->assertSame($exported, PrdCsv::export($other));
    }

    public function test_bad_rows_are_reported_with_line_numbers_and_nothing_is_imported(): void
    {
        $version = $this->project->currentPrdVersion();

        try {
            PrdCsv::import($version, implode(',', PrdCsv::Columns)."\n"
                .",fitur,Login,,,,,,,,,,\n"
                .",nilai,Login,,,,3x,,,,,,\n"
                .",nilai,Login,,Salah,,3x,Kunci,,Tidak perlu,,,\n"
                .",lingkup,,Mobile,,,,,,,nanti,,\n"
                .",modul,X,,,,,,,,,,\n");
            $this->fail('Expected a validation error.');
        } catch (ValidationException $exception) {
            $errors = $exception->errors()['file'];
            $this->assertCount(4, $errors);
            $this->assertStringStartsWith('Baris 3: kolom variabel wajib', $errors[0]);
            $this->assertStringStartsWith('Baris 4: isi keputusan atau', $errors[1]);
            $this->assertStringStartsWith('Baris 5: kategori lingkup', $errors[2]);
            $this->assertStringStartsWith('Baris 6: jenis "modul"', $errors[3]);
        }

        $this->assertSame(0, $version->prdFeatures()->count());
    }

    public function test_meeting_notes_markdown_holds_every_brief_and_the_csv_instructions(): void
    {
        $first = Brief::query()->create(['project_id' => $this->project->getKey(), 'title' => 'Kickoff', 'body' => 'Klien butuh login.', 'meeting_at' => now()->subDay()]);
        $first->briefItems()->create(['text' => 'Laporan stok', 'kind' => BriefItemKind::KandidatFitur]);
        Brief::query()->create(['project_id' => $this->project->getKey(), 'title' => 'Rapat kedua', 'body' => 'Kunci akun setelah 3x salah.', 'meeting_at' => now()]);

        $markdown = PrdCsv::meetingNotesMarkdown($this->project);

        $this->assertStringContainsString('# Catatan rapat: SMILE ERP', $markdown);
        $this->assertLessThan(strpos($markdown, '## Rapat kedua'), strpos($markdown, '## Kickoff'));
        $this->assertStringContainsString('- [Kandidat fitur] Laporan stok', $markdown);
        $this->assertStringContainsString(implode(',', PrdCsv::Columns), $markdown);
        $this->assertStringContainsString(',fitur,Login,"Sebagai admin', $markdown);
        $this->assertStringNotContainsString('{{', $markdown);
    }

    public function test_the_brief_table_offers_one_copy_button_for_all_notes(): void
    {
        $this->actingAs(User::query()->where('email', 'superadmin@gmail.com')->firstOrFail());
        Filament::setCurrentPanel('admin');
        Brief::query()->create(['project_id' => $this->project->getKey(), 'title' => 'Kickoff', 'body' => 'Klien butuh login.']);

        Livewire::test(BriefsRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => EditProject::class])
            ->assertSee('Salin semua rapat (Markdown)');
    }

    public function test_bulk_delete_removes_checked_features_variables_scope_and_nfrs(): void
    {
        $this->actingAs(User::query()->where('email', 'superadmin@gmail.com')->firstOrFail());
        Filament::setCurrentPanel('admin');
        $version = $this->project->currentPrdVersion();
        PrdCsv::import($version, implode(',', PrdCsv::Columns)."\n"
            .",nilai,Login,,Salah sandi,,3x,Kunci,,,,,\n"
            .",nilai,Login,,Metode,,Google,,,Tidak perlu,,,\n"
            .",fitur,Laporan,,,,,,,,,,\n"
            .",fitur,Ekspor,,,,,,,,,,\n"
            .",lingkup,,Mobile,,,,,,,fase_berikutnya,,\n"
            .",nfr,,Cepat,,,,,,,Performa,< 2 dtk,\n");

        $login = $version->prdFeatures()->where('title', 'Login')->sole();
        $laporan = $version->prdFeatures()->where('title', 'Laporan')->sole();

        Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()])
            ->callAction('bulkDelete', [
                'feature_ids' => [$laporan->getKey()],
                'variable_ids' => [$login->prdVariables()->where('name', 'Metode')->sole()->getKey()],
                'scope_item_ids' => $version->prdScopeItems()->pluck('id')->all(),
                'nfr_ids' => $version->prdNfrs()->pluck('id')->all(),
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('4 item dihapus');

        $this->assertSame(['Login', 'Ekspor'], $version->prdFeatures()->orderBy('position')->pluck('title')->all());
        $this->assertSame([1, 2], $version->prdFeatures()->orderBy('position')->pluck('position')->all());
        $this->assertSame(['Salah sandi'], $login->prdVariables()->pluck('name')->all());
        $this->assertSame(0, $version->prdScopeItems()->count() + $version->prdNfrs()->count());
    }

    public function test_saving_with_features_closed_keeps_their_variables_and_values(): void
    {
        $this->actingAs(User::query()->where('email', 'superadmin@gmail.com')->firstOrFail());
        Filament::setCurrentPanel('admin');
        $version = $this->project->currentPrdVersion();
        PrdCsv::import($version, (string) file_get_contents(PrdCsv::templatePath()));
        $before = PrdCsv::export($version);
        $login = $version->prdFeatures()->sole();

        Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()])
            ->assertSee('Login · 2 variabel · 4 nilai · 1 belum diputuskan')
            ->assertDontSeeHtml('.prdValues.')
            ->set("data.prdFeatures.record-{$login->getKey()}.title", 'Masuk')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(str_replace('Login', 'Masuk', $before), PrdCsv::export($version));
    }

    public function test_numbers_update_the_same_item_even_when_renamed_and_new_numbers_add(): void
    {
        $version = $this->project->currentPrdVersion();
        PrdCsv::import($version, (string) file_get_contents(PrdCsv::templatePath()));
        $exported = PrdCsv::export($version);
        $this->assertStringContainsString("\n1.1.2,nilai,Login,,\"Percobaan kata sandi salah\",,\"salah 3x\",", $exported);

        $revised = str_replace(
            ["\n1,fitur,Login,", "\n1.1.2,nilai,Login,,\"Percobaan kata sandi salah\",,\"salah 3x\",\"Akun dikunci 15 menit\",", "\n1,nfr,,\"Halaman dashboard tampil cepat\","],
            ["\n1,fitur,Masuk,", "\n1.1.2,nilai,Login,,\"Percobaan kata sandi salah\",,\"salah 3 kali\",\"Akun dikunci 30 menit\",", "\n1,nfr,,Dashboard tampil cepat,"],
            $exported,
        )
            .",nilai,Login,,Percobaan kata sandi salah,,salah 5x,Akun diblokir,,,,,\n"
            ."3,fitur,Laporan,,,,,,,,,,\n"
            ."3.1.1,nilai,Laporan,,Periode,,bulan berjalan,Tampilkan bulan ini,,,,,\n";

        $counts = PrdCsv::import($version, $revised);

        $this->assertSame(['features' => 2, 'variables' => 1, 'values' => 3, 'scope' => 0, 'nfrs' => 1, 'deleted' => 0], $counts);
        $this->assertSame(['Masuk', 'Laporan'], $version->prdFeatures()->orderBy('position')->pluck('title')->all());
        $attempts = $version->prdFeatures()->where('title', 'Masuk')->sole()->prdVariables()->orderBy('position')->first();
        $this->assertSame(['salah 1-2x', 'salah 3 kali', 'salah lebih dari 10x dalam sehari', 'salah 5x'], $attempts->prdValues()->orderBy('position')->pluck('value_label')->all());
        $this->assertSame('Akun dikunci 30 menit', $attempts->prdValues()->where('value_label', 'salah 3 kali')->sole()->decision);
        $this->assertSame(['Dashboard tampil cepat'], $version->prdNfrs()->pluck('statement')->all());
        $this->assertSame('Tampilkan bulan ini', $version->prdFeatures()->where('title', 'Laporan')->sole()->prdVariables()->sole()->prdValues()->sole()->decision);
    }

    public function test_a_csv_without_the_no_column_still_imports_by_name(): void
    {
        $version = $this->project->currentPrdVersion();

        PrdCsv::import($version, "jenis,fitur,deskripsi,variabel,pertanyaan,nilai,keputusan,verifikasi,alasan_dikecualikan,kategori,ambang,cara_ukur\n"
            ."nilai,Login,,Salah sandi,,3x,Kunci,,,,,\n");

        $this->assertSame('Kunci', $version->prdFeatures()->sole()->prdVariables()->sole()->prdValues()->sole()->decision);
    }

    public function test_a_number_that_does_not_fit_its_kind_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        PrdCsv::import($this->project->currentPrdVersion(), implode(',', PrdCsv::Columns)."\n1.2,nilai,Login,,Salah,,3x,,,,,,\n");
    }
}
