<?php

namespace App\Models;

use App\Enums\PrdAiProposalStatus;
use App\Enums\ScopeItemType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A change the PRD assistant suggests. Nothing touches the PRD until an admin applies it (M11).
 */
#[Fillable(['prd_version_id', 'prd_ai_message_id', 'type', 'payload', 'status', 'decided_by', 'decided_at'])]
class PrdAiProposal extends Model
{
    use HasUlids;

    public const AddFeature = 'tambah_fitur';

    public const AddVariable = 'tambah_variabel';

    public const AddValues = 'tambah_nilai';

    public const SetDecision = 'tetapkan_keputusan';

    public const ExcludeValue = 'kecualikan_nilai';

    public const AddOutOfScope = 'tambah_di_luar_lingkup';

    public const AddNfr = 'tambah_nfr';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => PrdAiProposalStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PrdVersion, $this>
     */
    public function prdVersion(): BelongsTo
    {
        return $this->belongsTo(PrdVersion::class, 'prd_version_id');
    }

    /**
     * Validate a tool call's arguments against this PRD version and store it as a pending proposal.
     *
     * @param  array<string, mixed>  $arguments
     */
    public static function propose(PrdVersion $version, PrdAiMessage $message, string $type, array $arguments): self
    {
        $text = fn (string $key, int $max = 2000): string => trim(mb_substr((string) ($arguments[$key] ?? ''), 0, $max));
        $fail = fn (string $reason) => throw ValidationException::withMessages(['proposal' => $reason]);

        $payload = match ($type) {
            self::AddFeature => ['title' => $text('title', 255), 'description' => $text('description')],
            self::AddVariable => ['feature_id' => self::featureIn($version, $arguments['feature_id'] ?? null)?->getKey() ?? $fail('feature_id tidak ada di PRD ini.'), 'name' => $text('name', 255), 'question' => $text('question', 500)],
            self::AddValues => [
                'variable_id' => self::variableIn($version, $arguments['variable_id'] ?? null)?->getKey() ?? $fail('variable_id tidak ada di PRD ini.'),
                'values' => collect((array) ($arguments['values'] ?? []))->map(fn (mixed $value): string => trim(mb_substr((string) $value, 0, 255)))->filter()->unique()->take(20)->values()->all(),
            ],
            self::SetDecision => ['value_id' => self::valueIn($version, $arguments['value_id'] ?? null)?->getKey() ?? $fail('value_id tidak ada di PRD ini.'), 'decision' => $text('decision'), 'verification_method' => $text('verification_method', 500)],
            self::ExcludeValue => ['value_id' => self::valueIn($version, $arguments['value_id'] ?? null)?->getKey() ?? $fail('value_id tidak ada di PRD ini.'), 'reason' => $text('reason', 1000)],
            self::AddOutOfScope => ['type' => ScopeItemType::tryFrom((string) ($arguments['type'] ?? ''))?->value ?? ScopeItemType::TidakDikerjakan->value, 'text' => $text('text')],
            self::AddNfr => ['category' => $text('category', 255), 'statement' => $text('statement'), 'threshold' => $text('threshold', 255), 'measurement' => $text('measurement', 255)],
            default => $fail("Tool {$type} tidak dikenal."),
        };

        $required = match ($type) {
            self::AddFeature => ['title'],
            self::AddVariable => ['name'],
            self::AddValues => ['values'],
            self::SetDecision => ['decision'],
            self::ExcludeValue => ['reason'],
            self::AddOutOfScope => ['text'],
            self::AddNfr => ['category', 'statement'],
        };

        foreach ($required as $key) {
            if (blank($payload[$key])) {
                $fail("{$key} wajib diisi.");
            }
        }

        return self::query()->create([
            'prd_version_id' => $version->getKey(),
            'prd_ai_message_id' => $message->getKey(),
            'type' => $type,
            'payload' => $payload,
            'status' => PrdAiProposalStatus::Menunggu,
        ]);
    }

