<?php

namespace App\Providers;

use App\Models;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        \Illuminate\Pagination\Paginator::defaultView('admin.layouts.pages');
        \Illuminate\Pagination\Paginator::defaultSimpleView('admin.layouts.pages');
        // Short names in the database instead of class names
        Relation::morphMap([
            'client' => Models\Client::class, 'project' => Models\Project::class, 'task' => Models\Task::class,
            'document' => Models\Document::class, 'user' => Models\User::class, 'role' => Models\Role::class,
            'expense' => Models\Expense::class, 'payment' => Models\Payment::class, 'journal_entry' => Models\JournalEntry::class, 'invoice_adjustment' => Models\InvoiceAdjustment::class,
            'ledger_account' => Models\LedgerAccount::class, 'compliance' => Models\ComplianceItem::class,
            'vendor' => Models\Vendor::class, 'contract' => Models\Contract::class, 'renewal' => Models\Renewal::class, 'engagement' => Models\Engagement::class,
            'bug' => Models\Bug::class, 'release' => Models\Release::class, 'deployment' => Models\Deployment::class, 'backup' => Models\Backup::class, 'backup_restore' => Models\BackupRestore::class, 'knowledge_item' => Models\KnowledgeItem::class,
            'email_campaign' => Models\EmailCampaign::class, 'email_message' => Models\EmailMessage::class, 'contract_period' => Models\ContractPeriod::class, 'notify_rule' => Models\NotifyRule::class,
        ]);

        // @can('invoice.view') asks the same question as the middleware
        Gate::before(fn (Models\User $user, string $ability) => str_contains($ability, '.') ? $user->allowed($ability) : null);

        \App\Support\ClientMail::listen();
        foreach (['created', 'updated', 'deleted'] as $event) {
            Event::listen("eloquent.$event: *", fn (string $name, array $data) => Audit::model($event, $data[0]));
        }
    }
}
