<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * Admin decision on a client request. Deliberately has friendly options (bonus, next phase)
 * so not every request turns into a paid change request.
 */
enum ForumProcessedAction: string implements HasColor, HasDescription, HasLabel
{
    case PerubahanPrd = 'perubahan_prd';
    case ChangeRequest = 'change_request';
    case Bonus = 'bonus';
    case OutOfScope = 'out_of_scope';
    case Ditolak = 'ditolak';

    public function getLabel(): string
    {
        return match ($this) {
            self::PerubahanPrd => 'Masuk PRD',
            self::ChangeRequest => 'Jadi change request',
            self::Bonus => 'Dikerjakan tanpa biaya',
            self::OutOfScope => 'Simpan untuk fase berikutnya',
            self::Ditolak => 'Tidak diambil',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::PerubahanPrd => 'PRD belum disegel: dimasukkan ke draf berikutnya tanpa biaya tambahan.',
            self::ChangeRequest => 'PRD sudah disegel dan perubahannya berarti: perlu estimasi biaya/waktu dan persetujuan klien.',
            self::Bonus => 'Perubahan kecil yang kita kerjakan sebagai bonus, tanpa mengubah kontrak.',
            self::OutOfScope => 'Bagus, tapi tidak untuk proyek ini. Dicatat untuk fase atau proyek berikutnya.',
            self::Ditolak => 'Tidak akan dikerjakan. Wajib beri alasan yang jelas ke klien.',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::PerubahanPrd, self::Bonus => 'success',
            self::ChangeRequest => 'warning',
            self::OutOfScope => 'info',
            self::Ditolak => 'gray',
        };
    }

    /**
     * Whether the admin must explain the decision to the client.
     */
    public function requiresReason(): bool
    {
        return in_array($this, [self::ChangeRequest, self::Ditolak], true);
    }
}
