@php
    /** @var \App\Models\AcceptanceSubmission $submission */
    $criteria = $submission->acceptanceCriteria()->groupBy(fn ($value) => $value->prdVariable->prdFeature->title);
    $evidences = $submission->evidences()->with('file')->get()->groupBy('ac_lineage_key');
    $rejections = $submission->acceptanceRejections->keyBy('ac_lineage_key');
@endphp

<div class="flex flex-col gap-4 text-sm">
    <div class="grid gap-3 rounded-xl border border-gray-200 p-4 dark:border-white/10 sm:grid-cols-2">
        <div>
            <div class="text-xs uppercase tracking-wide text-gray-500">Link untuk dicoba</div>
            <a href="{{ $submission->staging_url }}" target="_blank" rel="noopener" class="break-all font-medium text-primary-600 hover:underline">{{ $submission->staging_url }}</a>
        </div>
        <div>
            <div class="text-xs uppercase tracking-wide text-gray-500">Status</div>
            <x-filament::badge :color="$submission->status->getColor()" class="inline-flex">{{ $submission->status->getLabel() }}</x-filament::badge>
            @if ($submission->isAwaitingResponse() && $submission->deadline_at)
                <div class="mt-1 text-xs text-gray-500">Batas tanggapan {{ $submission->deadline_at->translatedFormat('d M Y H:i') }} ({{ $submission->period_days }} hari kerja)</div>
            @elseif ($submission->responded_at)
                <div class="mt-1 text-xs text-gray-500">
                    {{ $submission->responded_at->translatedFormat('d M Y H:i') }}
                    @if ($submission->respondedByPic) · {{ $submission->respondedByPic->name }} @endif
                </div>
            @endif
        </div>
        @if ($submission->fix_notes)
            <div class="rounded-lg bg-warning-50 px-3 py-2 sm:col-span-2 dark:bg-warning-500/10">
                <div class="text-xs uppercase tracking-wide text-warning-700 dark:text-warning-300">Perbaikan sejak putaran sebelumnya</div>
                <p class="whitespace-pre-line text-gray-700 dark:text-gray-200">{{ $submission->fix_notes }}</p>
            </div>
        @endif
        @if ($submission->access_notes)
            <div class="sm:col-span-2">
                <div class="text-xs uppercase tracking-wide text-gray-500">Catatan akses & cara uji</div>
                <p class="whitespace-pre-line text-gray-700 dark:text-gray-200">{{ $submission->access_notes }}</p>
            </div>
        @endif
    </div>

    @foreach ($criteria as $feature => $values)
        <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-white/10">
            <div class="bg-gray-50 px-4 py-2 font-semibold text-gray-950 dark:bg-white/5 dark:text-white">{{ $feature }}</div>
            <ul class="divide-y divide-gray-100 dark:divide-white/5">
                @foreach ($values as $value)
                    @php $rejection = $rejections->get($value->lineage_key); @endphp
                    <li class="px-4 py-3">
                        <div class="flex items-start gap-2">
                            <x-filament::badge :color="$rejection ? 'danger' : 'success'" size="sm" class="shrink-0">{{ $value->ac_code }}</x-filament::badge>
                            <p class="text-gray-700 dark:text-gray-200">{{ $value->acceptanceCriterionText() }}</p>
                        </div>
                        <div class="mt-1 ps-1 text-xs text-gray-500">Cara membuktikan: {{ $value->verification_method ?: 'Uji manual' }}</div>

                        @if ($items = $evidences->get($value->lineage_key))
                            <div class="mt-2 flex flex-wrap gap-2">
                                @foreach ($items as $evidence)
                                    @if ($evidence->file?->isImage())
                                        <a href="{{ $evidence->file->temporaryUrl() }}" target="_blank" rel="noopener">
                                            <img src="{{ $evidence->file->temporaryUrl() }}" alt="Bukti {{ $value->ac_code }}" class="h-20 w-28 rounded-lg border border-gray-200 object-cover dark:border-white/10" />
                                        </a>
                                    @elseif ($evidence->file)
                                        <a href="{{ $evidence->file->temporaryUrl() }}" target="_blank" rel="noopener" class="rounded-lg border border-gray-200 px-2 py-1 text-xs text-primary-600 dark:border-white/10">{{ $evidence->file->original_name }}</a>
                                    @endif
                                @endforeach
                            </div>
                            @if ($note = $items->pluck('note')->filter()->first())
                                <p class="mt-1 text-xs text-gray-500">{{ $note }}</p>
                            @endif
                        @endif

                        @if ($rejection)
                            <div class="mt-2 rounded-lg border border-danger-200 bg-danger-50 px-3 py-2 text-xs text-danger-700 dark:border-danger-500/30 dark:bg-danger-500/10 dark:text-danger-300">
                                <strong>Tidak sesuai:</strong> {{ $rejection->reason }}
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach

    @php
        $allExtras = $submission->acceptanceExtras()->with('forumThread')->get();
        $changeRequests = $allExtras->where('kind', \App\Enums\ForumProcessedAction::ChangeRequest);
        $extras = $allExtras->where('kind', \App\Enums\ForumProcessedAction::Bonus);
    @endphp
    @if ($changeRequests->isNotEmpty())
        <div class="overflow-hidden rounded-xl border border-warning-300 dark:border-warning-500/30">
            <div class="flex items-center gap-2 bg-warning-50 px-4 py-2 font-semibold text-gray-950 dark:bg-warning-500/10 dark:text-white">
                <x-filament::icon icon="heroicon-o-arrow-path-rounded-square" class="size-4 text-warning-600" />
                Change request
                <span class="text-xs font-normal text-gray-500">Ditagih terpisah setelah diterima</span>
            </div>
            <ul class="divide-y divide-gray-100 dark:divide-white/5">
                @foreach ($changeRequests as $extra)
                    <li class="flex items-start justify-between gap-3 px-4 py-3">
                        <div>
                            <div class="font-medium text-gray-950 dark:text-white">{{ $extra->forumThread->title }}</div>
                            @if ($extra->forumThread->processed_reason)
                                <p class="text-xs text-gray-500">{{ $extra->forumThread->processed_reason }}</p>
                            @endif
                            @if ($extra->forumThread->done_criteria)
                                <ul class="mt-1 list-disc ps-5 text-sm text-gray-700 dark:text-gray-200">
                                    @foreach ($extra->forumThread->done_criteria as $criterion)
                                        <li>{{ $criterion }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                        <div class="shrink-0 font-semibold">Rp {{ number_format((int) $extra->forumThread->cr_amount, 0, ',', '.') }}</div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
    @if ($extras->isNotEmpty())
        <div class="overflow-hidden rounded-xl border border-dashed border-success-300 dark:border-success-500/30">
            <div class="flex items-center gap-2 bg-success-50 px-4 py-2 font-semibold text-gray-950 dark:bg-success-500/10 dark:text-white">
                <x-filament::icon icon="heroicon-o-gift" class="size-4 text-success-600" />
                Tambahan di luar PRD
                <span class="text-xs font-normal text-gray-500">Bonus, tidak mengubah kontrak dan tidak menahan penerimaan</span>
            </div>
            <ul class="divide-y divide-gray-100 dark:divide-white/5">
                @foreach ($extras as $extra)
                    <li class="px-4 py-3">
                        <div class="font-medium text-gray-950 dark:text-white">{{ $extra->forumThread->title }}</div>
                        @if ($extra->forumThread->processed_reason)
                            <p class="text-xs text-gray-500">{{ $extra->forumThread->processed_reason }}</p>
                        @endif
                        @if ($extra->forumThread->done_criteria)
                            <ul class="mt-1 space-y-1">
                                @foreach ($extra->forumThread->done_criteria as $criterion)
                                    <li class="flex items-start gap-1.5 text-gray-700 dark:text-gray-200">
                                        <x-filament::icon icon="heroicon-m-check" class="mt-0.5 size-4 shrink-0 text-success-600" />
                                        {{ $criterion }}
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($extra->client_note)
                            <div class="mt-2 rounded-lg bg-gray-50 px-3 py-2 text-xs dark:bg-white/5">
                                <strong>Catatan klien:</strong> {{ $extra->client_note }}
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
