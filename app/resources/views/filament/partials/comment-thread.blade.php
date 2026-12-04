@php
    /** @var \Illuminate\Support\Collection<int, \App\Models\Comment> $comments */
    $me = \Filament\Facades\Filament::auth()->id();
    $initials = fn (?string $name): string => str($name ?? '?')->explode(' ')->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->join('');
@endphp

<div class="flex flex-col gap-4">
    @forelse ($comments as $comment)
        <div @class(['rounded-xl border p-3', 'border-gray-200 dark:border-white/10' => ! $comment->resolved_at, 'border-success-200 bg-success-50/40 opacity-75 dark:border-success-500/30' => $comment->resolved_at])>
            @foreach (collect([$comment])->merge($comment->replies) as $entry)
                @php $isClient = $entry->author?->isClient(); @endphp
                <div @class(['flex gap-3', 'mt-3 border-t border-gray-100 pt-3 dark:border-white/5' => ! $loop->first])>
                    <div @class([
                        'flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold',
                        'bg-primary-100 text-primary-700 dark:bg-primary-500/20 dark:text-primary-300' => ! $isClient,
                        'bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300' => $isClient,
                    ])>{{ $initials($entry->author?->name) }}</div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
                            <span class="font-semibold text-gray-950 dark:text-white">{{ $entry->author_id === $me ? 'Anda' : ($entry->author?->name ?? '—') }}</span>
                            <span @class(['rounded px-1.5 py-0.5 text-[10px] font-medium uppercase tracking-wide', 'bg-primary-50 text-primary-600 dark:bg-primary-500/10' => ! $isClient, 'bg-amber-50 text-amber-700 dark:bg-amber-500/10' => $isClient])>{{ $isClient ? 'Klien' : 'Tim' }}</span>
                            <span class="text-gray-400" title="{{ $entry->created_at->translatedFormat('d M Y H:i') }}">{{ $entry->created_at->diffForHumans() }}</span>
                        </div>
                        <p class="mt-1 whitespace-pre-line text-sm text-gray-700 dark:text-gray-200">{{ $entry->body }}</p>
                    </div>
                </div>
            @endforeach
            @if ($comment->resolved_at)
                <div class="mt-3 flex items-center gap-1 text-xs font-medium text-success-600">
                    <x-filament::icon icon="heroicon-m-check-circle" class="size-4" /> Ditandai selesai oleh tim
                </div>
            @endif
        </div>
    @empty
        <div class="flex flex-col items-center gap-2 rounded-xl border border-dashed border-gray-200 py-8 text-center dark:border-white/10">
            <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="size-8 text-gray-300" />
            <p class="text-sm text-gray-500">Belum ada komentar. Mulai diskusi di bawah.</p>
        </div>
    @endforelse
</div>