    /**
     * Write the proposal into the draft PRD. The referenced rows are checked again: the admin may have edited since.
     */
    public function apply(User $admin): void
    {
        $version = $this->prdVersion;

        throw_unless($this->status === PrdAiProposalStatus::Menunggu, ValidationException::withMessages(['proposal' => 'Usulan ini sudah diputuskan.']));
        throw_unless($version->isEditable(), ValidationException::withMessages(['proposal' => 'PRD ini bukan draf lagi.']));

        $missing = ValidationException::withMessages(['proposal' => 'Bagian PRD yang dirujuk sudah tidak ada.']);
        $payload = $this->payload;

        DB::transaction(function () use ($version, $payload, $missing, $admin): void {
            match ($this->type) {
                self::AddFeature => $version->prdFeatures()->create([
                    'title' => $payload['title'],
                    'description' => $payload['description'] ?: null,
                    'position' => (int) $version->prdFeatures()->max('position') + 1,
                ]),
                self::AddVariable => (self::featureIn($version, $payload['feature_id']) ?? throw $missing)->prdVariables()->create([
                    'name' => $payload['name'],
                    'question' => $payload['question'] ?: null,
                    'position' => (int) PrdVariable::query()->where('prd_feature_id', $payload['feature_id'])->max('position') + 1,
                ]),
                self::AddValues => $this->addValues(self::variableIn($version, $payload['variable_id']) ?? throw $missing, $payload['values']),
                self::SetDecision => (self::valueIn($version, $payload['value_id']) ?? throw $missing)->update([
                    'decision' => $payload['decision'],
                    'verification_method' => $payload['verification_method'] ?: null,
                    'exclusion_reason' => null,
                ]),
                self::ExcludeValue => (self::valueIn($version, $payload['value_id']) ?? throw $missing)->update([
                    'decision' => null,
                    'exclusion_reason' => $payload['reason'],
                ]),
                self::AddOutOfScope => $version->prdScopeItems()->create([
                    'type' => $payload['type'],
                    'text' => $payload['text'],
                    'position' => (int) $version->prdScopeItems()->max('position') + 1,
                ]),
                self::AddNfr => $version->prdNfrs()->create([
                    'category' => $payload['category'],
                    'statement' => $payload['statement'],
                    'threshold' => $payload['threshold'] ?: null,
                    'measurement' => $payload['measurement'] ?: null,
                    'position' => (int) $version->prdNfrs()->max('position') + 1,
                ]),
            };

            $version->refreshDerivedState();
            $this->update(['status' => PrdAiProposalStatus::Diterapkan, 'decided_by' => $admin->getKey(), 'decided_at' => now()]);
        });
    }

    public function dismiss(User $admin): void
    {
        if ($this->status === PrdAiProposalStatus::Menunggu) {
            $this->update(['status' => PrdAiProposalStatus::Diabaikan, 'decided_by' => $admin->getKey(), 'decided_at' => now()]);
        }
    }

    /**
     * One line for the proposal card and for the AI's own memory of what it proposed.
     */
    public function describe(): string
    {
        $payload = $this->payload;
        $version = $this->prdVersion;

        return match ($this->type) {
            self::AddFeature => "Tambah fitur “{$payload['title']}”".(filled($payload['description']) ? ": {$payload['description']}" : ''),
            self::AddVariable => "Tambah variabel “{$payload['name']}” di fitur “".(self::featureIn($version, $payload['feature_id'])?->title ?? '?').'”'.(filled($payload['question']) ? " ({$payload['question']})" : ''),
            self::AddValues => 'Tambah nilai '.collect($payload['values'])->map(fn (string $value): string => "“{$value}”")->join(', ').' pada variabel “'.(self::variableIn($version, $payload['variable_id'])?->name ?? '?').'”',
            self::SetDecision => 'Keputusan untuk '.self::valueName($version, $payload['value_id']).": {$payload['decision']}".(filled($payload['verification_method']) ? " · verifikasi: {$payload['verification_method']}" : ''),
            self::ExcludeValue => 'Kecualikan '.self::valueName($version, $payload['value_id']).": {$payload['reason']}",
            self::AddOutOfScope => 'Di luar lingkup ('.ScopeItemType::from($payload['type'])->getLabel()."): {$payload['text']}",
            self::AddNfr => "NFR [{$payload['category']}] {$payload['statement']}".(filled($payload['threshold']) ? " · ambang: {$payload['threshold']}" : ''),
            default => $this->type,
        };
    }

    /**
     * @param  list<string>  $labels
     */
    private function addValues(PrdVariable $variable, array $labels): void
    {
        $existing = $variable->prdValues()->pluck('value_label')->map(fn (string $label): string => mb_strtolower($label))->all();
        $position = (int) $variable->prdValues()->max('position');

        foreach ($labels as $label) {
            if (! in_array(mb_strtolower($label), $existing, true)) {
                $variable->prdValues()->create(['value_label' => $label, 'position' => ++$position]);
            }
        }
    }

    private static function featureIn(PrdVersion $version, mixed $id): ?PrdFeature
    {
        return is_string($id) ? $version->prdFeatures()->whereKey($id)->first() : null;
    }

    private static function variableIn(PrdVersion $version, mixed $id): ?PrdVariable
    {
        return is_string($id) ? PrdVariable::query()->whereKey($id)->whereRelation('prdFeature', 'prd_version_id', $version->getKey())->first() : null;
    }

    private static function valueIn(PrdVersion $version, mixed $id): ?PrdValue
    {
        return is_string($id) ? PrdValue::query()->whereKey($id)->whereHas('prdVariable.prdFeature', fn ($query) => $query->where('prd_version_id', $version->getKey()))->first() : null;
    }

    private static function valueName(PrdVersion $version, string $id): string
    {
        $value = self::valueIn($version, $id);

        return $value ? "“{$value->prdVariable->name} = {$value->value_label}”" : '“?”';
    }
}
