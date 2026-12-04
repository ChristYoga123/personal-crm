<?php

namespace App\Http\Controllers;

use App\Enums\ContractVersionStatus;
use App\Models\Bast;
use App\Models\ContractVersion;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

/**
 * Print-friendly contract, BAST and invoice pages ("Print → Save as PDF").
 * Readable by admins, and by PICs of the project in the client panel.
 */
class DocumentController extends Controller
{
    public function bast(Bast $bast): View
    {
        $submission = $bast->acceptanceSubmission;
        $project = $submission->milestone->project;

        $this->authorizeProject($project);

        return view('documents.bast', [
            'bast' => $bast,
            'submission' => $submission,
            'project' => $project->load('client'),
            'business' => Setting::get(Setting::BusinessProfile),
        ]);
    }

    public function invoice(Invoice $invoice): View
    {
        $this->authorizeProject($invoice->project, clientNeedsIssued: ! $invoice->isVisibleToClient());

        return view('documents.invoice', [
            'invoice' => $invoice->load('invoiceLines', 'project.client'),
            'business' => Setting::get(Setting::BusinessProfile),
            'bank' => Setting::get(Setting::BankAccount),
        ]);
    }

    public function contract(ContractVersion $contractVersion): View
    {
        $project = $contractVersion->contract->project;

        $this->authorizeProject($project, clientNeedsIssued: $contractVersion->status === ContractVersionStatus::Draf);

        return view('documents.contract', [
            'version' => $contractVersion,
            'project' => $project->load('client'),
            'articles' => $contractVersion->articles()->filter(fn (array $article): bool => $article['number'] > 0)->values(),
            'business' => Setting::get(Setting::BusinessProfile),
        ]);
    }

    private function authorizeProject(Project $project, bool $clientNeedsIssued = false): void
    {
        /** @var User|null $admin */
        $admin = Auth::guard('web')->user();

        if ($admin !== null && ! $admin->isClient() && $admin->roles()->exists()) {
            return;
        }

        /** @var User|null $client */
        $client = Auth::guard('client')->user();

        abort_if($client === null || $clientNeedsIssued, 404);
        abort_unless(Project::query()->visibleToClientUser($client)->whereKey($project->getKey())->exists(), 404);
    }
}
