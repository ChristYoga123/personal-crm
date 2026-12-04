<x-filament-panels::page>
    @php
        $version = $this->getVersion();
        $team = $this->isTeam();
    @endphp

    @if (! $version)
        <x-filament::section>
            <div class="flex flex-col items-center gap-2 py-6 text-center">
                <x-filament::icon icon="heroicon-o-document-check" class="size-10 text-gray-300" />
                @if ($team)
                    <p class="text-sm text-gray-500">
                        @if ($this->record->latestSealedPrdVersion())
                            Belum ada kontrak. Klik <strong>Buat draf kontrak</strong>: isi pasal diambil dari pustaka, lalu Anda lengkapi data para pihak.
                        @else
                            Kontrak dibuat setelah PRD disegel, karena PRD tersegel menjadi Lampiran A kontrak.
                        @endif
                    </p>
                @else
                    <p class="text-sm text-gray-500">Kontrak belum dikirim. Anda akan melihatnya di sini saat siap disetujui.</p>
                @endif
            </div>
        </x-filament::section>
    @else
        @php
            $status = $version->status;
            $pic = $version->picApproval();
            $blockers = $team && $version->isEditable() ? $version->sendBlockers() : [];
            $articles = $version->articles();
            $data = $version->isEditable() ? ($version->draft_data ?? []) : null;
            $payload = $version->payload_json;
        @endphp

        <div @class([
            'flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3 text-sm',
            'border-success-200 bg-success-50 dark:border-success-500/30 dark:bg-success-500/10' => $status === \App\Enums\ContractVersionStatus::Tersegel,
            'border-warning-200 bg-warning-50 dark:border-warning-500/30 dark:bg-warning-500/10' => $status === \App\Enums\ContractVersionStatus::Review,
            'border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-white/5' => $status === \App\Enums\ContractVersionStatus::Draf,
        ])>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold text-gray-950 dark:text-white">{{ $version->isAmendment() ? 'Amandemen ke-'.($version->version - 1) : 'Perjanjian Kerja Sama' }}</span>
                    <x-filament::badge :color="$status->getColor()">{{ $status->getLabel() }}</x-filament::badge>
                    @if ($version->number)
                        <span class="text-gray-500">{{ $version->number }}</span>
                    @endif
                </div>
                <div class="mt-1 text-gray-600 dark:text-gray-300">
                    @if ($status === \App\Enums\ContractVersionStatus::Tersegel)
                        Disegel {{ $version->sealed_at->translatedFormat('d M Y H:i') }}.
                        <a href="{{ route('verify.show', ['hash' => $version->chain_hash]) }}" target="_blank" rel="noopener" class="font-medium text-primary-600 hover:underline">Verifikasi keaslian ↗</a>
                    @elseif ($status === \App\Enums\ContractVersionStatus::Review)
                        {{ $pic ? 'Disetujui '.$pic->pic?->name.' · '.$pic->approved_at->translatedFormat('d M Y H:i').'. Menunggu admin menyegel.' : ($team ? 'Menunggu persetujuan PIC klien.' : 'Silakan baca, lalu setujui atau minta perubahan.') }}
                    @else
                        Draf: belum terlihat oleh klien.
                    @endif
                </div>
                @if ($version->content_sha256)
                    <div class="mt-1 break-all font-mono text-xs text-gray-500">{{ $version->chain_hash ?? $version->content_sha256 }}</div>
                @endif
            </div>
        </div>

        @if ($status === \App\Enums\ContractVersionStatus::Tersegel)
            @php
                $effectivePrd = $version->effectivePrdVersion();
            @endphp
            @if ($effectivePrd)
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm dark:border-white/10 dark:bg-white/5">
                    <div>
                        <span class="text-gray-500">Lampiran A berlaku:</span>
                        <span class="font-semibold text-gray-950 dark:text-white">PRD {{ $effectivePrd->label }}</span>
                        <span class="text-gray-500">· disegel {{ $effectivePrd->sealed_at?->translatedFormat('d M Y') }}</span>
                        @if ($version->hasNewerPrd())
                            <div class="mt-1 text-gray-600 dark:text-gray-300">PRD sudah direvisi sejak kontrak disegel ({{ $version->prdVersion?->label }}). Revisi tersegel otomatis menjadi Lampiran A, tanpa amandemen.</div>
                        @endif
                    </div>
                    <a href="{{ static::getResource()::getUrl('prd', ['record' => $this->record]) }}" class="font-medium text-primary-600 hover:underline">Lihat PRD →</a>
                </div>
            @endif
        @endif

        @if ($team && $version->revision_note)
            <div class="rounded-xl border border-warning-200 bg-warning-50 px-4 py-3 text-sm dark:border-warning-500/30 dark:bg-warning-500/10">
                <div class="text-xs uppercase tracking-wide text-gray-500">Permintaan perubahan</div>
                <p class="mt-1 whitespace-pre-line text-gray-800 dark:text-gray-100">{{ $version->revision_note }}</p>
            </div>
        @endif

        @if ($blockers !== [])
            <div class="rounded-xl border border-danger-200 bg-danger-50 px-4 py-3 text-sm dark:border-danger-500/30 dark:bg-danger-500/10">
                <div class="font-semibold text-danger-700 dark:text-danger-400">Sebelum dikirim ke klien</div>
                <ul class="mt-1 list-disc ps-5 text-gray-700 dark:text-gray-200">
                    @foreach ($blockers as $blocker)
                        <li>{{ $blocker }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <x-filament::section heading="Para pihak">
            @php
                $provider = $payload['parties']['provider'] ?? \App\Models\ContractVersion::provider();
                $client = $payload['parties']['client'] ?? ['name' => $data['client_name'] ?? null, 'representative' => $data['client_representative'] ?? null, 'title' => $data['client_title'] ?? null, 'address' => $data['client_address'] ?? null];
            @endphp
            <div class="grid gap-4 text-sm sm:grid-cols-2">
                <div>
                    <div class="text-xs uppercase tracking-wide text-gray-500">Penyedia</div>
                    <div class="font-semibold text-gray-950 dark:text-white">{{ $provider['name'] ?: '—' }}</div>
                    <div class="text-gray-600 dark:text-gray-300">{{ $provider['representative'] ?: 'Penanda tangan belum diisi di Pengaturan' }}{{ ! empty($provider['title']) ? ' · '.$provider['title'] : '' }}</div>
                    <div class="text-gray-500">{{ $provider['address'] }}</div>
                </div>
                <div>
                    <div class="text-xs uppercase tracking-wide text-gray-500">Klien</div>
                    <div class="font-semibold text-gray-950 dark:text-white">{{ $client['name'] ?: '—' }}</div>
                    <div class="text-gray-600 dark:text-gray-300">{{ $client['representative'] ?: 'Penanda tangan belum diisi' }}{{ ! empty($client['title']) ? ' · '.$client['title'] : '' }}</div>
                    <div class="text-gray-500">{{ $client['address'] }}</div>
                </div>
            </div>
        </x-filament::section>

        @foreach ($articles as $article)
            @php
                $clause = $article['clause'];
                $libraryClause = $clause->clauseVersion->clause;
                $used = $article['number'] > 0;
            @endphp
            @continue(! $used && ! $team)
            <div @class(['opacity-60' => ! $used])>
            <x-filament::section
                :heading="$used ? 'Pasal '.$article['number'].' · '.$article['title'] : $article['title']"
                :description="$used ? null : 'Tidak dipakai'.($libraryClause->is_required ? ': '.$clause->waived_reason : '')"
            >
                <x-slot name="afterHeader">
                    @if ($team)
                        <x-filament::badge color="gray" size="sm">{{ $article['code'] }} v{{ $clause->clauseVersion->version }}</x-filament::badge>
                        @if ($libraryClause->is_required)
                            <x-filament::badge color="info" size="sm">Wajib</x-filament::badge>
                        @endif
                        @if ($used && $libraryClause->needsLawyerReview())
                            <x-filament::badge color="danger" size="sm">Belum direview lawyer</x-filament::badge>
                        @endif
                        @if ($version->isEditable())
                            {{ ($this->toggleClauseAction)(['id' => $clause->getKey(), 'used' => $used, 'required' => $libraryClause->is_required]) }}
                        @endif
                    @endif
                </x-slot>
                @if ($used)
                    <div class="whitespace-pre-line text-sm leading-relaxed text-gray-700 dark:text-gray-200">{!! preg_replace('/\[kosong: ([a-z_.]+)\]/', '<mark class="rounded bg-danger-100 px-1 text-danger-700">[kosong: $1]</mark>', e($article['text'])) !!}</div>
                @endif
            </x-filament::section>
            </div>
        @endforeach
    @endif
</x-filament-panels::page>
