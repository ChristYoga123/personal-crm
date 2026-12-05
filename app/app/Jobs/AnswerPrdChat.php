<?php

namespace App\Jobs;

use App\Exceptions\AiException;
use App\Models\PrdVersion;
use App\Services\PrdAssistant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Lets the PRD assistant answer outside the web request: the model can take minutes, longer than shared hosting lets
 * a request live. The page polls {@see PrdAssistant::isBusy()} and shows {@see PrdAssistant::pullError()}.
 */
class AnswerPrdChat implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public string $prdVersionId) {}

    public function handle(PrdAssistant $assistant): void
    {
        $version = PrdVersion::query()->find($this->prdVersionId);

        try {
            if ($version !== null) {
                $assistant->respond($version);
            }
        } catch (AiException $exception) {
            Cache::put(PrdAssistant::errorKey($this->prdVersionId), $exception->getMessage(), now()->addHour());
        } catch (ValidationException $exception) {
            Cache::put(PrdAssistant::errorKey($this->prdVersionId), collect($exception->errors())->flatten()->first(), now()->addHour());
        } finally {
            Cache::forget(PrdAssistant::busyKey($this->prdVersionId));
        }
    }

    public function failed(?\Throwable $exception): void
    {
        Cache::forget(PrdAssistant::busyKey($this->prdVersionId));
        Cache::put(PrdAssistant::errorKey($this->prdVersionId), 'Asisten AI berhenti karena kesalahan sistem. Coba kirim lagi.', now()->addHour());
    }
}
