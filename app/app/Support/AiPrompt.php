<?php

namespace App\Support;

use App\Enums\ScopeItemType;
use App\Enums\TicketType;
use App\Models\PrdFeature;
use App\Models\PrdNfr;
use App\Models\PrdScopeItem;
use App\Models\PrdValue;
use App\Models\PrdVersion;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketAc;

/**
 * Builds a ready-to-paste brief for an AI coding assistant from what the CRM already knows (feature ACs, ticket
 * reports, task context), so nobody retypes requirements. Screenshots are pasted by hand.
 */
class AiPrompt
{
    public static function forFeature(PrdFeature $feature, ?string $onlyAcLineageKey = null): string
    {
        $feature->loadMissing(['prdVersion.prd.project.client', 'prdVariables.prdValues']);
        $version = $feature->prdVersion;
        $project = $version->prd->project;

        $criteria = [];
        $excluded = [];
        $undecided = [];

        foreach ($feature->prdVariables as $variable) {
            foreach ($variable->prdValues as $value) {
                if ($onlyAcLineageKey !== null && $value->lineage_key !== $onlyAcLineageKey) {
                    continue;
                }

                if ($value->isAcceptanceCriterion()) {
                    $criteria[] = self::criterionLine($value).(filled($value->verification_method) ? "\n  Cara verifikasi: {$value->verification_method}" : '');
                } elseif (filled($value->exclusion_reason)) {
                    $excluded[] = "- {$variable->name} = {$value->value_label}: {$value->exclusion_reason}";
                } else {
                    $undecided[] = "- {$variable->name} = {$value->value_label}".(filled($variable->question) ? " ({$variable->question})" : '');
                }
            }
        }

        return self::join([
            '# Tugas: implementasi fitur "'.$feature->title.'"',
            self::projectLine($project, $version),
            filled($feature->description) ? "## Deskripsi\n".trim($feature->description) : null,
            "## Kriteria penerimaan (AC)\nSetiap AC wajib terpenuhi dan punya test otomatis.\n".($criteria === [] ? '- (belum ada AC yang diputuskan)' : implode("\n", $criteria)),
            $excluded === [] ? null : "## Kondisi yang sengaja tidak ditangani\n".implode("\n", $excluded),
            $undecided === [] ? null : "## Belum diputuskan (tanyakan dulu, jangan berasumsi)\n".implode("\n", $undecided),
            self::nfrSection($version),
            self::outOfScopeSection($version),
            "## Instruksi\n1. Baca kode terkait dulu dan ikuti konvensi yang sudah ada.\n2. Implementasikan sampai semua AC di atas terpenuhi; jangan menambah perilaku di luar AC.\n3. Tulis test untuk setiap AC (sebut kode/teks AC di nama atau komentar test).\n4. Laporkan file yang diubah, AC mana dicakup test mana, dan pertanyaan bila ada yang ambigu.",
        ]);
    }

    public static function forTicket(Ticket $ticket): string
    {
        $ticket->loadMissing(['project.client', 'ticketRecordings', 'attachments', 'ticketAc']);
        $project = $ticket->project;
        $version = self::referenceVersion($project);
        $recording = $ticket->ticketRecordings->first();
        $isRequest = $ticket->type === TicketType::Cr;

        $steps = collect($recording?->steps ?? [])->values()->map(fn (array $step, int $index): string => ($index + 1).'. '.$step['action']
            .(filled($step['url'] ?? null) ? " ({$step['url']})" : '')
            .(filled($step['note'] ?? null) ? " — {$step['note']}" : ''));

        $technical = $recording?->technical ?? [];
        $technicalLines = array_filter([
            filled($technical['user_agent'] ?? null) ? "Browser: {$technical['user_agent']}" : null,
            filled($technical['viewport'] ?? null) ? "Layar: {$technical['viewport']}" : null,
        ]);
        $errors = $technical['console_errors'] ?? [];

        $criteria = $ticket->ticketAc
            ->map(fn (TicketAc $link): ?PrdValue => $version ? self::valueByLineage($version, $link->ac_lineage_key) : null)
            ->filter()
            ->map(fn (PrdValue $value): string => self::criterionLine($value));

        return self::join([
            '# Tugas: '.($isRequest ? 'permintaan' : 'perbaiki bug').' tiket '.$ticket->code().' "'.$ticket->title.'"',
            self::projectLine($project, $version)."\nJenis: {$ticket->type->getLabel()}".($ticket->severity ? " · Tingkat: {$ticket->severity->getLabel()}" : '')." · Status: {$ticket->status->getLabel()}",
            "## Laporan klien\n".trim((string) $ticket->description),
            $steps->isEmpty() ? null : "## Langkah reproduksi (direkam klien)\n".$steps->join("\n"),
            $technicalLines === [] && $errors === [] ? null : "## Info teknis\n".implode("\n", $technicalLines).($errors === [] ? '' : "\nError console:\n```\n".implode("\n", $errors)."\n```"),
            $criteria->isEmpty() ? null : "## AC yang dilanggar\n".$criteria->join("\n"),
            $ticket->attachments->isEmpty() ? null : "## Lampiran\nAda {$ticket->attachments->count()} screenshot di tiket; akan saya tempel terpisah bila perlu.",
            $isRequest
                ? "## Instruksi\n1. Pahami kebutuhannya dan tanyakan bila ada yang ambigu.\n2. Implementasikan seperlunya tanpa mengubah perilaku lain.\n3. Tulis test untuk perilaku baru."
                : "## Instruksi\n1. Reproduksi masalahnya dulu dan tulis test yang gagal untuk bug ini.\n2. Cari akar masalah, lalu perbaiki seminimal mungkin.\n3. Pastikan test lolos dan AC terkait tetap terpenuhi.\n4. Laporkan penyebab, perbaikan, dan cara verifikasi (untuk bukti penyelesaian tiket).",
        ]);
    }

