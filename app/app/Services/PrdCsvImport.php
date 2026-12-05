<?php

namespace App\Services;

use App\Models\PrdFeature;
use App\Models\PrdNfr;
use App\Models\PrdScopeItem;
use App\Models\PrdValue;
use App\Models\PrdVariable;
use App\Models\PrdVersion;
use Illuminate\Database\Eloquent\Model;

/**
 * One CSV import into a draft (see {@see PrdCsv::import()}). Numbers refer to the order the draft had before the
 * import started, so items created along the way never shift what a later number points at.
 */
class PrdCsvImport
{
    /**
     * @var array{features: int, variables: int, values: int, scope: int, nfrs: int, deleted: int}
     */
    public array $counts = ['features' => 0, 'variables' => 0, 'values' => 0, 'scope' => 0, 'nfrs' => 0, 'deleted' => 0];

    /**
     * Every item the CSV mentions, in the order it first appears; whatever is not here is removed by {@see finish()}.
     *
     * @var array{features: array<string, PrdFeature>, variables: array<string, PrdVariable>, values: array<string, PrdValue>, scope: array<string, PrdScopeItem>, nfrs: array<string, PrdNfr>}
     */
    private array $seen = ['features' => [], 'variables' => [], 'values' => [], 'scope' => [], 'nfrs' => []];

    /**
     * @var list<PrdFeature>
     */
    private array $features;

    /**
     * @var array<string, list<PrdVariable>>
     */
    private array $variables = [];

    /**
     * @var array<string, list<PrdValue>>
     */
    private array $values = [];

    /**
     * @var list<PrdScopeItem>
     */
    private array $scopeItems;

    /**
     * @var list<PrdNfr>
     */
    private array $nfrs;

    /**
     * Items this import created for a number, keyed like "fitur:5" or "variabel:5.1".
     *
     * @var array<string, Model>
     */
    private array $created = [];

    /**
     * Names numbered rows used for an item ("fitur:login", "variabel:<feature id>:salah sandi"), so unnumbered rows
     * that still use an old name find the item renamed by number.
     *
     * @var array<string, Model>
     */
    private array $aliases = [];

    public function __construct(private PrdVersion $version)
    {
        $this->features = $version->prdFeatures()->orderBy('position')->with([
            'prdVariables' => fn ($query) => $query->orderBy('position'),
            'prdVariables.prdValues' => fn ($query) => $query->orderBy('position'),
        ])->get()->values()->all();

        foreach ($this->features as $feature) {
            $this->variables[$feature->getKey()] = $feature->prdVariables->values()->all();

            foreach ($feature->prdVariables as $variable) {
                $this->values[$variable->getKey()] = $variable->prdValues->values()->all();
            }
        }

        $this->scopeItems = $version->prdScopeItems()->orderBy('position')->get()->values()->all();
        $this->nfrs = $version->prdNfrs()->orderBy('position')->get()->values()->all();
    }

    /**
     * @param  array<string, string>  $row
     */
    public function apply(array $row): void
    {
        $number = filled($row['no']) ? array_map('intval', explode('.', $row['no'])) : [];

        match ($row['jenis']) {
            'fitur' => $this->feature($row, $number[0] ?? null, own: true),
            'variabel' => $this->variable($row, $number[0] ?? null, $number[1] ?? null, own: true),
            'nilai' => $this->value($row, $number),
            'lingkup' => $this->scopeItem($row, $number[0] ?? null),
            'nfr' => $this->nfr($row, $number[0] ?? null),
        };
    }

