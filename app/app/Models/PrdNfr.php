<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['prd_version_id', 'position', 'category', 'statement', 'threshold', 'measurement'])]
#[Table('prd_nfrs')]
class PrdNfr extends Model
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
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<PrdVersion, $this>
     */
    public function prdVersion(): BelongsTo
    {
        return $this->belongsTo(PrdVersion::class, 'prd_version_id');
    }
}
