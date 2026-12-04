<?php

namespace App\Services;

use App\Enums\ContractVersionStatus;
use App\Models\ContractVersion;
use Carbon\CarbonInterface;
use App\Enums\ApprovalParty;
use App\Models\Bast;
use App\Enums\PrdVersionStatus;
use App\Models\PrdVersion;

/**
 * Canonical payloads and hash chains for sealed documents (M07).
 *
 * Canonical JSON follows the parts of RFC 8785 that matter for our payloads: object keys sorted
 * recursively, lists kept in order, no insignificant whitespace, UTF-8 and slashes unescaped.
 */
class Sealing
{
    public const Valid = 'valid';

    public const ContentMismatch = 'content_mismatch';

    public const ChainBroken = 'chain_broken';

    public const NotSealed = 'not_sealed';

    public static function canonicalJson(mixed $value): string
    {
        return json_encode(self::sortKeys($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    public static function hash(string $canonicalJson): string
    {
        return hash('sha256', $canonicalJson);
    }

    public static function chainHash(?string $previousChainHash, string $contentHash): string
    {
        return hash('sha256', ($previousChainHash ?? str_repeat('0', 64)).$contentHash);
    }

    /**
     * The content a PRD version's approvals are bound to. Row ids are left out on purpose:
     * they change per version, lineage keys do not.
     *
     * @return array<string, mixed>
     */
    public static function prdPayload(PrdVersion $version): array
    {
        $version->loadMissing([
            'prd.project',
            'prdFeatures' => fn ($query) => $query->orderBy('position'),
            'prdFeatures.paymentTerm',
            'prdFeatures.prdVariables' => fn ($query) => $query->orderBy('position'),
            'prdFeatures.prdVariables.prdValues' => fn ($query) => $query->orderBy('position'),
            'prdScopeItems' => fn ($query) => $query->orderBy('position'),
            'prdNfrs' => fn ($query) => $query->orderBy('position'),
        ]);

        return [
            'document' => 'prd',
            'project' => ['code' => $version->prd->project->code, 'name' => $version->prd->project->name],
            'features' => $version->prdFeatures->map(fn ($feature): array => [
                'lineage_key' => $feature->lineage_key,
                'title' => $feature->title,
                'description' => $feature->description,
                'payment_term' => $feature->paymentTerm ? ['label' => $feature->paymentTerm->label, 'percent' => (int) $feature->paymentTerm->percent] : null,
                'variables' => $feature->prdVariables->map(fn ($variable): array => [
                    'lineage_key' => $variable->lineage_key,
                    'name' => $variable->name,
                    'question' => $variable->question,
                    'values' => $variable->prdValues->map(fn ($value): array => [
                        'lineage_key' => $value->lineage_key,
                        'value_label' => $value->value_label,
                        'decision' => $value->decision,
                        'verification_method' => $value->verification_method,
                        'exclusion_reason' => $value->exclusion_reason,
                        'ac_code' => $value->ac_code,
                    ])->all(),
                ])->all(),
            ])->all(),
            'scope_items' => $version->prdScopeItems->map(fn ($item): array => [
                'lineage_key' => $item->lineage_key,
                'type' => $item->type->value,
                'text' => $item->text,
            ])->all(),
            'nfrs' => $version->prdNfrs->map(fn ($nfr): array => [
                'category' => $nfr->category,
                'statement' => $nfr->statement,
                'threshold' => $nfr->threshold,
                'measurement' => $nfr->measurement,
            ])->all(),
        ];
    }

    /**
     * Check a sealed version against its stored payload and the previous sealed version.
     */
    public static function verify(PrdVersion $version): string
    {
        if ($version->status !== PrdVersionStatus::Tersegel || $version->payload_json === null) {
            return self::NotSealed;
        }

        if (self::hash($version->payload_json) !== $version->content_sha256) {
            return self::ContentMismatch;
        }

        $previous = $version->previousSealedVersion();

        if ($version->prev_chain_hash !== $previous?->chain_hash) {
            return self::ChainBroken;
        }

        if (self::chainHash($version->prev_chain_hash, $version->content_sha256) !== $version->chain_hash) {
            return self::ChainBroken;
        }

        return self::Valid;
    }

    /**
     * Check an issued BAST against the payload it was hashed from.
     */
    public static function verifyBast(Bast $bast): string
    {
        if ($bast->exclusions_snapshot === null) {
            return self::NotSealed;
        }

        return self::hash(self::canonicalJson($bast->exclusions_snapshot)) === $bast->content_sha256
            ? self::Valid
            : self::ContentMismatch;
    }

    /**
     * Check a sealed contract version against its payload and the version it amends.
     */
    public static function verifyContract(ContractVersion $version): string
    {
        if ($version->payload_json === null || $version->chain_hash === null) {
            return self::NotSealed;
        }

        if (self::hash(self::canonicalJson($version->payload_json)) !== $version->content_sha256) {
            return self::ContentMismatch;
        }

        $previous = $version->previousSealedVersion();

        if ($version->prev_chain_hash !== $previous?->chain_hash || self::chainHash($version->prev_chain_hash, $version->content_sha256) !== $version->chain_hash) {
            return self::ChainBroken;
        }

        return self::Valid;
    }

    /**
     * Find a sealed document by any of its public hashes, for the public verification page (M20).
     * Returns only what is printed on the document itself; nothing about other clients or money.
     *
     * @return array{status: string, document: string, number: string, project: string, client: string, date: CarbonInterface|null, details: array<string, string>, hashes: array<string, string>}|null
     */
    public static function lookup(string $hash): ?array
    {
        if (preg_match('/^[a-f0-9]{64}$/', $hash) !== 1) {
            return null;
        }

        $version = PrdVersion::query()
            ->where('status', PrdVersionStatus::Tersegel)
            ->where(fn ($query) => $query->where('content_sha256', $hash)->orWhere('chain_hash', $hash))
            ->with('prd.project.client')
            ->first();

        if ($version !== null) {
            $project = $version->prd->project;
            $pic = $version->approvals()->where('party', ApprovalParty::Pic)->whereNull('revoked_at')->with('pic')->first();

            return [
                'status' => self::verify($version),
                'document' => 'Dokumen Kebutuhan (PRD)',
                'number' => 'Versi '.$version->label,
                'project' => $project->name,
                'client' => $project->client->name,
                'date' => $version->sealed_at,
                'details' => array_filter([
                    'Disetujui klien' => $pic ? $pic->pic?->name.' · '.$pic->approved_at?->translatedFormat('d M Y H:i') : null,
                ]),
                'hashes' => [
                    'Hash isi' => (string) $version->content_sha256,
                    'Hash rantai' => (string) $version->chain_hash,
                ],
            ];
        }

        $contract = ContractVersion::query()
            ->where('status', '!=', ContractVersionStatus::Draf)
            ->whereNotNull('chain_hash')
            ->where(fn ($query) => $query->where('content_sha256', $hash)->orWhere('chain_hash', $hash))
            ->with('contract.project.client')
            ->first();

        if ($contract !== null) {
            $project = $contract->contract->project;
            $pic = $contract->approvals()->where('party', ApprovalParty::Pic)->whereNull('revoked_at')->with('pic')->first();

            return [
                'status' => self::verifyContract($contract),
                'document' => $contract->isAmendment() ? 'Amandemen Perjanjian Kerja Sama' : 'Perjanjian Kerja Sama',
                'number' => (string) $contract->number,
                'project' => $project->name,
                'client' => $project->client->name,
                'date' => $contract->sealed_at,
                'details' => array_filter([
                    'Status' => $contract->status === ContractVersionStatus::Superseded ? 'Sudah digantikan amandemen yang lebih baru' : null,
                    'Disetujui klien' => $pic ? $pic->pic?->name.' · '.$pic->approved_at?->translatedFormat('d M Y H:i') : null,
                ]),
                'hashes' => [
                    'Hash isi' => (string) $contract->content_sha256,
                    'Hash rantai' => (string) $contract->chain_hash,
                    'PRD (Lampiran A)' => (string) $contract->prd_chain_hash,
                ],
            ];
        }

        $bast = Bast::query()->where('content_sha256', $hash)->with('acceptanceSubmission.milestone.project.client')->first();

        if ($bast !== null) {
            $milestone = $bast->acceptanceSubmission->milestone;

            return [
                'status' => self::verifyBast($bast),
                'document' => 'Berita Acara Serah Terima (BAST)',
                'number' => (string) $bast->number,
                'project' => $milestone->project->name,
                'client' => $milestone->project->client->name,
                'date' => $bast->issued_at,
                'details' => [
                    'Milestone' => $milestone->name,
                    'Dasar' => $bast->basis->getLabel(),
                ],
                'hashes' => [
                    'Hash isi' => (string) $bast->content_sha256,
                    'PRD yang dirujuk' => (string) $bast->prd_chain_hash,
                ],
            ];
        }

        return null;
    }

    private static function sortKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(self::sortKeys(...), $value);
    }
}
