<x-filament-panels::page>
    @php
        $version = $this->getVersion();
    @endphp

    @if (! $version)
        <x-filament::section>
            <div class="flex flex-col items-center gap-2 py-6 text-center">
                <x-filament::icon icon="heroicon-o-document-text" class="size-10 text-gray-300" />
                <p class="text-sm text-gray-500">PRD belum dikirim untuk didiskusikan. Anda akan diberi tahu saat versi pertama siap dibaca.</p>
            </div>
        </x-filament::section>
    @else
        @php
            $report = $version->completenessReport();
            $progress = $version->status === \App\Enums\PrdVersionStatus::Tersegel ? $this->record->featureProgress() : [];
        @endphp

        <div @class([
            'flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3 text-sm',
            'border-primary-200 bg-primary-50 text-primary-800 dark:border-primary-500/30 dark:bg-primary-500/10 dark:text-primary-200' => $version->acceptsClientComments(),
            'border-gray-200 bg-gray-50 text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300' => ! $version->acceptsClientComments(),
        ])>
            <div class="flex items-center gap-2">
                <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="size-5 shrink-0" />
                @if ($version->acceptsClientComments())
                    <span>Versi ini <strong>sedang didiskusikan</strong>. Klik ikon komentar di bagian mana pun, termasuk yang tidak ditanyakan.</span>
                @else
                    <span>Versi ini tidak lagi menerima komentar ({{ $version->status->getLabel() }}).</span>
                @endif
                @unless ($report['is_complete'])
                    <x-filament::badge color="warning">Masih dalam diskusi</x-filament::badge>
                @endunless
            </div>
            <div class="flex items-center gap-1">
                <span class="text-xs">Komentar umum</span>
                {{ ($this->commentAction)(['type' => 'prd_version', 'id' => $version->getKey()]) }}
            </div>
        </div>

        @if (in_array($version->status, [\App\Enums\PrdVersionStatus::KandidatFinal, \App\Enums\PrdVersionStatus::Tersegel], true))
            @php $picApproval = $version->picApproval(); @endphp
            <div @class([
                'flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3 text-sm',
                'border-success-200 bg-success-50 dark:border-success-500/30 dark:bg-success-500/10' => true,
            ])>
                <div class="flex items-start gap-2">
                    <x-filament::icon :icon="$version->status === \App\Enums\PrdVersionStatus::Tersegel ? 'heroicon-o-lock-closed' : 'heroicon-o-check-badge'" class="mt-0.5 size-5 shrink-0 text-success-600" />
                    <div>
                        @if ($version->status === \App\Enums\PrdVersionStatus::Tersegel)
                            <div class="font-semibold text-gray-950 dark:text-white">PRD tersegel {{ $version->sealed_at->translatedFormat('d M Y H:i') }}</div>
                            <div class="text-gray-600 dark:text-gray-300">Isi ini menjadi dasar pengerjaan. Perubahan berikutnya lewat permintaan / change request.</div>
                            <div class="mt-1 break-all font-mono text-xs text-gray-500">{{ $version->chain_hash }}</div>
                            <a href="{{ route('verify.show', ['hash' => $version->chain_hash]) }}" target="_blank" rel="noopener" class="mt-1 inline-block text-xs font-medium text-primary-600 hover:underline">Verifikasi keaslian ↗</a>
                        @elseif ($picApproval)
                            <div class="font-semibold text-gray-950 dark:text-white">Disetujui oleh {{ $picApproval->pic?->name }} · {{ $picApproval->approved_at->translatedFormat('d M Y H:i') }}</div>
                            <div class="text-gray-600 dark:text-gray-300">Menunggu persetujuan tim. Setelah itu PRD tersegel otomatis.</div>
                        @else
                            <div class="font-semibold text-gray-950 dark:text-white">Versi final siap disetujui</div>
                            <div class="text-gray-600 dark:text-gray-300">Periksa seluruh isi di bawah. Cukup satu PIC yang menyetujui.</div>
                        @endif
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    {{ $this->approveAction }}
                    {{ $this->revokeApprovalAction }}
                </div>
            </div>
        @endif

        @php $milestonePlan = $version->milestonePlan(); @endphp
        @if ($milestonePlan->isNotEmpty())
            <x-filament::section heading="Rencana milestone" description="Termin pembayaran ditagih setelah fitur-fitur di bawahnya diterima. Rencana ini ikut disetujui bersama PRD.">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($milestonePlan as $row)
                        <div class="rounded-lg border border-gray-200 p-3 dark:border-white/10">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-semibold">{{ $row['term']->label }}</span>
                                <x-filament::badge color="gray">{{ (int) $row['term']->percent }}%</x-filament::badge>
                            </div>
                            <ul class="mt-2 list-disc ps-5 text-sm text-gray-600 dark:text-gray-400">
                                @forelse ($row['features'] as $planned)
                                    <li>{{ $planned->title }}</li>
                                @empty
                                    <li class="italic">Belum ada fitur</li>
                                @endforelse
                            </ul>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @endif

        @foreach ($version->prdFeatures as $feature)
            <x-filament::section :heading="$loop->iteration.'. '.$feature->title" :description="$feature->description">
                <x-slot name="afterHeader">
                    @if ($featureProgress = $progress[$feature->lineage_key] ?? null)
                        <x-filament::badge :color="$featureProgress['done'] === $featureProgress['total'] ? 'success' : 'info'">
                            Progres {{ $featureProgress['done'] }}/{{ $featureProgress['total'] }} AC
                        </x-filament::badge>
                    @endif
                    @if ($feature->paymentTerm)
                        <x-filament::badge color="gray" icon="heroicon-o-banknotes">{{ $feature->paymentTerm->label }}</x-filament::badge>
                    @endif
                    {{ ($this->commentAction)(['type' => 'prd_feature', 'id' => $feature->getKey()]) }}
                </x-slot>

                <div class="flex flex-col gap-4">
                    @foreach ($feature->prdVariables as $variable)
                        <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-white/10">
                            <div class="flex items-center justify-between gap-3 bg-gray-50 px-4 py-2 dark:bg-white/5">
                                <div class="min-w-0">
                                    <div class="text-xs uppercase tracking-wide text-gray-500">Variabel</div>
                                    <div class="text-sm font-semibold text-gray-950 dark:text-white">{{ $variable->name }}</div>
                                </div>
                                {{ ($this->commentAction)(['type' => 'prd_variable', 'id' => $variable->getKey()]) }}
                            </div>

                            <ul class="divide-y divide-gray-100 dark:divide-white/5">
                                @foreach ($variable->prdValues as $value)
                                    @php $question = $value->clientQuestion; @endphp
                                    <li class="flex items-start gap-3 px-4 py-3">
                                        <div class="min-w-0 flex-1 text-sm">
                                            <div class="flex flex-wrap items-center gap-2">
                                                @if ($value->ac_code)
                                                    <x-filament::badge color="success" size="sm">{{ $value->ac_code }}</x-filament::badge>
                                                @elseif ($value->exclusion_reason)
                                                    <x-filament::badge color="gray" size="sm">Tidak dikerjakan</x-filament::badge>
                                                @else
                                                    <x-filament::badge color="warning" size="sm">Belum diputuskan</x-filament::badge>
                                                @endif
                                                <span class="font-medium text-gray-950 dark:text-white">{{ $value->value_label }}</span>
                                            </div>

                                            @if ($text = $value->acceptanceCriterionText())
                                                <p class="mt-1.5 text-gray-600 dark:text-gray-300">{{ $text }}</p>
                                                <p class="mt-1 text-xs text-gray-500">Cara membuktikan: {{ $value->verification_method ?: 'Uji manual' }}</p>
                                            @elseif ($value->exclusion_reason)
                                                <p class="mt-1.5 text-gray-500">{{ $value->exclusion_reason }}</p>
                                            @endif

                                            @if ($question)
                                                <div class="mt-2 rounded-lg border border-warning-200 bg-warning-50 px-3 py-2 text-xs dark:border-warning-500/30 dark:bg-warning-500/10">
                                                    <div class="flex items-center gap-2 font-medium text-warning-700 dark:text-warning-300">
                                                        <x-filament::icon icon="heroicon-m-question-mark-circle" class="size-4" />
                                                        Pertanyaan untuk Anda · {{ $question->status->getLabel() }}
                                                    </div>
                                                    @if ($question->answered_at)
                                                        <div class="mt-1 text-gray-700 dark:text-gray-200">
                                                            Jawaban: <strong>{{ $question->answer_option ?? $question->answer_text }}</strong>
                                                            @if ($question->answer_option && $question->answer_text) — {{ $question->answer_text }} @endif
                                                        </div>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>

                                        <div class="flex shrink-0 items-center gap-1">
                                            @if ($question && $question->status !== \App\Enums\ClientQuestionStatus::Dirumuskan && $version->acceptsClientComments())
                                                {{ ($this->answerAction)(['value' => $value->getKey()]) }}
                                            @endif
                                            {{ ($this->commentAction)(['type' => 'prd_value', 'id' => $value->getKey()]) }}
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @endforeach

        <x-filament::section heading="Di luar cakupan (out of scope)" description="Hal-hal ini tidak termasuk pekerjaan versi ini.">
            <ul class="-my-3 divide-y divide-gray-100 dark:divide-white/5">
                @forelse ($version->prdScopeItems as $item)
                    <li class="flex items-center gap-3 py-3">
                        <x-filament::badge color="gray" size="sm" class="shrink-0">{{ $item->type->getLabel() }}</x-filament::badge>
                        <span class="min-w-0 flex-1 text-sm text-gray-950 dark:text-white">{{ $item->text }}</span>
                        {{ ($this->commentAction)(['type' => 'prd_scope_item', 'id' => $item->getKey()]) }}
                    </li>
                @empty
                    <li class="py-3 text-sm text-gray-500">—</li>
                @endforelse
            </ul>
        </x-filament::section>

        @if ($version->prdNfrs->isNotEmpty())
            <x-filament::section heading="Kebutuhan non-fungsional">
                <ul class="-my-3 divide-y divide-gray-100 dark:divide-white/5">
                    @foreach ($version->prdNfrs as $nfr)
                        <li class="flex items-start gap-3 py-3 text-sm">
                            <x-filament::badge color="info" size="sm" class="shrink-0">{{ $nfr->category }}</x-filament::badge>
                            <div class="min-w-0 flex-1">
                                <div class="text-gray-950 dark:text-white">{{ $nfr->statement }}</div>
                                @if ($nfr->threshold || $nfr->measurement)
                                    <div class="mt-1 text-xs text-gray-500">
                                        @if ($nfr->threshold) Ambang: {{ $nfr->threshold }} @endif
                                        @if ($nfr->measurement) · Diukur dengan {{ $nfr->measurement }} @endif
                                    </div>
                                @endif
                            </div>
                            {{ ($this->commentAction)(['type' => 'prd_nfr', 'id' => $nfr->getKey()]) }}
                        </li>
                    @endforeach
                </ul>
            </x-filament::section>
        @endif
    @endif
</x-filament-panels::page>
