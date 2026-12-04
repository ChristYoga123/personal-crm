<?php

namespace App\Providers;

use App\Models\AcceptanceSubmission;
use App\Models\Bast;
use App\Models\BriefItem;
use App\Models\Client;
use App\Models\Comment;
use App\Models\ContractVersion;
use App\Models\ForumThread;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Pic;
use App\Models\PrdFeature;
use App\Models\PrdNfr;
use App\Models\PrdScopeItem;
use App\Models\PrdValue;
use App\Models\PrdVariable;
use App\Models\PrdVersion;
use App\Models\Project;
use App\Models\StoredFile;
use App\Models\Task;
use App\Models\TestRun;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::enforceMorphMap([
            'user' => User::class,
            'pic' => Pic::class,
            'client' => Client::class,
            'project' => Project::class,
            'prd_version' => PrdVersion::class,
            'prd_feature' => PrdFeature::class,
            'prd_variable' => PrdVariable::class,
            'prd_value' => PrdValue::class,
            'prd_scope_item' => PrdScopeItem::class,
            'prd_nfr' => PrdNfr::class,
            'contract_version' => ContractVersion::class,
            'acceptance_submission' => AcceptanceSubmission::class,
            'ticket' => Ticket::class,
            'task' => Task::class,
            'test_run' => TestRun::class,
            'invoice' => Invoice::class,
            'payment' => Payment::class,
            'bast' => Bast::class,
            'forum_thread' => ForumThread::class,
            'comment' => Comment::class,
            'stored_file' => StoredFile::class,
            'brief_item' => BriefItem::class,
        ]);
    }
}
