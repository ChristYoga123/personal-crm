<?php

namespace App\Models;

use App\Enums\DocumentType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

#[Fillable(['doc_type', 'year', 'last_number', 'format'])]
class DocumentSequence extends Model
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
            'doc_type' => DocumentType::class,
            'year' => 'integer',
            'last_number' => 'integer',
        ];
    }

    /**
     * Reserve the next number for a document type in the year of $issuedAt.
     *
     * The number is final once returned: the caller stores it on the document, so changing
     * the format later never rewrites numbers that were already issued (AC-M21-01).
     */
    public static function issue(DocumentType $type, ?CarbonInterface $issuedAt = null): string
    {
        $issuedAt ??= now();
        $format = Setting::get(Setting::DocumentFormats)[$type->value] ?? $type->defaultFormat();

        $sequence = DB::transaction(function () use ($type, $issuedAt, $format): self {
            $sequence = static::query()
                ->where('doc_type', $type)
                ->where('year', $issuedAt->year)
                ->lockForUpdate()
                ->first()
                ?? static::query()->create([
                    'doc_type' => $type,
                    'year' => $issuedAt->year,
                    'last_number' => 0,
                    'format' => $format,
                ]);

            $sequence->update(['last_number' => $sequence->last_number + 1, 'format' => $format]);

            return $sequence;
        });

        return static::render($format, $sequence->last_number, $issuedAt);
    }

    /**
     * Fill the tokens {YYYY}, {YY}, {MM} and {SEQ} (three digits, zero padded).
     */
    public static function render(string $format, int $number, CarbonInterface $issuedAt): string
    {
        return strtr($format, [
            '{YYYY}' => $issuedAt->format('Y'),
            '{YY}' => $issuedAt->format('y'),
            '{MM}' => $issuedAt->format('m'),
            '{SEQ}' => str_pad((string) $number, 3, '0', STR_PAD_LEFT),
        ]);
    }
}
