<?php

namespace App\Services;

use App\Enums\ScopeItemType;
use App\Models\Brief;
use App\Models\BriefItem;
use App\Models\PrdFeature;
use App\Models\PrdValue;
use App\Models\PrdVariable;
use App\Models\PrdVersion;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PRD ⇄ CSV, so a PRD can be drafted by any AI outside the app: copy the meeting notes as Markdown (with the format
 * instructions), let the AI answer with CSV, import it. One row per item; the `jenis` column says which columns count.
 * Importing merges into the draft by name (feature title, variable name, value label) and never deletes.
 */
class PrdCsv
{
    public const Columns = ['jenis', 'fitur', 'deskripsi', 'variabel', 'pertanyaan', 'nilai', 'keputusan', 'verifikasi', 'alasan_dikecualikan', 'kategori', 'ambang', 'cara_ukur'];

    public const Kinds = ['fitur', 'variabel', 'nilai', 'lingkup', 'nfr'];

    public static function templatePath(): string
    {
        return resource_path('prd/template-prd.csv');
    }

    /**
     * Every meeting note of the project as one Markdown document, followed by the instructions for the AI.
     */
    public static function meetingNotesMarkdown(Project $project): string
    {
        $briefs = Brief::query()->where('project_id', $project->getKey())->with('briefItems')->orderBy('meeting_at')->orderBy('created_at')->get();

        $notes = $briefs->map(function (Brief $brief): string {
            $items = $brief->briefItems->map(fn (BriefItem $item): string => '- ['.$item->kind->getLabel().'] '.trim((string) $item->text));

            return implode("\n\n", array_filter([
                '## '.$brief->title.($brief->meeting_at ? ' ('.$brief->meeting_at->translatedFormat('j F Y H:i').')' : ''),
                trim((string) $brief->body),
                $items->isEmpty() ? null : "Poin:\n".$items->join("\n"),
            ]));
        });

        $instructions = strtr((string) file_get_contents(resource_path('prd/instruksi-ai.md')), [
            '{{header}}' => implode(',', self::Columns),
            '{{template}}' => trim((string) file_get_contents(self::templatePath())),
        ]);

        return implode("\n\n", [
            "# Catatan rapat: {$project->name}".($project->client ? " · Klien: {$project->client->name}" : ''),
            $notes->isEmpty() ? '_Belum ada catatan rapat._' : $notes->join("\n\n"),
            '---',
            trim($instructions),
        ])."\n";
    }

    public static function export(PrdVersion $version): string
    {
        $rows = [];

        foreach ($version->prdFeatures()->orderBy('position')->with(['prdVariables' => fn ($query) => $query->orderBy('position'), 'prdVariables.prdValues' => fn ($query) => $query->orderBy('position')])->get() as $feature) {
            $rows[] = ['jenis' => 'fitur', 'fitur' => $feature->title, 'deskripsi' => $feature->description];

            foreach ($feature->prdVariables as $variable) {
                $rows[] = ['jenis' => 'variabel', 'fitur' => $feature->title, 'variabel' => $variable->name, 'pertanyaan' => $variable->question];

                foreach ($variable->prdValues as $value) {
                    $rows[] = ['jenis' => 'nilai', 'fitur' => $feature->title, 'variabel' => $variable->name, 'nilai' => $value->value_label, 'keputusan' => $value->decision, 'verifikasi' => $value->verification_method, 'alasan_dikecualikan' => $value->exclusion_reason];
                }
            }
        }

        foreach ($version->prdScopeItems()->orderBy('position')->get() as $item) {
            $rows[] = ['jenis' => 'lingkup', 'deskripsi' => $item->text, 'kategori' => $item->type instanceof ScopeItemType ? $item->type->value : $item->type];
        }

        foreach ($version->prdNfrs()->orderBy('position')->get() as $nfr) {
            $rows[] = ['jenis' => 'nfr', 'deskripsi' => $nfr->statement, 'kategori' => $nfr->category, 'ambang' => $nfr->threshold, 'cara_ukur' => $nfr->measurement];
        }

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\u{FEFF}");
        fputcsv($handle, self::Columns, escape: '');

        foreach ($rows as $row) {
            fputcsv($handle, array_map(fn (string $column): string => (string) ($row[$column] ?? ''), self::Columns), escape: '');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * @return list<array<string, string>> rows keyed by column, validated
     *
     * @throws ValidationException listing every problem with its line number
     */
    public static function parse(string $contents): array
    {
        $contents = preg_replace('/^\x{FEFF}/u', '', str_replace(["\r\n", "\r"], "\n", $contents));
        $firstLine = strtok($contents, "\n") ?: '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $contents);
        rewind($handle);

        $header = array_map(fn (?string $cell): string => mb_strtolower(trim((string) $cell)), fgetcsv($handle, separator: $delimiter, escape: '') ?: []);
        $missing = array_diff(['jenis', 'fitur', 'variabel', 'nilai'], $header);

        if ($missing !== []) {
            fclose($handle);

            throw ValidationException::withMessages(['file' => 'Header CSV tidak dikenali. Baris pertama harus: '.implode(',', self::Columns)]);
        }

        $rows = [];
        $errors = [];
        $line = 1;

        while (($cells = fgetcsv($handle, separator: $delimiter, escape: '')) !== false) {
            $line++;

            if ($cells === [null] || collect($cells)->every(fn (?string $cell): bool => blank($cell))) {
                continue;
            }

            $row = [];
            foreach (self::Columns as $column) {
                $index = array_search($column, $header, true);
                $row[$column] = $index === false ? '' : trim((string) ($cells[$index] ?? ''));
            }
            $row['jenis'] = mb_strtolower($row['jenis']);

            $problem = self::problemIn($row);
            if ($problem !== null) {
                $errors[] = "Baris {$line}: {$problem}";

                continue;
            }

            $rows[] = $row;
        }

        fclose($handle);

        if ($errors !== []) {
            throw ValidationException::withMessages(['file' => array_slice($errors, 0, 20)]);
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'CSV tidak berisi baris data.']);
        }

        return $rows;
    }

