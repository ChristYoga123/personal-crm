<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;

#[Fillable(['disk', 'path', 'original_name', 'mime', 'size', 'sha256', 'owner_type', 'owner_id', 'uploaded_by_type', 'uploaded_by_id'])]
#[Table('files')]
class StoredFile extends Model
{
    use HasUlids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function uploadedBy(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Register a file already written to a disk, hashing its bytes so downloads can be verified.
     */
    public static function fromDisk(string $disk, string $path, ?Model $uploadedBy = null, ?Model $owner = null): self
    {
        $storage = Storage::disk($disk);

        return self::query()->create([
            'disk' => $disk,
            'path' => $path,
            'original_name' => basename($path),
            'mime' => (string) $storage->mimeType($path),
            'size' => (int) $storage->size($path),
            'sha256' => hash('sha256', (string) $storage->get($path)),
            'owner_type' => $owner?->getMorphClass(),
            'owner_id' => $owner?->getKey(),
            'uploaded_by_type' => $uploadedBy?->getMorphClass(),
            'uploaded_by_id' => $uploadedBy?->getKey(),
        ]);
    }

    public function temporaryUrl(int $minutes = 30): string
    {
        return Storage::disk($this->disk)->temporaryUrl($this->path, now()->addMinutes($minutes));
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }
}
