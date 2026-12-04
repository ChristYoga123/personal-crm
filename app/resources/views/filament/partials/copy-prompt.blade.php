@php
    /** @var list<array{title: string, prompt: string}> $prompts */
@endphp
<div class="space-y-4">
    @forelse ($prompts as $index => $item)
        <div
            x-data="{
                copied: false,
                copy() {
                    const text = this.$refs.prompt.value
                    const done = () => { this.copied = true; setTimeout(() => this.copied = false, 1500) }
                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(text).then(done)
                    } else {
                        this.$refs.prompt.select()
                        document.execCommand('copy')
                        done()
                    }
                },
            }"
            class="rounded-xl border border-gray-200 dark:border-white/10"
        >
            <div class="flex items-center justify-between gap-2 border-b border-gray-200 px-3 py-2 dark:border-white/10">
                <span class="text-sm font-semibold text-gray-950 dark:text-white">{{ $item['title'] }}</span>
                <x-filament::button size="xs" icon="heroicon-o-clipboard-document" x-on:click="copy()">
                    <span x-show="! copied">Salin</span>
                    <span x-show="copied" x-cloak>Tersalin ✓</span>
                </x-filament::button>
            </div>
            <textarea
                x-ref="prompt"
                readonly
                rows="{{ $loop->count > 1 ? 8 : 18 }}"
                class="block w-full resize-y border-0 bg-gray-50 p-3 font-mono text-xs text-gray-800 focus:ring-0 dark:bg-white/5 dark:text-gray-100"
            >{{ $item['prompt'] }}</textarea>
        </div>
    @empty
        <p class="text-sm text-gray-500">Belum ada isi untuk dijadikan prompt.</p>
    @endforelse
</div>
