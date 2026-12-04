<?php

namespace App\Models;

use App\Enums\TestRunResult;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['test_case_id', 'result', 'reason', 'run_at', 'user_id'])]
class TestRun extends Model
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
            'result' => TestRunResult::class,
            'run_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<TestScenario, $this>
     */
    public function testCase(): BelongsTo
    {
        return $this->belongsTo(TestScenario::class, 'test_case_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