    /**
     * @param  array<string, string>  $row
     */
    private static function problemIn(array $row): ?string
    {
        $required = match ($row['jenis']) {
            'fitur' => ['fitur'],
            'variabel' => ['fitur', 'variabel'],
            'nilai' => ['fitur', 'variabel', 'nilai'],
            'lingkup', 'nfr' => ['deskripsi', 'kategori'],
            default => null,
        };

        if ($required === null) {
            return "jenis \"{$row['jenis']}\" tidak dikenal (pakai: ".implode(', ', self::Kinds).').';
        }

        $empty = array_filter($required, fn (string $column): bool => blank($row[$column]));
        if ($empty !== []) {
            return 'kolom '.implode(', ', $empty).' wajib diisi untuk jenis '.$row['jenis'].'.';
        }

        if ($row['jenis'] === 'nilai' && filled($row['keputusan']) && filled($row['alasan_dikecualikan'])) {
            return 'isi keputusan atau alasan_dikecualikan, tidak keduanya.';
        }

        if ($row['jenis'] === 'lingkup' && ScopeItemType::tryFrom($row['kategori']) === null) {
            return 'kategori lingkup harus salah satu dari: '.implode(', ', array_map(fn (ScopeItemType $type): string => $type->value, ScopeItemType::cases())).'.';
        }

        foreach (['fitur' => 255, 'variabel' => 255, 'nilai' => 255, 'verifikasi' => 255, 'ambang' => 255, 'cara_ukur' => 255] as $column => $max) {
            if (mb_strlen($row[$column]) > $max) {
                return "kolom {$column} lebih dari {$max} karakter.";
            }
        }

        return null;
    }

