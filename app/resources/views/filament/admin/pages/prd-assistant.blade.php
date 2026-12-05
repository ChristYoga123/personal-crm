<x-filament-panels::page>
    @php
        $version = $this->getVersion();
        $messages = $this->getMessages();
        $pending = $this->pendingCount();
        $editable = $version->isEditable();
        $thinking = $this->isThinking();
    @endphp

    @if ($thinking)
        <div wire:poll.3s="checkAnswer" class="hidden"></div>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm dark:border-white/10 dark:bg-white/5">
        <div class="text-gray-600 dark:text-gray-300">
            PRD <strong>{{ $version->label }}</strong> · {{ $version->status->getLabel() }}
            · {{ $this->record->briefs()->count() }} catatan rapat dibaca
            · {{ number_format($this->tokenTotal(), 0, ',', '.') }} token terpakai
        </div>
        @if ($pending > 0 && $editable)
            <x-filament::button size="sm" color="success" icon="heroicon-o-check" wire:click="applyAllPending" wire:confirm="Terapkan {{ $pending }} usulan sekaligus?">
                Terapkan semua ({{ $pending }})
            </x-filament::button>
        @endif
    </div>

    @unless ($editable)
        <div class="rounded-xl border border-warning-200 bg-warning-50 px-4 py-3 text-sm dark:border-warning-500/30 dark:bg-warning-500/10">
            PRD {{ $version->label }} sedang {{ mb_strtolower($version->status->getLabel()) }}. Asisten hanya bisa membantu pada PRD draf; buat revisi PRD dulu.
        </div>
    @endunless

    <div class="space-y-3">
        @forelse ($messages as $message)
            @if ($message->role === 'user')
                <div class="flex justify-end">
                    <div class="max-w-[85%] whitespace-pre-line rounded-2xl rounded-br-sm bg-primary-600 px-4 py-2 text-sm text-white">{{ $message->content }}</div>
                </div>
            @else
                <div class="flex justify-start">
                    <div class="max-w-[85%] space-y-2">
                        @if (filled($message->content))
                            <div class="prose prose-sm max-w-none rounded-2xl rounded-bl-sm bg-white px-4 py-2 text-gray-800 shadow-sm dark:prose-invert dark:bg-white/5 dark:text-gray-100">
                                {!! str($message->content)->markdown(['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
                            </div>
                        @endif
                        @foreach ($message->proposals as $proposal)
                            <div wire:key="proposal-{{ $proposal->getKey() }}" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-dashed border-gray-300 bg-gray-50 px-3 py-2 text-sm dark:border-white/20 dark:bg-white/5">
                                <div class="flex items-start gap-2">
                                    <x-filament::icon icon="heroicon-o-light-bulb" class="mt-0.5 size-4 shrink-0 text-warning-500" />
                                    <span class="text-gray-800 dark:text-gray-100">{{ $proposal->describe() }}</span>
                                </div>
                                @if ($proposal->status === \App\Enums\PrdAiProposalStatus::Menunggu && $editable)
                                    <div class="flex gap-2">
                                        <x-filament::button size="xs" color="success" wire:click="applyProposal('{{ $proposal->getKey() }}')">Terapkan</x-filament::button>
                                        <x-filament::button size="xs" color="gray" wire:click="dismissProposal('{{ $proposal->getKey() }}')">Abaikan</x-filament::button>
                                    </div>
                                @else
                                    <x-filament::badge :color="$proposal->status->getColor()" size="sm">{{ $proposal->status->getLabel() }}</x-filament::badge>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        @empty
            <x-filament::section>
                <div class="flex flex-col items-center gap-3 py-4 text-center">
                    <x-filament::icon icon="heroicon-o-sparkles" class="size-10 text-gray-300" />
                    <p class="max-w-xl text-sm text-gray-500">
                        Asisten membaca catatan rapat proyek dan isi PRD draf, lalu memandu Anda: fitur → variabel → nilai → keputusan (AC).
                        Setiap usulan baru masuk ke PRD setelah Anda menekan <strong>Terapkan</strong>.
                    </p>
                    @if ($editable)
                        <x-filament::button icon="heroicon-o-document-text" wire:click="startFromNotes" wire:loading.attr="disabled">Mulai dari catatan rapat</x-filament::button>
                    @endif
                </div>
            </x-filament::section>
        @endforelse

        <div @class(['items-center gap-2 text-sm text-gray-500', 'flex' => $thinking]) @unless ($thinking) wire:loading.flex wire:target="send, startFromNotes" @endunless>
            <x-filament::loading-indicator class="size-4" /> Asisten sedang berpikir…
        </div>
    </div>

    @if ($editable)
        <form wire:submit="send" class="sticky bottom-0 space-y-2 rounded-xl border border-gray-200 bg-white p-3 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <textarea
                wire:model="draft"
                rows="3"
                placeholder="Jawab pertanyaan asisten, tempel catatan tambahan, atau minta: &quot;cek apa yang masih kurang&quot;"
                x-on:keydown.enter="if ($event.metaKey || $event.ctrlKey) { $event.preventDefault(); $wire.send() }"
                class="block w-full resize-y rounded-lg border-gray-300 text-sm dark:border-white/10 dark:bg-white/5 dark:text-white"
            ></textarea>
            @error('draft') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs text-gray-500">Ctrl/⌘ + Enter untuk kirim. Isi catatan rapat & PRD dikirim ke layanan AI yang dikonfigurasi.</span>
                <x-filament::button type="submit" icon="heroicon-o-paper-airplane" wire:loading.attr="disabled" wire:target="send, startFromNotes" :disabled="$thinking">Kirim</x-filament::button>
            </div>
        </form>
    @endif
</x-filament-panels::page>
