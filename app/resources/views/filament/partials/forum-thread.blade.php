@php
    /** @var \App\Models\ForumThread $thread */
    $me = \Filament\Facades\Filament::auth()->id();
    $initials = fn (?string $name): string => str($name ?? '?')->explode(' ')->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->join('');
    $decision = $thread->processed_action;
@endphp

<div class="flex flex-col gap-4">
    <div @class([
        'rounded-xl border px-4 py-3 text-sm',
        'border-info-200 bg-info-50 dark:border-info-500/30 dark:bg-info-500/10' => ! $decision,
        'border-success-200 bg-success-50 dark:border-success-500/30 dark:bg-success-500/10' => $decision?->getColor() === 'success',
        'border-warning-200 bg-warning-50 dark:border-warning-500/30 dark:bg-warning-500/10' => $decision?->getColor() === 'warning',
        'border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-white/5' => in_array($decision?->getColor(), ['info', 'gray'], true),
    ])>
        <div class="text-xs uppercase tracking-wide text-gray-500">Keputusan</div>
        @if ($decision)
            <div class="font-semibold text-gray-950 dark:text-white">
                {{ $decision->getLabel() }}
                @if ($thread->cr_amount) · Rp {{ number_format($thread->cr_amount, 0, ',', '.') }} @endif
            </div>
            @if ($thread->processed_reason)
                <p class="mt-1 whitespace-pre-line text-gray-700 dark:text-gray-200">{{ $thread->processed_reason }}</p>
            @endif
            @if ($thread->done_criteria)
                <div class="mt-2 text-xs uppercase tracking-wide text-gray-500">Kriteria selesai</div>
                <ul class="mt-1 list-disc ps-5 text-gray-700 dark:text-gray-200">
                    @foreach ($thread->done_criteria as $criterion)
                        <li>{{ $criterion }}</li>
                    @endforeach
                </ul>
            @endif
        @else
            <div class="font-semibold text-gray-950 dark:text-white">Menunggu keputusan tim</div>
        @endif
    </div>

    @foreach ($thread->forumPosts->sortBy('created_at') as $post)
        @php $isClient = $post->author?->isClient(); @endphp
        <div class="flex gap-3">
            <div @class([
                'flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold',
                'bg-primary-100 text-primary-700 dark:bg-primary-500/20 dark:text-primary-300' => ! $isClient,
                'bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300' => $isClient,
            ])>{{ $initials($post->author?->name) }}</div>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
                    <span class="font-semibold text-gray-950 dark:text-white">{{ $post->author_id === $me ? 'Anda' : ($post->author?->name ?? '—') }}</span>
                    <span @class(['rounded px-1.5 py-0.5 text-[10px] font-medium uppercase tracking-wide', 'bg-primary-50 text-primary-600 dark:bg-primary-500/10' => ! $isClient, 'bg-amber-50 text-amber-700 dark:bg-amber-500/10' => $isClient])>{{ $isClient ? 'Klien' : 'Tim' }}</span>
                    <span class="text-gray-400" title="{{ $post->created_at->translatedFormat('d M Y H:i') }}">{{ $post->created_at->diffForHumans() }}</span>
                </div>
                <p class="mt-1 whitespace-pre-line text-sm text-gray-700 dark:text-gray-200">{{ $post->body }}</p>
            </div>
        </div>
    @endforeach
</div>
