<?php

namespace App\Models;

use App\Enums\DocumentType;
use App\Enums\ForumProcessedAction;
use App\Enums\InvoiceLineKind;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentTermType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

#[Fillable(['project_id', 'number', 'status', 'issued_at', 'due_at', 'total', 'cancel_reason', 'pdf_file_id'])]
class Invoice extends Model
{
    use HasUlids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'issued_at' => 'datetime',
            'due_at' => 'datetime',
            'total' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    /**
     * @return BelongsTo<StoredFile, $this>
     */
    public function pdfFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'pdf_file_id');
    }

    /**
     * @return HasMany<InvoiceLine, $this>
     */
    public function invoiceLines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class, 'invoice_id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'invoice_id');
    }

    /**
     * Invoice for a milestone term, which needs an issued BAST (AC-M15-11).
     */
    public static function draftForBast(Bast $bast): self
    {
        $milestone = $bast->acceptanceSubmission->milestone;
        $term = $milestone->paymentTerm;

        throw_if($term === null, ValidationException::withMessages(['bast_id' => 'Milestone ini belum terhubung ke termin pembayaran.']));
        throw_if(self::termIsInvoiced($term), ValidationException::withMessages(['bast_id' => "Termin {$term->label} sudah punya invoice."]));

        return self::draftWithLine($milestone->project, [
            'kind' => InvoiceLineKind::Milestone,
            'description' => "{$term->label} · {$milestone->name} (BAST {$bast->number})",
            'amount' => self::termAmount($term),
            'payment_term_id' => $term->getKey(),
            'bast_id' => $bast->getKey(),
        ]);
    }

    /**
     * Invoice for the down payment, which is billed before any work is accepted.
     */
    public static function draftForDownPayment(PaymentTerm $term): self
    {
        throw_unless($term->type === PaymentTermType::Dp, ValidationException::withMessages(['payment_term_id' => 'Hanya termin DP yang bisa ditagih tanpa BAST.']));
        throw_if(self::termIsInvoiced($term), ValidationException::withMessages(['payment_term_id' => "Termin {$term->label} sudah punya invoice."]));

        return self::draftWithLine($term->project, [
            'kind' => InvoiceLineKind::Dp,
            'description' => "{$term->label} ({$term->percent}% dari nilai kontrak)",
            'amount' => self::termAmount($term),
            'payment_term_id' => $term->getKey(),
        ]);
    }

    /**
     * Invoice the change requests delivered with an accepted milestone, one line per CR.
     */
    public static function draftForChangeRequests(Bast $bast): self
    {
        $requests = self::uninvoicedChangeRequests($bast);

        throw_if($requests->isEmpty(), ValidationException::withMessages(['bast_id' => 'Tidak ada change request yang belum ditagih di BAST ini.']));

        return DB::transaction(function () use ($bast, $requests): self {
            $invoice = self::query()->create([
                'project_id' => $bast->acceptanceSubmission->milestone->project_id,
                'status' => InvoiceStatus::Draf,
                'total' => (int) $requests->sum('cr_amount'),
            ]);

            foreach ($requests as $request) {
                $invoice->invoiceLines()->create([
                    'kind' => InvoiceLineKind::Cr,
                    'description' => "Change request: {$request->title} (BAST {$bast->number})",
                    'amount' => (int) $request->cr_amount,
                    'bast_id' => $bast->getKey(),
                    'forum_thread_id' => $request->getKey(),
                ]);
            }

            return $invoice;
        });
    }

    /**
     * @return Collection<int, ForumThread>
     */
    public static function uninvoicedChangeRequests(Bast $bast): Collection
    {
        $billed = InvoiceLine::query()
            ->whereNotNull('forum_thread_id')
            ->whereHas('invoice', fn (Builder $query): Builder => $query->where('status', '!=', InvoiceStatus::Batal))
            ->pluck('forum_thread_id');

        return ForumThread::query()
            ->whereIn('id', $bast->acceptanceSubmission->acceptanceExtras()->where('kind', ForumProcessedAction::ChangeRequest)->select('forum_thread_id'))
            ->whereNotIn('id', $billed)
            ->orderBy('created_at')
            ->get();
    }

    public static function termIsInvoiced(PaymentTerm $term): bool
    {
        return InvoiceLine::query()
            ->where('payment_term_id', $term->getKey())
            ->whereHas('invoice', fn (Builder $query): Builder => $query->where('status', '!=', InvoiceStatus::Batal))
            ->exists();
    }

    public static function termAmount(PaymentTerm $term): int
    {
        return (int) round(((int) $term->project->contract_value) * ((int) $term->percent) / 100);
    }

    /**
     * @param  array<string, mixed>  $line
     */
    private static function draftWithLine(Project $project, array $line): self
    {
        return DB::transaction(function () use ($project, $line): self {
            $invoice = self::query()->create([
                'project_id' => $project->getKey(),
                'status' => InvoiceStatus::Draf,
                'total' => $line['amount'],
            ]);

            $invoice->invoiceLines()->create($line);

            return $invoice;
        });
    }

    public function issue(): void
    {
        throw_unless($this->status === InvoiceStatus::Draf, LogicException::class, 'Hanya draf yang bisa diterbitkan.');

        $issuedAt = now();

        $this->update([
            'number' => DocumentSequence::issue(DocumentType::Invoice, $issuedAt),
            'status' => InvoiceStatus::Terbit,
            'issued_at' => $issuedAt,
            'due_at' => $issuedAt->copy()->addDays((int) Setting::get(Setting::InvoiceDueDays))->endOfDay(),
        ]);
    }

    public function cancel(string $reason): void
    {
        throw_if(in_array($this->status, [InvoiceStatus::Lunas, InvoiceStatus::Batal], true), LogicException::class, 'Invoice ini tidak bisa dibatalkan.');
        throw_if($this->payments()->whereNotNull('verified_at')->exists(), LogicException::class, 'Sudah ada pembayaran terverifikasi.');

        $this->update(['status' => InvoiceStatus::Batal, 'cancel_reason' => $reason]);
    }

    public function isVisibleToClient(): bool
    {
        return $this->status !== InvoiceStatus::Draf;
    }

    public function paidAmount(): int
    {
        return (int) $this->payments()->whereNotNull('verified_at')->sum('amount');
    }

    public function outstandingAmount(): int
    {
        return max(0, (int) $this->total - $this->paidAmount());
    }

    /**
     * The PIC uploads a transfer receipt; the admin checks it against the bank.
     */
    public function submitPayment(Pic $pic, string $proofPath, int $amount): Payment
    {
        throw_unless(in_array($this->status, [InvoiceStatus::Terbit, InvoiceStatus::MenungguVerifikasi], true), LogicException::class, 'Invoice ini tidak sedang menunggu pembayaran.');
        throw_if($amount <= 0, ValidationException::withMessages(['amount' => 'Nominal harus lebih dari 0.']));

        return DB::transaction(function () use ($pic, $proofPath, $amount): Payment {
            $payment = $this->payments()->create([
                'amount' => $amount,
                'proof_file_id' => StoredFile::fromDisk('local', $proofPath, $pic->user, $this)->getKey(),
                'uploaded_by_pic_id' => $pic->getKey(),
                'uploaded_at' => now(),
            ]);

            $this->update(['status' => InvoiceStatus::MenungguVerifikasi]);

            return $payment;
        });
    }

    public function verifyPayment(Payment $payment, User $admin): void
    {
        throw_unless($payment->invoice_id === $this->getKey() && $payment->verified_at === null, LogicException::class, 'Pembayaran tidak valid.');

        DB::transaction(function () use ($payment, $admin): void {
            $payment->update(['verified_by' => $admin->getKey(), 'verified_at' => now()]);

            $this->update(['status' => $this->outstandingAmount() === 0 ? InvoiceStatus::Lunas : $this->statusWhileUnpaid()]);
        });
    }

    public function rejectPayment(Payment $payment): void
    {
        throw_unless($payment->invoice_id === $this->getKey() && $payment->verified_at === null, LogicException::class, 'Pembayaran tidak valid.');

        DB::transaction(function () use ($payment): void {
            $payment->delete();

            $this->update(['status' => $this->statusWhileUnpaid()]);
        });
    }

    private function statusWhileUnpaid(): InvoiceStatus
    {
        return $this->payments()->whereNull('verified_at')->exists() ? InvoiceStatus::MenungguVerifikasi : InvoiceStatus::Terbit;
    }
}
