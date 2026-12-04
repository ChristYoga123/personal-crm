<?php

namespace App\Filament\Actions;

use Closure;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

/**
 * "Salin prompt AI": shows one or more ready-to-paste prompts with a copy button each. The resolver returns
 * a list of ['title' => string, 'prompt' => string] and receives the usual action injections ($record, …).
 */
class CopyPromptAction
{
    public static function make(string $name, Closure $prompts): Action
    {
        return Action::make($name)
            ->label('Salin prompt AI')
            ->icon(Heroicon::OutlinedSparkles)
            ->color('gray')
            ->modalHeading('Prompt untuk AI')
            ->modalDescription('Salin lalu tempel ke asisten AI. Screenshot disalin terpisah (klik kanan → Copy image).')
            ->modalWidth('4xl')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup')
            ->modalContent(fn (Action $action) => view('filament.partials.copy-prompt', ['prompts' => $action->evaluate($prompts)]));
    }
}
