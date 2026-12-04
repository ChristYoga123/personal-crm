@php
    /** @var \App\Models\Ticket $ticket */
    $me = \Filament\Facades\Filament::auth()->id();
    $initials = fn (?string $name): string => str($name ?? '?')->explode(' ')->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->join('');
    $statusLabel = $ticket->close_reason?->getLabel() ?? $ticket->status->getLabel();
    $actionLabels = [
        'dibuat' => 'membuat tiket',
        'ditinjau' => 'meninjau tiket',
        'minta_info' => 'meminta info',
        'diselesaikan' => 'menandai selesai',
        'dikonfirmasi' => 'mengonfirmasi sudah beres',
        'dibuka_kembali' => 'membuka kembali',
        'tutup_otomatis' => 'Tiket ditutup otomatis',
    ];
@endphp

<div class="flex flex-col gap-4">
    <div class="rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 text-sm dark:border-white/10 dark:bg-white/5">
        <div class="flex flex-wrap items-center gap-2">
            <x-filament::badge :color="$ticket->close_reason?->getColor() ?? $ticket->status->getColor()">{{ $statusLabel }}</x-filament::badge>
            @if ($ticket->type !== \App\Enums\TicketType::BelumTriase)
                <x-filament::badge :color="$ticket->type->getColor()">{{ $ticket->type->getLabel() }}</x-filament::badge>
            @endif
            @if ($ticket->severity)
                <x-filament::badge color="gray">{{ $ticket->severity->getLabel() }}</x-filament::badge>
            @endif
        </div>
        @if ($ticket->auto_close_at)
            <p class="mt-2 text-xs text-gray-500">Tutup otomatis {{ $ticket->auto_close_at->translatedFormat('d M Y H:i') }} bila tidak ada tanggapan.</p>
        @endif
        @if ($ticket->resolution_evidence)
            <div class="mt-2 text-xs uppercase tracking-wide text-gray-500">{{ $ticket->type === \App\Enums\TicketType::BukanMasalah ? 'Jawaban tim' : 'Perbaikan' }}</div>
            <p class="whitespace-pre-line text-gray-700 dark:text-gray-200">{{ $ticket->resolution_evidence }}</p>
            @if ($ticket->resolution_environment)
                <p class="mt-1 text-xs text-gray-500">Terpasang di: {{ $ticket->resolution_environment }}</p>
            @endif
        @endif
        @if ($ticket->duplicateOf)
            <p class="mt-2 text-gray-700 dark:text-gray-200">Duplikat dari tiket {{ $ticket->duplicateOf->code() }} · {{ $ticket->duplicateOf->title }}</p>
        @endif
        @if ($ticket->forumThread)
            <p class="mt-2 text-gray-700 dark:text-gray-200">Dipindah ke Permintaan: “{{ $ticket->forumThread->title }}”. Keputusan selanjutnya ada di tab Permintaan.</p>
        @endif
    </div>

    <div>
        <div class="text-xs uppercase tracking-wide text-gray-500">Laporan</div>
        <p class="mt-1 whitespace-pre-line text-sm text-gray-700 dark:text-gray-200">{{ $ticket->description }}</p>
        @php
            $recording = $ticket->ticketRecordings->first();
            $stepFileIds = collect($recording?->steps ?? [])->pluck('screenshot_file_id')->filter()->all();
            $otherAttachments = $ticket->attachments->reject(fn ($file) => in_array($file->getKey(), $stepFileIds, true));
        @endphp
        @if ($recording)
            <div class="mt-3 text-xs uppercase tracking-wide text-gray-500">Rekaman langkah (ekstensi)</div>
            <ol class="mt-1 space-y-3">
                @foreach ($recording->steps as $index => $step)
                    @php
                        $shot = isset($step['screenshot_file_id']) ? $ticket->attachments->firstWhere('id', $step['screenshot_file_id']) : null;
                    @endphp
                    <li class="rounded-lg border border-gray-200 p-2 text-sm dark:border-white/10">
                        <div class="font-medium text-gray-900 dark:text-white">{{ $index + 1 }}. {{ $step['action'] }}</div>
                        @if (filled($step['note'] ?? null))
                            <div class="text-gray-700 dark:text-gray-200">{{ $step['note'] }}</div>
                        @endif
                        @if (filled($step['url'] ?? null))
                            <div class="break-all text-xs text-gray-500">{{ $step['url'] }}</div>
                        @endif
                        @if ($shot)
                            <a href="{{ $shot->temporaryUrl() }}" target="_blank" rel="noopener">
                                <img src="{{ $shot->temporaryUrl() }}" alt="Screenshot langkah {{ $index + 1 }}" class="mt-2 max-h-48 rounded border border-gray-200 dark:border-white/10" />
                            </a>
                        @endif
                    </li>
                @endforeach
            </ol>
            @if (filled($recording->technical))
                <details class="mt-2 text-xs text-gray-600 dark:text-gray-300">
                    <summary class="cursor-pointer">Info teknis</summary>
                    <div class="mt-1 space-y-1">
                        @if (filled($recording->technical['user_agent'] ?? null))
                            <div>Browser: {{ $recording->technical['user_agent'] }}</div>
                        @endif
                        @if (filled($recording->technical['viewport'] ?? null))
                            <div>Layar: {{ $recording->technical['viewport'] }}</div>
                        @endif
                        @foreach ($recording->technical['console_errors'] ?? [] as $error)
                            <div class="break-all font-mono text-danger-600">{{ $error }}</div>
                        @endforeach
                    </div>
                </details>
            @endif
        @endif
        @if ($otherAttachments->isNotEmpty())
            <div class="mt-2 flex flex-wrap gap-2">
                @foreach ($otherAttachments as $file)
                    @if ($file->isImage())
                        <a href="{{ $file->temporaryUrl() }}" target="_blank" rel="noopener">
                            <img src="{{ $file->temporaryUrl() }}" alt="Lampiran tiket" class="h-20 w-28 rounded-lg border border-gray-200 object-cover dark:border-white/10" />
                        </a>
                    @else
                        <a href="{{ $file->temporaryUrl() }}" target="_blank" rel="noopener" class="rounded-lg border border-gray-200 px-2 py-1 text-xs text-primary-600 dark:border-white/10">{{ $file->original_name }}</a>
                    @endif
                @endforeach
            </div>
        @endif
    </div>

    @foreach ($ticket->ticketEvents->sortBy('occurred_at') as $event)
        @php
            $actor = $event->actor;
            $isClient = $actor instanceof \App\Models\User && $actor->isClient();
        @endphp
        @if ($event->action === 'pesan' || $event->action === 'minta_info' || $event->action === 'dibuka_kembali')
            <div class="flex gap-3">
                <div @class([
                    'flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold',
                    'bg-primary-100 text-primary-700 dark:bg-primary-500/20 dark:text-primary-300' => ! $isClient,
                    'bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300' => $isClient,
                ])>{{ $initials($actor?->name) }}</div>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
                        <span class="font-semibold text-gray-950 dark:text-white">{{ $event->actor_id === $me ? 'Anda' : ($actor?->name ?? '—') }}</span>
                        <span @class(['rounded px-1.5 py-0.5 text-[10px] font-medium uppercase tracking-wide', 'bg-primary-50 text-primary-600 dark:bg-primary-500/10' => ! $isClient, 'bg-amber-50 text-amber-700 dark:bg-amber-500/10' => $isClient])>{{ $isClient ? 'Klien' : 'Tim' }}</span>
                        @if ($event->action !== 'pesan')
                            <span class="text-gray-500">{{ $actionLabels[$event->action] }}</span>
                        @endif
                        <span class="text-gray-400" title="{{ $event->occurred_at->translatedFormat('d M Y H:i') }}">{{ $event->occurred_at->diffForHumans() }}</span>
                    </div>
                    <p class="mt-1 whitespace-pre-line text-sm text-gray-700 dark:text-gray-200">{{ $event->note }}</p>
                </div>
            </div>
        @else
            <div class="flex items-center gap-2 text-xs text-gray-500">
                <span class="h-px flex-1 bg-gray-200 dark:bg-white/10"></span>
                <span>
                    @if ($actor) {{ $event->actor_id === $me ? 'Anda' : $actor->name }} @endif
                    {{ $actionLabels[$event->action] ?? $event->action }}
                    @if ($event->action === 'ditinjau' && $event->note) — {{ $event->note }} @endif
                    · {{ $event->occurred_at->translatedFormat('d M H:i') }}
                </span>
                <span class="h-px flex-1 bg-gray-200 dark:bg-white/10"></span>
            </div>
        @endif
    @endforeach
</div>
