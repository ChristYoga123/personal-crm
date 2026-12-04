@php
    $board = $this->getBoard();
    $showProject = $this->showsProjectOnCards();
@endphp

<div class="flex gap-4 overflow-x-auto pb-4">
    @foreach ($board as $column)
        <div class="flex w-72 shrink-0 flex-col rounded-xl bg-gray-100 dark:bg-white/5" wire:key="column-{{ $column['position'] }}">
            <div class="flex items-center justify-between px-3 py-2.5">
                <div class="flex items-center gap-2 text-sm font-semibold text-gray-700 dark:text-gray-200">
                    @if ($column['is_done'])
                        <x-filament::icon icon="heroicon-m-check-circle" class="size-4 text-success-500" />
                    @endif
                    {{ $column['name'] }}
                </div>
                <span class="rounded-full bg-white px-2 text-xs font-medium text-gray-500 dark:bg-white/10">{{ $column['tasks']->count() }}</span>
            </div>

            <div
                class="flex min-h-24 flex-1 flex-col gap-2 px-2 pb-2"
                data-column="{{ $column['position'] }}"
                x-data
                x-init="
                    window.Sortable.create($el, {
                        group: 'task-board',
                        draggable: '[data-task]',
                        animation: 150,
                        ghostClass: 'opacity-40',
                        onEnd: (event) => {
                            if (event.from === event.to && event.oldDraggableIndex === event.newDraggableIndex) return
                            $wire.moveTask(event.item.dataset.task, Number(event.to.dataset.column), event.newDraggableIndex)
                        },
                    })
                "
            >
                @foreach ($column['tasks'] as $task)
                    @php $progress = $task->checklistProgress(); @endphp
                    <div
                        data-task="{{ $task->getKey() }}"
                        wire:key="task-{{ $task->getKey() }}"
                        wire:click="mountAction('editTask', { task: '{{ $task->getKey() }}' })"
                        class="cursor-grab rounded-lg border border-gray-200 bg-white p-3 shadow-sm transition hover:border-primary-300 hover:shadow active:cursor-grabbing dark:border-white/10 dark:bg-gray-900"
                    >
                        @if ($showProject)
                            <div class="mb-1 truncate text-[11px] font-medium uppercase tracking-wide text-gray-400">
                                {{ $task->project->code }} · {{ $task->project->client?->name }}
                            </div>
                        @endif

                        <div @class(['text-sm font-medium text-gray-950 dark:text-white', 'line-through opacity-60' => $column['is_done']])>{{ $task->title }}</div>

                        <div class="mt-2 flex flex-wrap items-center gap-1.5">
                            <x-filament::badge :color="$task->type->getColor()" size="sm">{{ $task->type->getLabel() }}</x-filament::badge>
                            @if ($task->priority !== \App\Enums\TaskPriority::Sedang)
                                <x-filament::badge :color="$task->priority->getColor()" size="sm">{{ $task->priority->getLabel() }}</x-filament::badge>
                            @endif
                            @if (! $task->feature_lineage_key && in_array($task->type, [\App\Enums\TaskType::Fitur, \App\Enums\TaskType::Bug], true))
                                <x-filament::badge color="warning" size="sm" icon="heroicon-m-exclamation-triangle" title="Tidak terhubung ke fitur PRD. Kalau ini permintaan klien, catat lewat Permintaan.">Di luar PRD</x-filament::badge>
                            @endif
                            @if ($task->is_unscheduled)
                                <x-filament::badge color="gray" size="sm">Unscheduled</x-filament::badge>
                            @endif
                        </div>

                        <div class="mt-2 flex items-center justify-between gap-2 text-xs text-gray-500">
                            <div class="flex items-center gap-3">
                                @if ($progress['total'] > 0)
                                    <span @class(['flex items-center gap-1', 'text-success-600' => $progress['done'] === $progress['total']])>
                                        <x-filament::icon icon="heroicon-m-check-circle" class="size-3.5" />
                                        {{ $progress['done'] }}/{{ $progress['total'] }}
                                    </span>
                                @endif
                                @if ($task->due_date)
                                    <span @class(['flex items-center gap-1', 'text-danger-600' => ! $column['is_done'] && $task->due_date->isPast()])>
                                        <x-filament::icon icon="heroicon-m-calendar" class="size-3.5" />
                                        {{ $task->due_date->translatedFormat('d M') }}
                                    </span>
                                @endif
                            </div>
                            @if ($task->assignee)
                                <span class="flex size-6 items-center justify-center rounded-full bg-primary-100 text-[10px] font-semibold text-primary-700 dark:bg-primary-500/20 dark:text-primary-300" title="{{ $task->assignee->name }}">
                                    {{ str($task->assignee->name)->explode(' ')->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->join('') }}
                                </span>
                            @endif
                        </div>

                        @if ($progress['total'] > 0)
                            <div class="mt-2 h-1 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                                <div class="h-full rounded-full bg-success-500" style="width: {{ round($progress['done'] / $progress['total'] * 100) }}%"></div>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