    /**
     * Merge the CSV into the draft.
     *
     * @return array{features: int, variables: int, values: int, scope: int, nfrs: int} how many were added or changed
     */
    public static function import(PrdVersion $version, string $contents): array
    {
        throw_unless($version->isEditable(), ValidationException::withMessages(['file' => 'Impor hanya bisa ke PRD draf. Buat revisi PRD dulu.']));

        $rows = self::parse($contents);
        $counts = ['features' => 0, 'variables' => 0, 'values' => 0, 'scope' => 0, 'nfrs' => 0];

        DB::transaction(function () use ($version, $rows, &$counts): void {
            foreach ($rows as $row) {
                match ($row['jenis']) {
                    'fitur' => self::feature($version, $row, $counts),
                    'variabel' => self::variable($version, $row, $counts),
                    'nilai' => self::value($version, $row, $counts),
                    'lingkup' => self::scopeItem($version, $row, $counts),
                    'nfr' => self::nfr($version, $row, $counts),
                };
            }

            $version->refreshDerivedState();
        });

        return $counts;
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<string, int>  $counts
     */
    private static function feature(PrdVersion $version, array $row, array &$counts): PrdFeature
    {
        $feature = $version->prdFeatures()->get()->first(fn (PrdFeature $feature): bool => self::same($feature->title, $row['fitur']));

        if ($feature === null) {
            $counts['features']++;

            return $version->prdFeatures()->create([
                'title' => $row['fitur'],
                'description' => $row['deskripsi'] ?: null,
                'position' => (int) $version->prdFeatures()->max('position') + 1,
            ]);
        }

        if ($row['jenis'] === 'fitur' && filled($row['deskripsi']) && $row['deskripsi'] !== $feature->description) {
            $feature->update(['description' => $row['deskripsi']]);
            $counts['features']++;
        }

        return $feature;
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<string, int>  $counts
     */
    private static function variable(PrdVersion $version, array $row, array &$counts): PrdVariable
    {
        $feature = self::feature($version, $row, $counts);
        $variable = $feature->prdVariables()->get()->first(fn (PrdVariable $variable): bool => self::same($variable->name, $row['variabel']));

        if ($variable === null) {
            $counts['variables']++;

            return $feature->prdVariables()->create([
                'name' => $row['variabel'],
                'question' => $row['pertanyaan'] ?: null,
                'position' => (int) $feature->prdVariables()->max('position') + 1,
            ]);
        }

        if (filled($row['pertanyaan']) && $row['pertanyaan'] !== $variable->question) {
            $variable->update(['question' => $row['pertanyaan']]);
            $counts['variables']++;
        }

        return $variable;
    }

    /**
     * Empty decision and exclusion leave an existing value as it is; filling one clears the other.
     *
     * @param  array<string, string>  $row
     * @param  array<string, int>  $counts
     */
    private static function value(PrdVersion $version, array $row, array &$counts): void
    {
        $variable = self::variable($version, $row, $counts);
        $value = $variable->prdValues()->get()->first(fn (PrdValue $value): bool => self::same($value->value_label, $row['nilai']));

        $changes = match (true) {
            filled($row['keputusan']) => ['decision' => $row['keputusan'], 'verification_method' => $row['verifikasi'] ?: null, 'exclusion_reason' => null],
            filled($row['alasan_dikecualikan']) => ['decision' => null, 'verification_method' => null, 'exclusion_reason' => $row['alasan_dikecualikan']],
            default => [],
        };

        if ($value === null) {
            $variable->prdValues()->create([
                'value_label' => $row['nilai'],
                'position' => (int) $variable->prdValues()->max('position') + 1,
                ...$changes,
            ]);
            $counts['values']++;

            return;
        }

        $value->fill($changes);

        if ($value->isDirty()) {
            $value->save();
            $counts['values']++;
        }
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<string, int>  $counts
     */
    private static function scopeItem(PrdVersion $version, array $row, array &$counts): void
    {
        if ($version->prdScopeItems()->get()->contains(fn ($item): bool => self::same($item->text, $row['deskripsi']))) {
            return;
        }

        $version->prdScopeItems()->create([
            'type' => $row['kategori'],
            'text' => $row['deskripsi'],
            'position' => (int) $version->prdScopeItems()->max('position') + 1,
        ]);
        $counts['scope']++;
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<string, int>  $counts
     */
    private static function nfr(PrdVersion $version, array $row, array &$counts): void
    {
        $nfr = $version->prdNfrs()->get()->first(fn ($nfr): bool => self::same($nfr->statement, $row['deskripsi']));

        if ($nfr === null) {
            $version->prdNfrs()->create([
                'category' => $row['kategori'],
                'statement' => $row['deskripsi'],
                'threshold' => $row['ambang'] ?: null,
                'measurement' => $row['cara_ukur'] ?: null,
                'position' => (int) $version->prdNfrs()->max('position') + 1,
            ]);
            $counts['nfrs']++;

            return;
        }

        $nfr->fill(array_filter(['category' => $row['kategori'], 'threshold' => $row['ambang'], 'measurement' => $row['cara_ukur']], 'filled'));

        if ($nfr->isDirty()) {
            $nfr->save();
            $counts['nfrs']++;
        }
    }

    private static function same(?string $left, string $right): bool
    {
        return mb_strtolower(trim((string) $left)) === mb_strtolower(trim($right));
    }
}
