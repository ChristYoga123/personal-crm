<?php

namespace App\Http\Controllers\Api;

use App\Enums\TicketSeverity;
use App\Enums\TicketSource;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\StoredFile;
use App\Models\Ticket;
use App\Models\TicketRecording;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The JSON API the Chrome reporter extension talks to (M23). Everything is scoped to the projects the PIC can see.
 */
class ExtensionController extends Controller
{
    public const MaxSteps = 50;

    public function me(Request $request): JsonResponse
    {
        $user = $this->user($request);

        return response()->json(['data' => ['name' => $user->name, 'email' => $user->email]]);
    }

    public function projects(Request $request): JsonResponse
    {
        $projects = Project::query()
            ->visibleToClientUser($this->user($request))
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return response()->json(['data' => $projects->map(fn (Project $project): array => [
            'id' => $project->getKey(),
            'name' => $project->name,
            'code' => $project->code,
        ])->values()]);
    }

    public function storeTicket(Request $request, string $project): JsonResponse
    {
        $user = $this->user($request);
        $project = Project::query()->visibleToClientUser($user)->findOrFail($project);

        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:64', 'alpha_dash'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'severity' => ['nullable', Rule::enum(TicketSeverity::class)],
            'steps' => ['required', 'array', 'min:1', 'max:'.self::MaxSteps],
            'steps.*.action' => ['required', 'string', 'max:500'],
            'steps.*.url' => ['nullable', 'string', 'max:2048'],
            'steps.*.note' => ['nullable', 'string', 'max:1000'],
            'steps.*.at' => ['nullable', 'date'],
            'steps.*.screenshot' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            'technical' => ['nullable', 'array'],
            'technical.user_agent' => ['nullable', 'string', 'max:500'],
            'technical.viewport' => ['nullable', 'string', 'max:32'],
            'technical.console_errors' => ['nullable', 'array', 'max:50'],
            'technical.console_errors.*' => ['string', 'max:1000'],
        ]);

        $existing = TicketRecording::query()
            ->where('idempotency_key', $data['idempotency_key'])
            ->whereHas('ticket', fn ($query) => $query->where('project_id', $project->getKey())->where('reporter_id', $user->getKey()))
            ->first();

        if ($existing !== null) {
            return response()->json(['data' => $this->ticketData($existing->ticket)]);
        }

        $ticket = DB::transaction(function () use ($data, $project, $user): Ticket {
            $ticket = Ticket::open(
                $project,
                $user,
                $data['title'],
                $this->description($data),
                severity: isset($data['severity']) ? TicketSeverity::from($data['severity']) : null,
                source: TicketSource::Ekstensi,
            );

            $steps = collect($data['steps'])->map(function (array $step) use ($ticket, $user): array {
                $file = ($step['screenshot'] ?? null) instanceof UploadedFile
                    ? StoredFile::fromDisk('local', $step['screenshot']->store('tickets/extension', 'local'), $user, $ticket)
                    : null;

                return [
                    'action' => $step['action'],
                    'url' => $step['url'] ?? null,
                    'note' => $step['note'] ?? null,
                    'at' => $step['at'] ?? null,
                    'screenshot_file_id' => $file?->getKey(),
                ];
            })->values()->all();

            $ticket->ticketRecordings()->create([
                'steps' => $steps,
                'technical' => $data['technical'] ?? [],
                'idempotency_key' => $data['idempotency_key'],
            ]);

            return $ticket;
        });

        return response()->json(['data' => $this->ticketData($ticket)], 201);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->user($request)->currentAccessToken()->delete();

        return response()->json(['data' => ['ok' => true]]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function description(array $data): string
    {
        return filled($data['description'] ?? null)
            ? $data['description']
            : 'Dilaporkan lewat ekstensi ('.count($data['steps']).' langkah).';
    }

    /**
     * @return array{id: string, code: string, title: string, url: string}
     */
    private function ticketData(Ticket $ticket): array
    {
        return [
            'id' => $ticket->getKey(),
            'code' => $ticket->code(),
            'title' => $ticket->title,
            'url' => route('filament.client.resources.projects.tickets', ['record' => $ticket->project_id]),
        ];
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
