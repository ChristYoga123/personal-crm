<?php

namespace App\Services;

use App\Exceptions\AiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Minimal client for an OpenAI-compatible Chat Completions endpoint. The key never leaves the server.
 */
class AiClient
{
    public static function isConfigured(): bool
    {
        return filled(config('services.ai.url')) && filled(config('services.ai.key')) && filled(config('services.ai.model'));
    }

    /**
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $tools
     * @return array{message: array<string, mixed>, usage: array{prompt_tokens: int, completion_tokens: int}}
     */
    public function chat(array $messages, array $tools = []): array
    {
        throw_unless(self::isConfigured(), new AiException('Asisten AI belum dikonfigurasi (AI_API_URL, AI_API_KEY, AI_MODEL).'));

        try {
            $response = Http::withToken((string) config('services.ai.key'))
                ->acceptJson()
                ->timeout((int) config('services.ai.timeout', 120))
                ->post($this->endpoint(), array_filter([
                    'model' => config('services.ai.model'),
                    'messages' => $messages,
                    'tools' => $tools === [] ? null : $tools,
                    'temperature' => 0.3,
                ], fn (mixed $value): bool => $value !== null));
        } catch (ConnectionException $exception) {
            $timeout = (int) config('services.ai.timeout', 120);

            throw new AiException(str_contains($exception->getMessage(), 'timed out')
                ? "Layanan AI tidak selesai menjawab dalam {$timeout} detik. Naikkan AI_TIMEOUT atau pakai model yang lebih cepat."
                : 'Tidak bisa menghubungi layanan AI di '.config('services.ai.url').': '.str($exception->getMessage())->limit(200));
        }

        if ($response->failed()) {
            $reason = $response->json('error.message') ?? $response->json('message');

            throw new AiException('Layanan AI menolak permintaan ('.$response->status().')'.(is_string($reason) ? ': '.str($reason)->limit(200) : '.'));
        }

        $message = $response->json('choices.0.message');
        throw_unless(is_array($message), new AiException('Jawaban layanan AI tidak dikenali.'));

        return [
            'message' => $message,
            'usage' => [
                'prompt_tokens' => (int) $response->json('usage.prompt_tokens', 0),
                'completion_tokens' => (int) $response->json('usage.completion_tokens', 0),
            ],
        ];
    }

    private function endpoint(): string
    {
        $url = rtrim((string) config('services.ai.url'), '/');

        return str_ends_with($url, '/chat/completions') ? $url : $url.'/chat/completions';
    }
}