    public static function forTask(Task $task): string
    {
        $task->loadMissing(['project', 'ticket', 'checklistItems']);

        $context = null;

        if ($task->ticket !== null) {
            $context = self::forTicket($task->ticket);
        } elseif ($task->feature_lineage_key !== null || $task->ac_lineage_key !== null) {
            $version = self::referenceVersion($task->project);
            $feature = $version ? self::featureFor($version, $task->feature_lineage_key, $task->ac_lineage_key) : null;
            $context = $feature ? self::forFeature($feature, $task->ac_lineage_key) : null;
        }

        $checklist = $task->checklistItems->sortBy('position')->map(fn ($item): string => '- ['.($item->is_done ? 'x' : ' ').'] '.$item->label);

        $taskSection = self::join([
            $context === null ? '# Tugas: '.$task->title : '## Task: '.$task->title,
            $context === null ? self::projectLine($task->project, self::referenceVersion($task->project)) : null,
            filled($task->description) ? trim((string) $task->description) : null,
            $checklist->isEmpty() ? null : "Checklist:\n".$checklist->join("\n"),
        ]);

        return $context === null
            ? $taskSection."\n\n## Instruksi\n1. Baca kode terkait dulu dan ikuti konvensi yang sudah ada.\n2. Kerjakan task di atas dan tulis test yang sesuai.\n3. Laporkan file yang diubah dan hal yang perlu diputuskan."
            : $context."\n\n".$taskSection;
    }

    private static function referenceVersion(Project $project): ?PrdVersion
    {
        return $project->latestSealedPrdVersion() ?? $project->prd?->currentVersion;
    }

    private static function featureFor(PrdVersion $version, ?string $featureLineageKey, ?string $acLineageKey): ?PrdFeature
    {
        if ($featureLineageKey !== null) {
            return $version->prdFeatures()->where('lineage_key', $featureLineageKey)->first();
        }

        return self::valueByLineage($version, (string) $acLineageKey)?->prdVariable?->prdFeature;
    }

    private static function valueByLineage(PrdVersion $version, string $lineageKey): ?PrdValue
    {
        return PrdValue::query()
            ->where('lineage_key', $lineageKey)
            ->whereHas('prdVariable.prdFeature', fn ($query) => $query->where('prd_version_id', $version->getKey()))
            ->first();
    }

    private static function criterionLine(PrdValue $value): string
    {
        return '- '.(filled($value->ac_code) ? "[{$value->ac_code}] " : '').$value->acceptanceCriterionText();
    }

    private static function projectLine(Project $project, ?PrdVersion $version): string
    {
        return 'Proyek: '.$project->name.($project->code ? " ({$project->code})" : '').($project->client ? ' · Klien: '.$project->client->name : '')
            .($version ? "\nSumber: PRD {$version->label} ({$version->status->getLabel()})" : '');
    }

    private static function nfrSection(PrdVersion $version): ?string
    {
        $lines = $version->prdNfrs()->orderBy('position')->get()->map(fn (PrdNfr $nfr): string => '- '.(filled($nfr->category) ? "[{$nfr->category}] " : '').$nfr->statement
            .(filled($nfr->threshold) ? " (ambang: {$nfr->threshold})" : '')
            .(filled($nfr->measurement) ? " (diukur: {$nfr->measurement})" : ''));

        return $lines->isEmpty() ? null : "## Kebutuhan non-fungsional\n".$lines->join("\n");
    }

    private static function outOfScopeSection(PrdVersion $version): ?string
    {
        $lines = $version->prdScopeItems()->orderBy('position')->get()->map(fn (PrdScopeItem $item): string => '- '.$item->text.($item->type instanceof ScopeItemType ? " ({$item->type->getLabel()})" : ''));

        return $lines->isEmpty() ? null : "## Di luar lingkup (jangan dikerjakan)\n".$lines->join("\n");
    }

    /**
     * @param  array<int, string|null>  $sections
     */
    private static function join(array $sections): string
    {
        return implode("\n\n", array_filter($sections, fn (?string $section): bool => filled($section)));
    }
}