    /**
     * @param  array<string, string>  $row
     */
    private function feature(array $row, ?int $number, bool $own = false): PrdFeature
    {
        /** @var PrdFeature|null $feature */
        $feature = $number !== null
            ? ($this->created["fitur:{$number}"] ?? $this->features[$number - 1] ?? null)
            : ($this->aliases['fitur:'.self::key($row['fitur'])] ?? $this->version->prdFeatures()->get()->first(fn (PrdFeature $feature): bool => PrdCsv::same($feature->title, $row['fitur'])));

        if ($number !== null && $feature !== null) {
            $this->aliases['fitur:'.self::key($row['fitur'])] = $feature;
        }

        if ($feature === null) {
            $feature = $this->version->prdFeatures()->create([
                'title' => $row['fitur'],
                'description' => $own ? ($row['deskripsi'] ?: null) : null,
                'position' => (int) $this->version->prdFeatures()->max('position') + 1,
            ]);
            $this->counts['features']++;

            if ($number !== null) {
                $this->created["fitur:{$number}"] = $feature;
            }

            return $this->see('features', $feature);
        }

        if ($own) {
            $this->save($feature, [
                ...($number !== null ? ['title' => $row['fitur']] : []),
                'description' => $row['deskripsi'] ?: null,
            ], 'features');
        }

        return $this->see('features', $feature);
    }

    /**
     * @param  array<string, string>  $row
     */
    private function variable(array $row, ?int $featureNumber, ?int $number, bool $own = false): PrdVariable
    {
        $feature = $this->feature($row, $featureNumber);
        $key = "variabel:{$featureNumber}.{$number}";

        /** @var PrdVariable|null $variable */
        $variable = $number !== null && $featureNumber !== null
            ? ($this->created[$key] ?? $this->variables[$feature->getKey()][$number - 1] ?? null)
            : ($this->aliases['variabel:'.$feature->getKey().':'.self::key($row['variabel'])] ?? $feature->prdVariables()->get()->first(fn (PrdVariable $variable): bool => PrdCsv::same($variable->name, $row['variabel'])));

        if ($number !== null && $variable !== null) {
            $this->aliases['variabel:'.$feature->getKey().':'.self::key($row['variabel'])] = $variable;
        }

        if ($variable === null) {
            $variable = $feature->prdVariables()->create([
                'name' => $row['variabel'],
                'question' => $row['pertanyaan'] ?: null,
                'position' => (int) $feature->prdVariables()->max('position') + 1,
            ]);
            $this->counts['variables']++;

            if ($number !== null && $featureNumber !== null) {
                $this->created[$key] = $variable;
            }

            return $this->see('variables', $variable);
        }

        $this->save($variable, [
            ...($own && $number !== null ? ['name' => $row['variabel']] : []),
            ...($own || filled($row['pertanyaan']) ? ['question' => $row['pertanyaan'] ?: null] : []),
        ], 'variables');

        return $this->see('variables', $variable);
    }

    /**
     * The row is the whole truth for the value: empty decision and exclusion make it undecided again.
     *
     * @param  array<string, string>  $row
     * @param  list<int>  $number
     */
    private function value(array $row, array $number): void
    {
        $variable = $this->variable($row, $number[0] ?? null, $number[1] ?? null);
        $valueNumber = $number[2] ?? null;

        /** @var PrdValue|null $value */
        $value = $valueNumber !== null
            ? ($this->created["nilai:{$row['no']}"] ?? $this->values[$variable->getKey()][$valueNumber - 1] ?? null)
            : $variable->prdValues()->get()->first(fn (PrdValue $value): bool => PrdCsv::same($value->value_label, $row['nilai']));

        $changes = [
            'decision' => $row['keputusan'] ?: null,
            'verification_method' => filled($row['keputusan']) ? ($row['verifikasi'] ?: null) : null,
            'exclusion_reason' => $row['alasan_dikecualikan'] ?: null,
        ];

        if ($value === null) {
            $value = $variable->prdValues()->create([
                'value_label' => $row['nilai'],
                'position' => (int) $variable->prdValues()->max('position') + 1,
                ...$changes,
            ]);
            $this->counts['values']++;

            if ($valueNumber !== null) {
                $this->created["nilai:{$row['no']}"] = $value;
            }

            $this->see('values', $value);

            return;
        }

        $this->see('values', $value);
        $this->save($value, [...($valueNumber !== null ? ['value_label' => $row['nilai']] : []), ...$changes], 'values');
    }

