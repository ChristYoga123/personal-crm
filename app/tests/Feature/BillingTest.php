<?php

namespace Tests\Feature;

use App\Enums\AcceptanceStatus;
use App\Enums\BastBasis;
use App\Enums\ForumProcessedAction;
use App\Enums\ForumThreadLabel;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentTermType;
use App\Filament\Admin\Resources\Projects\Pages\ProjectAcceptance as AdminProjectAcceptance;
use App\Filament\Admin\Resources\Projects\Pages\ProjectInvoices as AdminProjectInvoices;
use App\Filament\Client\Resources\Projects\Pages\ProjectInvoices;
use App\Models\AcceptanceSubmission;
use App\Models\ForumThread;
use App\Models\Invoice;
use App\Models\Pic;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    protected Project $project;

    protected Pic $pic;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, SuperAdminSeeder::class]);
        $this->admin = User::query()->where('email', 'superadmin@gmail.com')->firstOrFail();

        $this->project = Project::factory()->create(['contract_value' => 40_000_000]);
        $this->project->paymentTerms()->create(['label' => 'Uang muka', 'percent' => 30, 'type' => PaymentTermType::Dp, 'position' => 1]);
        $milestoneTerm = $this->project->paymentTerms()->create(['label' => 'Milestone 1', 'percent' => 70, 'type' => PaymentTermType::Milestone, 'position' => 2]);
        $this->pic = Pic::factory()->for($this->project->client)->create();
        $this->project->pics()->attach($this->pic);

        $version = $this->project->currentPrdVersion();
        $variable = $version->prdFeatures()->create(['title' => 'Unggah bukti bayar', 'position' => 1, 'payment_term_id' => $milestoneTerm->getKey()])
            ->prdVariables()->create(['name' => 'Ukuran file', 'position' => 1]);
        $variable->prdValues()->create(['value_label' => '≤ 10 MB', 'decision' => 'tersimpan', 'position' => 1]);
        $version->prdScopeItems()->create(['type' => 'tidak_dikerjakan', 'text' => 'Aplikasi mobile.', 'position' => 1]);
        $version->refreshDerivedState();
        $version->sendForReview();
        $version->proposeFinal();
        $version->fresh()->approveByPic($this->pic, $this->pic->user, (string) $version->fresh()->content_sha256, '127.0.0.1', 'PHPUnit');
        $version->fresh()->approveByAdmin($this->admin, (string) $version->fresh()->content_sha256, '127.0.0.1', 'PHPUnit');
    }

    private function submission(): AcceptanceSubmission
    {
        return AcceptanceSubmission::submit($this->project, $this->admin, [
            'name' => 'Milestone 1',
            'payment_term_id' => $this->project->paymentTerms()->where('type', PaymentTermType::Milestone)->value('id'),
            'feature_lineage_keys' => [$this->project->latestSealedPrdVersion()->prdFeatures()->value('lineage_key')],
            'staging_url' => 'https://staging.contoh.id',
        ]);
    }

    private function asAdmin(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin, 'web');
    }

    private function asPic(): void
    {
        Filament::setCurrentPanel('client');
        $this->actingAs($this->pic->user, 'client');
    }

    public function test_accepting_issues_a_bast_with_exclusions_hashes_and_warranty(): void
    {
        $submission = $this->submission();
        $submission->accept($this->pic);

        $bast = $submission->bast();

        $this->assertSame(BastBasis::Diterima, $bast->basis);
        $this->assertTrue($bast->has_contract_basis);
        $this->assertSame('Aplikasi mobile.', $bast->exclusions()[0]['text']);
        $this->assertSame($this->project->latestSealedPrdVersion()->chain_hash, $bast->prd_chain_hash);
        $this->assertSame($this->project->baselines()->first()->baseline_hash, $bast->baseline_hash);
        $this->assertTrue($bast->warranty_starts_on->isToday());
        $this->assertTrue($bast->warranty_ends_on->isSameDay(now()->addDays(30)));
        $this->assertNotEmpty($bast->number);

        $this->expectException(LogicException::class);
        $bast->update(['number' => 'X']);
    }

    public function test_deemed_acceptance_needs_admin_confirmation_and_is_flagged_without_contract(): void
    {
        $submission = $this->submission();
        AcceptanceSubmission::processDeemedAcceptance($submission->deadline_at->copy()->addMinute());
        $this->assertNull($submission->fresh()->bast());
        $this->asAdmin();

        Livewire::test(AdminProjectAcceptance::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('issueBast')->table($submission->fresh()));

        $bast = $submission->fresh()->bast();
        $this->assertSame(BastBasis::Deemed, $bast->basis);
        $this->assertFalse($bast->has_contract_basis);
        $this->assertSame(AcceptanceStatus::DeemedAccepted, $submission->fresh()->status);
    }

    public function test_down_payment_invoice_needs_no_bast_but_milestone_invoice_does(): void
    {
        $this->asAdmin();
        $dp = $this->project->paymentTerms()->where('type', PaymentTermType::Dp)->sole();

        Livewire::test(AdminProjectInvoices::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('invoiceDownPayment')->table(), ['payment_term_id' => $dp->getKey()])
            ->assertActionHidden(TestAction::make('invoiceMilestone')->table());

        $invoice = Invoice::query()->sole();
        $this->assertSame(12_000_000, (int) $invoice->total);
        $this->assertSame(InvoiceStatus::Draf, $invoice->status);

        $this->expectException(ValidationException::class);
        Invoice::draftForDownPayment($dp);
    }

    public function test_milestone_invoice_from_bast_is_issued_paid_and_verified(): void
    {
        Storage::fake('local');
        $submission = $this->submission();
        $submission->accept($this->pic);
        $bast = $submission->bast();
        $this->asAdmin();

        Livewire::test(AdminProjectInvoices::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('invoiceMilestone')->table(), ['bast_id' => $bast->getKey()]);

        $invoice = Invoice::query()->sole();
        $this->assertSame(28_000_000, (int) $invoice->total);
        $this->assertTrue($invoice->invoiceLines()->sole()->bast->is($bast));

        $this->asPic();
        Livewire::test(ProjectInvoices::class, ['record' => $this->project->getKey()])
            ->assertCanNotSeeTableRecords([$invoice]);

        $this->asAdmin();
        Livewire::test(AdminProjectInvoices::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('issueInvoice')->table($invoice));
        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Terbit, $invoice->status);
        $this->assertNotNull($invoice->number);
        $this->assertTrue($invoice->due_at->isSameDay(now()->addDays(14)));

        $this->asPic();
        Livewire::test(ProjectInvoices::class, ['record' => $this->project->getKey()])
            ->assertCanSeeTableRecords([$invoice])
            ->callAction(TestAction::make('uploadPayment')->table($invoice), [
                'amount' => 28_000_000,
                'proof' => UploadedFile::fake()->image('transfer.jpg'),
            ])
            ->assertHasNoFormErrors();
        $this->assertSame(InvoiceStatus::MenungguVerifikasi, $invoice->fresh()->status);

        $this->asAdmin();
        Livewire::test(AdminProjectInvoices::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('verifyPayment')->table($invoice), [
                'payment_id' => $invoice->payments()->value('id'),
                'decision' => 'verify',
            ]);

        $this->assertSame(InvoiceStatus::Lunas, $invoice->fresh()->status);
        $this->assertSame(0, $invoice->fresh()->outstandingAmount());
    }

    public function test_rejected_proof_puts_the_invoice_back_to_awaiting_payment(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('payment-proofs/a.jpg', 'x');
        $invoice = Invoice::draftForDownPayment($this->project->paymentTerms()->where('type', PaymentTermType::Dp)->sole());
        $invoice->issue();
        $payment = $invoice->submitPayment($this->pic, 'payment-proofs/a.jpg', 1_000);

        $invoice->rejectPayment($payment);

        $this->assertSame(InvoiceStatus::Terbit, $invoice->fresh()->status);
        $this->assertSame(0, $invoice->payments()->count());
    }

    public function test_documents_are_readable_by_admin_and_project_pic_only(): void
    {
        $submission = $this->submission();
        $submission->accept($this->pic);
        $bast = $submission->bast();
        $draft = Invoice::draftForBast($bast);

        $this->actingAs($this->admin, 'web');
        $this->get(route('documents.bast', $bast))->assertOk()->assertSee($bast->number)->assertSee('Aplikasi mobile.');
        $this->get(route('documents.invoice', $draft))->assertOk()->assertSee('DRAF');

        auth('web')->logout();
        $this->actingAs($this->pic->user, 'client');
        $this->get(route('documents.bast', $bast))->assertOk();
        $this->get(route('documents.invoice', $draft))->assertNotFound();

        $stranger = Pic::factory()->create();
        auth('client')->logout();
        $this->actingAs($stranger->user, 'client');
        $this->get(route('documents.bast', $bast))->assertNotFound();
    }

    public function test_change_request_is_delivered_with_a_milestone_and_billed_once_from_its_bast(): void
    {
        $cr = ForumThread::start($this->project, $this->pic->user, 'Modul gudang', ForumThreadLabel::Kebutuhan, 'Tolong.');
        $cr->process(ForumProcessedAction::ChangeRequest, 'Estimasi 5 hari kerja.', ['Menu POS bisa mencatat penjualan'], 5_000_000);

        $submission = AcceptanceSubmission::submit($this->project, $this->admin, [
            'name' => 'Milestone 1',
            'payment_term_id' => $this->project->paymentTerms()->where('type', PaymentTermType::Milestone)->value('id'),
            'feature_lineage_keys' => [$this->project->latestSealedPrdVersion()->prdFeatures()->value('lineage_key')],
            'change_request_ids' => [$cr->getKey()],
            'staging_url' => 'https://staging.contoh.id',
        ]);
        $this->assertSame(ForumProcessedAction::ChangeRequest, $submission->acceptanceExtras()->sole()->kind);

        $submission->accept($this->pic);
        $bast = $submission->bast();
        $this->assertSame(5_000_000, $bast->exclusions_snapshot['change_requests'][0]['amount']);
        $this->asAdmin();

        Livewire::test(AdminProjectInvoices::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('invoiceChangeRequests')->table(), ['bast_id' => $bast->getKey()])
            ->callAction(TestAction::make('invoiceMilestone')->table(), ['bast_id' => $bast->getKey()]);

        $crInvoice = Invoice::query()->whereHas('invoiceLines', fn ($query) => $query->where('kind', 'cr'))->sole();
        $this->assertSame(5_000_000, (int) $crInvoice->total);
        $this->assertTrue($crInvoice->invoiceLines()->sole()->forumThread->is($cr));
        $this->assertSame(2, Invoice::query()->count());

        $this->expectException(ValidationException::class);
        Invoice::draftForChangeRequests($bast);
    }

    public function test_change_request_needs_an_amount(): void
    {
        $cr = ForumThread::start($this->project, $this->pic->user, 'Modul gudang', ForumThreadLabel::Kebutuhan, 'Tolong.');

        $this->expectException(\InvalidArgumentException::class);
        $cr->process(ForumProcessedAction::ChangeRequest, 'Estimasi.', ['Kriteria']);
    }
}
