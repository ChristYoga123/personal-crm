<?php

namespace App\Filament\Admin\Resources\Projects\Pages;

use App\Enums\PrdAiProposalStatus;
use App\Filament\Admin\Resources\Projects\ProjectResource;
use App\Filament\Concerns\KeepsSubNavigationOrder;
use App\Jobs\AnswerPrdChat;
use App\Models\PrdAiMessage;
use App\Models\PrdAiProposal;
use App\Models\PrdVersion;
use App\Models\Project;
use App\Models\User;
use App\Services\AiClient;
use App\Services\PrdAssistant;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Chat with the PRD assistant (M11). It reads the project's meeting notes and the draft, asks questions and proposes
 * features, variables, values and decisions; the admin applies each proposal.
 *
 * @property Project $record
 */
class ProjectPrdAssistant extends Page
{
    use InteractsWithRecord;
    use KeepsSubNavigationOrder;

    protected static string $resource = ProjectResource::class;

    protected static ?string $navigationLabel = 'Asisten AI';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected string $view = 'filament.admin.pages.prd-assistant';

    public string $draft = '';

    public static function canAccess(array $parameters = []): bool
    {
        return AiClient::isConfigured() && parent::canAccess($parameters);
    }

    public function mount(int|string $record): void
    {
        abort_unless(AiClient::isConfigured(), 404);

        $this->record = $this->resolveRecord($record);

        abort_unless(static::getResource()::canEdit($this->record), 403);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Asisten AI · '.$this->record->name;
    }

    public function getVersion(): PrdVersion
    {
        return $this->record->currentPrdVersion();
    }

    /**
     * @return Collection<int, PrdAiMessage>
     */
    public function getMessages(): Collection
    {
        return PrdAiMessage::query()
            ->where('prd_version_id', $this->getVersion()->getKey())
            ->where('role', '!=', 'tool')
            ->with('proposals')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->filter(fn (PrdAiMessage $message): bool => filled($message->content) || $message->proposals->isNotEmpty())
            ->values();
    }

    public function pendingCount(): int
    {
        return PrdAiProposal::query()->where('prd_version_id', $this->getVersion()->getKey())->where('status', PrdAiProposalStatus::Menunggu)->count();
    }

    public function tokenTotal(): int
    {
        return (int) PrdAiMessage::query()->where('prd_version_id', $this->getVersion()->getKey())->selectRaw('COALESCE(SUM(prompt_tokens + completion_tokens), 0) as total')->value('total');
    }

    public function send(PrdAssistant $assistant): void
    {
        $this->validate(['draft' => ['required', 'string', 'max:20000']], ['draft.required' => 'Tulis pesan dulu.']);

        if ($this->isThinking()) {
            Notification::make()->title('Tunggu asisten selesai menjawab dulu.')->warning()->send();

            return;
        }

        $versionId = (string) $this->getVersion()->getKey();

        try {
            $assistant->ask($this->getVersion(), $this->currentUser(), trim($this->draft));
        } catch (ValidationException $exception) {
            Notification::make()->title(collect($exception->errors())->flatten()->first())->danger()->send();

            return;
        }

        $this->draft = '';
        Cache::forget(PrdAssistant::errorKey($versionId));
        Cache::put(PrdAssistant::busyKey($versionId), true, now()->addMinutes(15));
        AnswerPrdChat::dispatch($versionId);

        $this->checkAnswer();
    }

    /**
     * Whether a queued answer is still on its way; the view polls while it is.
     */
    public function isThinking(): bool
    {
        return Cache::has(PrdAssistant::busyKey((string) $this->getVersion()->getKey()));
    }

    public function checkAnswer(): void
    {
        $error = Cache::pull(PrdAssistant::errorKey((string) $this->getVersion()->getKey()));

        if (filled($error)) {
            Notification::make()->title('Asisten AI gagal menjawab')->body($error)->danger()->send();
        }
    }

    public function startFromNotes(PrdAssistant $assistant): void
    {
        $this->draft = 'Baca catatan rapat proyek ini, lalu bantu saya menyusun PRD. Mulai dengan mengusulkan daftar fitur.';
        $this->send($assistant);
    }

    public function applyProposal(string $id): void
    {
        $this->decide($id, fn (PrdAiProposal $proposal) => $proposal->apply($this->currentUser()));
    }

    public function dismissProposal(string $id): void
    {
        $this->decide($id, fn (PrdAiProposal $proposal) => $proposal->dismiss($this->currentUser()));
    }

    public function applyAllPending(): void
    {
        $applied = 0;

        foreach (PrdAiProposal::query()->where('prd_version_id', $this->getVersion()->getKey())->where('status', PrdAiProposalStatus::Menunggu)->orderBy('created_at')->orderBy('id')->get() as $proposal) {
            try {
                $proposal->apply($this->currentUser());
                $applied++;
            } catch (ValidationException) {
                // Skipped: what it refers to was removed meanwhile; it stays pending for the admin to dismiss.
            }
        }

        Notification::make()->title("{$applied} usulan diterapkan")->success()->send();
    }

    private function decide(string $id, \Closure $callback): void
    {
        $proposal = PrdAiProposal::query()->where('prd_version_id', $this->getVersion()->getKey())->findOrFail($id);

        try {
            $callback($proposal);
        } catch (ValidationException $exception) {
            Notification::make()->title(collect($exception->errors())->flatten()->first())->danger()->send();
        }
    }

    private function currentUser(): User
    {
        /** @var User */
        return Filament::auth()->user();
    }
}