    /**
     * @param  array<string, string>  $row
     */
    private function scopeItem(array $row, ?int $number): void
    {
        /** @var PrdScopeItem|null $item */
        $item = $number !== null
            ? ($this->created["lingkup:{$number}"] ?? $this->scopeItems[$number - 1] ?? null)
            : $this->version->prdScopeItems()->get()->first(fn (PrdScopeItem $item): bool => PrdCsv::same($item->text, $row['deskripsi']));

        if ($item === null) {
            $item = $this->version->prdScopeItems()->create([
                'type' => $row['kategori'],
                'text' => $row['deskripsi'],
                'position' => (int) $this->version->prdScopeItems()->max('position') + 1,
            ]);
            $this->counts['scope']++;

            if ($number !== null) {
                $this->created["lingkup:{$number}"] = $item;
            }

            $this->see('scope', $item);

            return;
        }

        $this->see('scope', $item);
        $this->save($item, ['type' => $row['kategori'], 'text' => $row['deskripsi']], 'scope');
    }

    /**
     * @param  array<string, string>  $row
     */
    private function nfr(array $row, ?int $number): void
    {
        /** @var PrdNfr|null $nfr */
        $nfr = $number !== null
            ? ($this->created["nfr:{$number}"] ?? $this->nfrs[$number - 1] ?? null)
            : $this->version->prdNfrs()->get()->first(fn (PrdNfr $nfr): bool => PrdCsv::same($nfr->statement, $row['deskripsi']));

        if ($nfr === null) {
            $nfr = $this->version->prdNfrs()->create([
                'category' => $row['kategori'],
                'statement' => $row['deskripsi'],
                'threshold' => $row['ambang'] ?: null,
                'measurement' => $row['cara_ukur'] ?: null,
                'position' => (int) $this->version->prdNfrs()->max('position') + 1,
            ]);
            $this->counts['nfrs']++;

            if ($number !== null) {
                $this->created["nfr:{$number}"] = $nfr;
            }

            $this->see('nfrs', $nfr);

            return;
        }

        $this->see('nfrs', $nfr);
        $this->save($nfr, ['category' => $row['kategori'], 'statement' => $row['deskripsi'], 'threshold' => $row['ambang'] ?: null, 'measurement' => $row['cara_ukur'] ?: null], 'nfrs');
    }

    /**
     * Remove what the CSV no longer mentions and put the rest in CSV order.
     */
    public function finish(): void
    {
        $seenFeatures = array_keys($this->seen['features']);
        $seenVariables = array_keys($this->seen['variables']);
        $seenValues = array_keys($this->seen['values']);

        $deletions = [
            $this->version->prdFeatures()->whereKeyNot($seenFeatures),
            PrdVariable::query()->whereIn('prd_feature_id', $seenFeatures)->whereKeyNot($seenVariables),
            PrdValue::query()->whereIn('prd_variable_id', $seenVariables)->whereKeyNot($seenValues),
            $this->version->prdScopeItems()->whereKeyNot(array_keys($this->seen['scope'])),
            $this->version->prdNfrs()->whereKeyNot(array_keys($this->seen['nfrs'])),
        ];

        foreach ($deletions as $query) {
            $this->counts['deleted'] += $query->get()->each->delete()->count();
        }

        foreach (['features', 'scope', 'nfrs'] as $bucket) {
            foreach (array_values($this->seen[$bucket]) as $index => $item) {
                $item->updateQuietly(['position' => $index + 1]);
            }
        }

        foreach (collect($this->seen['variables'])->groupBy('prd_feature_id') as $variables) {
            $variables->values()->each(fn (PrdVariable $variable, int $index) => $variable->updateQuietly(['position' => $index + 1]));
        }

        foreach (collect($this->seen['values'])->groupBy('prd_variable_id') as $values) {
            $values->values()->each(fn (PrdValue $value, int $index) => $value->updateQuietly(['position' => $index + 1]));
        }
    }

    /**
     * @template TModel of Model
     *
     * @param  TModel  $model
     * @return TModel
     */
    private function see(string $bucket, Model $model): Model
    {
        $this->seen[$bucket][$model->getKey()] ??= $model;

        return $model;
    }

    private static function key(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function save(Model $model, array $changes, string $counter): void
    {
        $model->fill($changes);

        if ($model->isDirty()) {
            $model->save();
            $this->counts[$counter]++;
        }
    }
}
