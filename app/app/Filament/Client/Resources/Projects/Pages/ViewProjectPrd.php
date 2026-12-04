<?php

namespace App\Filament\Client\Resources\Projects\Pages;

use App\Enums\PrdVersionStatus;
use App\Filament\Client\Resources\Projects\ProjectResource;
use App\Models\Comment;
use App\Models\Pic;
use App\Models\PrdValue;
use App\Models\PrdVersion;
use App\Models\Project;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The PIC reads the PRD sent for discussion, comments on any part of it and answers
 * "Tanyakan ke klien" questions (M19, M08).
 *
 * @property Project $record
 */
class ViewProjectPrd extends Page
{
    use \App\Filament\Concerns\KeepsSubNavigationOrder;

    use InteractsWithRecord;

    protected static string $resource = ProjectResource::class;

    protected static ?string $navigationLabel = 'PRD';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected string $view = 'filament.client.pages.view-project-prd';

    public ?string $versionId = null;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->versionId = $this->record->clientVisiblePrdVersion()?->getKey();
    }

    public function getVersion(): ?PrdVersion
    {
        if ($this->versionId === null) {
            return null;
        }

        return PrdVersion::query()
            ->with([
                'prdFeatures' => fn ($query) => $query->orderBy('position'),
                'prdFeatures.prdVariables' => fn ($query) => $query->orderBy('position'),
                'prdFeatures.prdVariables.prdValues' => fn ($query) => $query->orderBy('position'),
                'prdFeatures.prdVariables.prdValues.clientQuestion',
                'prdScopeItems' => fn ($query) => $query->orderBy('position'),
                'prdNfrs' => fn ($query) => $query->orderBy('position'),
            ])
            ->findOrFail($this->versionId);
    }

    /**
     * Number of root comments per "type:id" part, for the badges next to each comment button.
     *
     * @return array<string, int>
     */
    public function getCommentCounts(): array
    {
        if ($this->versionId === null) {
            return [];
        }

        return Comment::query()
            ->where('prd_version_id', $this->versionId)
            ->whereNull('parent_id')
            ->selectRaw('commentable_type, commentable_id, count(*) as total')
            ->groupBy('commentable_type', 'commentable_id')
            ->get()
            ->mapWithKeys(fn (Comment $comment): array => ["{$comment->commentable_type}:{$comment->commentable_id}" => (int) $comment->getAttribute('total')])
            ->all();
    }

    public function getTitle(): string|Htmlable
    {
        return 'PRD · '.$this->record->name;
    }

    public function getSubheading(): string|Htmlable|null
    {
        $version = $this->getVersion();

        return $version ? "Versi {$version->label} · {$version->status->getLabel()}" : null;
    }

    public function commentAction(): Action
    {
        return Action::make('comment')
            ->label('Komentar')
            ->iconButton()
            ->icon(Heroicon::OutlinedChatBubbleOvalLeft)
            ->tooltip('Komentari bagian ini')
            ->badge(fn (array $arguments): ?int => $this->getCommentCounts()["{$arguments['type']}:{$arguments['id']}"] ?? null)
            ->color(fn (array $arguments): string => isset($this->getCommentCounts()["{$arguments['type']}:{$arguments['id']}"]) ? 'primary' : 'gray')
            ->slideOver()
            ->modalWidth('lg')
            ->modalHeading(fn (array $arguments): string => (new Comment)->setRelation('commentable', $this->resolvePart($arguments))->targetLabel())
            ->modalDescription('Semua komentar terlihat oleh tim dan PIC proyek ini.')
            ->modalContent(fn (array $arguments) => view('filament.partials.comment-thread', [
                'comments' => $this->commentsFor($arguments),
            ]))
            ->modalSubmitActionLabel('Kirim komentar')
            ->schema(function (array $arguments): array {
                if (! $this->getVersion()?->acceptsClientComments()) {
                    return [];
                }

                $threads = $this->commentsFor($arguments)
                    ->mapWithKeys(fn (Comment $comment): array => [$comment->getKey() => ($comment->author?->name ?? '—').': '.str($comment->body)->limit(60)])
                    ->all();

                return [
                    Select::make('parent_id')
                        ->label('Balas ke')
                        ->placeholder('Komentar baru')
                        ->options($threads)
                        ->visible($threads !== []),
                    Textarea::make('body')->label('Pesan Anda')->rows(3)->required()->maxLength(5000),
                ];
            })
            ->modalSubmitAction(fn (Action $action): Action|false => $this->getVersion()?->acceptsClientComments() ? $action : false)
            ->action(function (array $arguments, array $data): void {
                $version = $this->getVersion();

                abort_unless($version?->acceptsClientComments(), 403);

                $parent = filled($data['parent_id'] ?? null)
                    ? $this->commentsFor($arguments)->firstWhere('id', $data['parent_id'])
                    : null;

                $version->addComment($this->currentUser(), $data['body'], $this->resolvePart($arguments), $parent);

                Notification::make()->title('Komentar terkirim')->success()->send();
            });
    }

    public function approveAction(): Action
    {
        return Action::make('approve')
            ->label('Setujui PRD')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->visible(fn (): bool => $this->getVersion()?->status === PrdVersionStatus::KandidatFinal && $this->getVersion()->picApproval() === null)
            ->modalHeading(fn (): string => 'Setujui PRD '.$this->getVersion()?->label)
            ->modalDescription('Persetujuan ini mengikat isi PRD yang Anda lihat sekarang. Bila isinya berubah, persetujuan tidak berlaku.')
            ->modalSubmitActionLabel('Setujui')
            ->fillForm(fn (): array => ['expected_content_sha256' => $this->getVersion()?->content_sha256])
            ->schema([
                Hidden::make('expected_content_sha256'),
                TextEntry::make('consent')
                    ->hiddenLabel()
                    ->state(PrdVersion::ConsentText),
                Checkbox::make('accepted')
                    ->label('Saya sudah membaca dan menyetujui pernyataan di atas.')
                    ->accepted()
                    ->validationMessages(['accepted' => 'Centang pernyataan untuk menyetujui.']),
                TextEntry::make('hash')
                    ->label('Sidik isi (SHA-256)')
                    ->state(fn (): ?string => $this->getVersion()?->content_sha256)
                    ->fontFamily('mono')
                    ->size('xs')
                    ->copyable(),
            ])
            ->action(function (array $data, Action $action): void {
                try {
                    $this->getVersion()->approveByPic(
                        $this->currentPic(),
                        $this->currentUser(),
                        (string) $data['expected_content_sha256'],
                        (string) request()->ip(),
                        (string) request()->userAgent(),
                    );
                } catch (ValidationException $exception) {
                    Notification::make()->title(collect($exception->errors())->flatten()->first())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title('PRD disetujui')->body('Tim akan menyetujui dan menyegel PRD ini.')->success()->send();
            });
    }

    public function revokeApprovalAction(): Action
    {
        return Action::make('revokeApproval')
            ->label('Batalkan persetujuan')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->link()
            ->visible(fn (): bool => $this->getVersion()?->status === PrdVersionStatus::KandidatFinal && $this->getVersion()->picApproval() !== null)
            ->modalHeading('Batalkan persetujuan?')
            ->modalDescription('Versi ini akan dibatalkan sebagai kandidat final. Tim perlu menyiapkan versi baru sebelum Anda bisa menyetujui lagi.')
            ->schema([
                Textarea::make('reason')->label('Alasan')->rows(3)->required(),
            ])
            ->action(function (array $data): void {
                $this->getVersion()->revokePicApproval($this->currentPic(), $data['reason']);
                $this->versionId = $this->record->clientVisiblePrdVersion()?->getKey();

                Notification::make()->title('Persetujuan dibatalkan')->success()->send();
            });
    }

    public function answerAction(): Action
    {
        return Action::make('answer')
            ->label('Jawab')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('warning')
            ->size('sm')
            ->modalHeading(fn (array $arguments): string => $this->resolveValue($arguments)->prdVariable->question
                ?: 'Pertanyaan untuk '.$this->resolveValue($arguments)->prdVariable->name)
            ->modalDescription(fn (array $arguments): string => 'Kondisi: '.$this->resolveValue($arguments)->prdVariable->name.' = '.$this->resolveValue($arguments)->value_label)
            ->fillForm(fn (array $arguments): array => [
                'option' => $this->resolveValue($arguments)->clientQuestion?->answer_option,
                'text' => $this->resolveValue($arguments)->clientQuestion?->answer_text,
            ])
            ->schema(fn (array $arguments): array => [
                Radio::make('option')
                    ->label('Pilih jawaban')
                    ->options(collect($this->resolveValue($arguments)->clientQuestion?->options ?? [])->mapWithKeys(fn (string $option): array => [$option => $option])->all())
                    ->live(),
                Textarea::make('text')
                    ->label('Atau tulis jawaban sendiri')
                    ->rows(3)
                    ->required(fn (Get $get): bool => blank($get('option'))),
            ])
            ->action(function (array $arguments, array $data): void {
                $value = $this->resolveValue($arguments);

                abort_unless($this->getVersion()?->acceptsClientComments() && $value->clientQuestion, 403);

                $value->clientQuestion->answer($this->currentPic(), $data['option'] ?? null, $data['text'] ?? null);

                Notification::make()->title('Jawaban terkirim')->success()->send();
            });
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return Collection<int, Comment>
     */
    protected function commentsFor(array $arguments): Collection
    {
        $part = $this->resolvePart($arguments);

        return Comment::query()
            ->where('prd_version_id', $this->versionId)
            ->whereMorphedTo('commentable', $part)
            ->whereNull('parent_id')
            ->with(['author', 'replies.author'])
            ->oldest()
            ->get();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function resolvePart(array $arguments): Model
    {
        $version = $this->getVersion();

        abort_if($version === null, 404);

        return $version->findPart((string) $arguments['type'], (string) $arguments['id']);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function resolveValue(array $arguments): PrdValue
    {
        /** @var PrdValue */
        return $this->resolvePart(['type' => 'prd_value', 'id' => $arguments['value']]);
    }

    protected function currentUser(): User
    {
        /** @var User */
        return Filament::auth()->user();
    }

    protected function currentPic(): Pic
    {
        return $this->record->picFor($this->currentUser()) ?? abort(403);
    }
}
