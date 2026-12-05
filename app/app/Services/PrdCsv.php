<?php

namespace App\Services;

use App\Enums\ScopeItemType;
use App\Models\Brief;
use App\Models\BriefItem;
use App\Models\PrdVersion;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PRD ⇄ CSV, so a PRD can be drafted by any AI outside the app: copy the meeting notes as Markdown (with the format
 * instructions), let the AI answer with CSV, import it. One row per item; the `jenis` column says which columns count.
 * Importing makes the draft match the CSV.
 */
class PrdCsv
{
    public const Columns = ['no', 'jenis', 'fitur', 'deskripsi', 'variabel', 'pertanyaan', 'nilai', 'keputusan', 'verifikasi', 'alasan_dikecualikan', 'kategori', 'ambang', 'cara_ukur'];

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

        $features = $version->prdFeatures()->orderBy('position')->with(['prdVariables' => fn ($query) => $query->orderBy('position'), 'prdVariables.prdValues' => fn ($query) => $query->orderBy('position')])->get();

        foreach ($features->values() as $f => $feature) {
            $rows[] = ['no' => $f + 1, 'jenis' => 'fitur', 'fitur' => $feature->title, 'deskripsi' => $feature->description];

            foreach ($feature->prdVariables->values() as $v => $variable) {
                $rows[] = ['no' => ($f + 1).'.'.($v + 1), 'jenis' => 'variabel', 'fitur' => $feature->title, 'variabel' => $variable->name, 'pertanyaan' => $variable->question];

                foreach ($variable->prdValues->values() as $n => $value) {
                    $rows[] = ['no' => ($f + 1).'.'.($v + 1).'.'.($n + 1), 'jenis' => 'nilai', 'fitur' => $feature->title, 'variabel' => $variable->name, 'nilai' => $value->value_label, 'keputusan' => $value->decision, 'verifikasi' => $value->verification_method, 'alasan_dikecualikan' => $value->exclusion_reason];
                }
            }
        }

        foreach ($version->prdScopeItems()->orderBy('position')->get()->values() as $i => $item) {
            $rows[] = ['no' => $i + 1, 'jenis' => 'lingkup', 'deskripsi' => $item->text, 'kategori' => $item->type instanceof ScopeItemType ? $item->type->value : $item->type];
        }

        foreach ($version->prdNfrs()->orderBy('position')->get()->values() as $i => $nfr) {
            $rows[] = ['no' => $i + 1, 'jenis' => 'nfr', 'deskripsi' => $nfr->statement, 'kategori' => $nfr->category, 'ambang' => $nfr->threshold, 'cara_ukur' => $nfr->measurement];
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

        $depth = match ($row['jenis']) {
            'variabel' => 2,
            'nilai' => 3,
            default => 1,
        };

        if (filled($row['no']) && ! preg_match('/^[1-9]\d*(\.[1-9]\d*){'.($depth - 1).'}$/', $row['no'])) {
            return "no \"{$row['no']}\" tidak sesuai untuk jenis {$row['jenis']} (contoh: ".['1', '1.2', '1.2.3'][$depth - 1].').';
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
     * Make the draft match the CSV: items it mentions are updated in place (keeping their lineage keys, so comments,
     * questions and tickets stay attached), new ones are added, and everything else is removed. A filled `no` (1, 1.2, 1.2.3; lingkup/nfr 1, 2, …) points at the item in that
     * position: it is updated, renamed included, or created when that number does not exist yet. An empty `no` matches
     * by name instead.
     *
     * @return array{features: int, variables: int, values: int, scope: int, nfrs: int, deleted: int} how many were added, changed or removed
     */
    public static function import(PrdVersion $version, string $contents): array
    {
        throw_unless($version->isEditable(), ValidationException::withMessages(['file' => 'Impor hanya bisa ke PRD draf. Buat revisi PRD dulu.']));

        $rows = self::parse($contents);
        $importer = new PrdCsvImport($version);

        DB::transaction(function () use ($version, $rows, $importer): void {
            foreach ($rows as $row) {
                $importer->apply($row);
            }

            $importer->finish();

            $version->refreshDerivedState();
        });

        return $importer->counts;
    }

    public static function same(?string $left, string $right): bool
    {
        return mb_strtolower(trim((string) $left)) === mb_strtolower(trim($right));
    }
}
