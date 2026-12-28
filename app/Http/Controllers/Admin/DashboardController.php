<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccessGrant;
use App\Models\Activity;
use App\Models\Approval;
use App\Models\AuditLead;
use App\Models\AuditLog;
use App\Models\Backup;
use App\Models\BackupRestore;
use App\Models\BlogPost;
use App\Models\Budget;
use App\Models\Bug;
use App\Models\Career;
use App\Models\Client;
use App\Models\ComplianceItem;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\ContractPeriod;
use App\Models\Document;
use App\Models\EmailAccount;
use App\Models\EmailCampaign;
use App\Models\EmailContact;
use App\Models\EmailMessage;
use App\Models\EmailTemplate;
use App\Models\Engagement;
use App\Models\Expense;
use App\Models\Page;
use App\Models\PageView;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Portfolio;
use App\Models\KnowledgeItem;
use App\Models\Presence;
use App\Models\Project;
use App\Models\Release;
use App\Models\Renewal;
use App\Models\Service;
use App\Models\Task;
use App\Models\TeamMember;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Library;
use App\Support\Vault;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Every figure comes from the database, limited to what the signed-in person may see. A part they may not see is null. */
class DashboardController extends Controller
{
    public function index()
    {
        return view('admin.dashboard', ['initial' => $this->payload('30d', null, null)]);
    }

    /** Polled by the page for live updates and when the date filter changes. */
    public function data(Request $request)
    {
        $data = $request->validate(['range' => 'nullable|in:7d,30d,90d,12m,custom', 'from' => 'nullable|required_if:range,custom|date', 'to' => 'nullable|required_if:range,custom|date|after_or_equal:from']);

        return response()->json($this->payload($data['range'] ?? '30d', $data['from'] ?? null, $data['to'] ?? null));
    }

    private function payload(string $range, ?string $from, ?string $to): array
    {
        $user = auth()->user();
        [$start, $end] = $this->period($range, $from, $to);
        $days = (int) $start->diffInDays($end) + 1;
        $before = $start->copy()->subDays($days);

        return [
            'range'     => ['key' => $range, 'from' => $start->toDateString(), 'to' => $end->toDateString(), 'days' => $days],
            'stats'     => $this->stats(),
            'money'     => $user->allowed('invoice.view') && $user->allowed('invoice.sensitive') ? $this->money($start, $end) : null,
            'analytics' => $user->allowed('analytics.view') ? $this->analytics($start, $end, $before) : null,
            'projects'  => $user->allowed('projects.view') ? $this->projects() : null,
            'deadlines' => $this->deadlines(),
            'activity'  => ! $user->allowed('audit.view') ? null : Activity::latest('created_at')->latest('id')->take(8)->get()->map(fn ($a) => [
                'subject' => $a->subject, 'action' => $a->action, 'title' => $a->title, 'url' => $a->url, 'at' => $a->created_at?->toIso8601String(),
            ]),
            'system'    => $user->allowed('settings.settings') ? $this->system() : null,
            'ops'       => $this->operations(),
            'content'   => ! $user->allowed('pages.view') ? null : [
                ['label' => 'Services', 'n' => Service::where('is_published', true)->count(), 'url' => route('admin.services.index', [], false)],
                ['label' => 'Blog posts', 'n' => BlogPost::where('is_published', true)->count(), 'url' => route('admin.blog.index', [], false)],
                ['label' => 'Portfolio', 'n' => Portfolio::where('is_published', true)->count(), 'url' => route('admin.portfolio.index', [], false)],
                ['label' => 'Team members', 'n' => TeamMember::count(), 'url' => route('admin.team.index', [], false)],
                ['label' => 'Open jobs', 'n' => Career::where('is_published', true)->where('status', 'open')->count(), 'url' => route('admin.careers.index', [], false)],
            ],
            'at'        => now()->toIso8601String(),
        ];
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function period(string $range, ?string $from, ?string $to): array
    {
        $end = now()->endOfDay();

        return match ($range) {
            '7d'     => [now()->subDays(6)->startOfDay(), $end],
            '90d'    => [now()->subDays(89)->startOfDay(), $end],
            '12m'    => [now()->subMonthsNoOverflow(11)->startOfMonth(), $end],
            'custom' => [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()],
            default  => [now()->subDays(29)->startOfDay(), $end],
        };
    }

    private function docs(string $type)
    {
        return Document::where('type', $type)->visibleTo(auth()->user(), $type);
    }

    private function stats(): array
    {
        $user = auth()->user();
        $invoices = $this->docs('invoice')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return [
            'clients'         => Client::visibleTo($user)->count(),
            'active'          => Project::visibleTo($user)->where('status', 'active')->count(),
            'completed'       => Project::visibleTo($user)->where('status', 'completed')->count(),
            'tasks'           => Task::visibleTo($user)->where('status', '!=', 'done')->count(),
            'invoices'        => (int) $invoices->sum(),
            'unpaid'          => (int) $invoices->only(Document::OPEN)->sum(),
            'quotations'      => $this->docs('quotation')->count(),
            'open_quotations' => $this->docs('quotation')->whereIn('status', ['draft', 'sent'])->count(),
            'unread'          => $user->allowed('messages.view') ? Contact::where('is_read', false)->count() : 0,
        ];
    }

    /** Currencies are never added together, so each one gets its own figures. */
    private function money(Carbon $start, Carbon $end): array
    {
        $invoices = $this->docs('invoice')->where('status', '!=', 'draft')->get(['id', 'type', 'status', 'currency', 'total', 'received', 'adjusted', 'due_date']);
        // What was really received, by payment date. Refunds count against it.
        $received = PaymentAllocation::active()->whereIn('document_id', $invoices->pluck('id'))->with('payment:id,kind,date,currency')->get()
            ->map(fn ($a) => ['currency' => $a->payment->currency, 'date' => $a->payment->date, 'amount' => $a->payment->kind === 'refund' ? -$a->amount : (float) $a->amount])->groupBy('currency');
        $months = collect(range(11, 0))->map(fn ($i) => now()->startOfMonth()->subMonthsNoOverflow($i));

        return $invoices->groupBy('currency')->sortByDesc(fn ($group) => $group->count())->map(function ($group, $currency) use ($start, $end, $months, $received) {
            $paid = $received[$currency] ?? collect();
            $open = $group->whereIn('status', Document::OPEN);

            return [
                'currency'    => $currency,
                'revenue'     => round((float) $paid->sum('amount'), 2),
                'paid'        => round((float) $paid->filter(fn ($p) => $p['date']->between($start, $end))->sum('amount'), 2),
                'outstanding' => round((float) $open->sum('balance'), 2),
                'overdue'     => round((float) $open->filter(fn ($d) => $d->is_overdue)->sum('balance'), 2),
                'months'      => $months->map(fn ($m) => [
                    'label' => $m->format('M'), 'full' => $m->format('F Y'),
                    'value' => round((float) $paid->filter(fn ($p) => $p['date']->isSameMonth($m))->sum('amount'), 2),
                ])->all(),
            ];
        })->values()->all();
    }

    private function analytics(Carbon $start, Carbon $end, Carbon $before): array
    {
        $figures = function (Carbon $a, Carbon $b) {
            $row = PageView::whereBetween('created_at', [$a, $b])->selectRaw('count(*) as views, count(distinct ip) as visitors')->first();

            return ['views' => (int) $row->views, 'visitors' => (int) $row->visitors,
                'enquiries' => Contact::whereBetween('created_at', [$a, $b])->count() + AuditLead::whereBetween('created_at', [$a, $b])->count()];
        };

        // Long periods are grouped by month so the line stays readable
        $monthly = $start->diffInDays($end) > 120;
        $counts = PageView::whereBetween('created_at', [$start, $end])->selectRaw('DATE(created_at) as d, count(*) as n')->groupBy('d')->pluck('n', 'd');
        $series = [];
        for ($day = $start->copy(); $day <= $end; $day->addDay()) {
            $key = $monthly ? $day->format('Y-m') : $day->toDateString();
            $series[$key] ??= ['label' => $monthly ? $day->format('M Y') : $day->format('j M'), 'value' => 0];
            $series[$key]['value'] += (int) ($counts[$day->toDateString()] ?? 0);
        }

        return [
            'now'    => $figures($start, $end),
            'before' => $figures($before, $start->copy()->subSecond()),
            'series' => array_values($series),
            'top'    => PageView::whereBetween('created_at', [$start, $end])->selectRaw('url, count(*) as n')->groupBy('url')->orderByDesc('n')->limit(5)->get()
                ->map(fn ($row) => ['label' => '/'.ltrim($row->url, '/'), 'n' => (int) $row->n]),
        ];
    }

    private function projects()
    {
        $clients = auth()->user()->allowed('clients.view');

        return Project::visibleTo(auth()->user())->with('client:id,name')->withProgress()->latest('updated_at')->take(5)->get()->map(fn ($p) => [
            'name' => $p->name, 'client' => $clients ? $p->client?->name : null, 'status' => $p->status, 'label' => Project::STATUSES[$p->status] ?? $p->status,
            'progress' => $p->progress, 'url' => $p->activityUrl(),
        ]);
    }

    private function deadlines()
    {
        $user = auth()->user();
        $edit = $user->allowed('tasks.edit');
        $tasks = Task::visibleTo($user)->with('project:id,name')->where('status', '!=', 'done')->whereNotNull('due_date')->orderBy('due_date')->take(6)->get()
            ->map(fn ($t) => ['id' => $edit ? $t->id : null, 'kind' => 'Task', 'title' => $t->title, 'sub' => $t->project?->name, 'date' => $t->due_date->toDateString(), 'url' => $t->activityUrl()]);
        $projects = Project::visibleTo($user)->whereIn('status', ['planned', 'active', 'on_hold'])->whereNotNull('deadline')->orderBy('deadline')->take(6)->get()
            ->map(fn ($p) => ['id' => null, 'kind' => 'Project', 'title' => $p->name, 'sub' => null, 'date' => $p->deadline->toDateString(), 'url' => $p->activityUrl()]);

        $renewals = Renewal::visibleTo($user)->where('status', 'active')->whereDate('expires_on', '<=', today()->addDays(60))->orderBy('expires_on')->take(6)->get()
            ->map(fn ($r) => ['id' => null, 'kind' => 'Renewal', 'icon' => 'refresh', 'title' => $r->name, 'sub' => config('work.renewal_types')[$r->type].' renewal', 'date' => $r->expires_on->toDateString(), 'url' => $r->activityUrl()]);
        $outside = Engagement::visibleTo($user)->with('vendor:id,name')->whereIn('status', Engagement::RUNNING)->whereNotNull('deadline')->orderBy('deadline')->take(6)->get()
            ->map(fn ($e) => ['id' => null, 'kind' => 'Outsourced', 'icon' => 'handshake', 'title' => $e->title, 'sub' => 'Outsourced to '.$e->vendor->name, 'date' => $e->deadline->toDateString(), 'url' => $e->activityUrl()]);

        $bugs = Bug::visibleTo($user)->with('project:id,name')->whereIn('status', Bug::UNRESOLVED)->whereNotNull('target_date')->orderBy('target_date')->take(6)->get()
            ->map(fn ($b) => ['id' => null, 'kind' => 'Bug', 'icon' => 'bug', 'title' => $b->title, 'sub' => $b->number.', '.($b->project?->name ?? 'our own software'), 'date' => $b->target_date->toDateString(), 'url' => $b->activityUrl()]);
        $releases = Release::visibleTo($user)->with('project:id,name')->whereIn('status', Release::PENDING)->whereNotNull('target_date')->orderBy('target_date')->take(6)->get()
            ->map(fn ($r) => ['id' => null, 'kind' => 'Release', 'icon' => 'rocket', 'title' => $r->project->name.' '.$r->version, 'sub' => 'Release, '.strtolower($r->badge[0]), 'date' => $r->target_date->toDateString(), 'url' => $r->activityUrl()]);

        return $tasks->concat($projects)->concat($renewals)->concat($outside)->concat($bugs)->concat($releases)->sortBy('date')->take(8)->values();
    }

    /** Team, bugs, releases and backups in a few lines. Null when this person sees none of them. */
    private function operations(): ?array
    {
        $user = auth()->user();
        $rows = [];
        if ($user->allowed('monitoring.view')) {
            $rows[] = ['label' => 'Team members online', 'n' => Presence::live()->distinct()->count('user_id'), 'url' => route('admin.monitoring.index', [], false)];
        }
        if ($user->allowed('bugs.view')) {
            $open = fn () => Bug::visibleTo($user)->whereIn('status', Bug::UNRESOLVED);
            $rows[] = ['label' => 'Critical bugs', 'n' => $n = $open()->where('priority', 'critical')->count(), 'bad' => $n > 0, 'url' => route('admin.bugs.index', ['priority' => 'critical'], false)];
            $rows[] = ['label' => 'Unresolved bugs', 'n' => $open()->count(), 'url' => route('admin.bugs.index', [], false)];
        }
        if ($user->allowed('releases.view')) {
            $rows[] = ['label' => 'Releases on the way', 'n' => Release::visibleTo($user)->whereIn('status', Release::PENDING)->count(), 'url' => route('admin.releases.index', [], false)];
        }
        if ($user->allowed('backups.view')) {
            $last = Backup::where('kind', 'database')->where('status', 'success')->latest('started_at')->value('started_at');
            $rows[] = ['label' => 'Last database backup', 'n' => $last ? $last->format('j M, H:i') : 'None yet', 'bad' => (bool) Vault::problems(), 'url' => route('admin.backups.index', [], false)];
        }

        return $rows ?: null;
    }

    private function system(): array
    {
        $checks = [];
        $start = microtime(true);
        try {
            DB::select('select 1');
            $checks[] = ['label' => 'Database', 'ok' => true, 'note' => round((microtime(true) - $start) * 1000, 1).' ms'];
        } catch (\Throwable) {
            $checks[] = ['label' => 'Database', 'ok' => false, 'note' => 'Not reachable'];
        }
        $checks[] = ['label' => 'File storage', 'ok' => $ok = is_writable(Storage::disk('public')->path('')), 'note' => $ok ? 'Writable' : 'Read only: uploads will fail'];
        $checks[] = ['label' => 'Image links', 'ok' => $ok = is_dir(public_path('storage')), 'note' => $ok ? 'Working' : 'Missing storage link'];
        if (function_exists('disk_free_space') && ($free = @disk_free_space(base_path())) && ($total = @disk_total_space(base_path()))) {
            $checks[] = ['label' => 'Disk space', 'ok' => $free / $total > 0.05, 'note' => round($free / 1073741824).' GB free'];
        }
        $checks[] = ['label' => 'Email', 'ok' => $ok = ! in_array(config('mail.default'), ['log', 'array']), 'note' => $ok ? 'Configured' : 'Not set up: enquiries are saved here only'];
        $seen = Cache::get('scheduler-seen');
        $checks[] = ['label' => 'Scheduled jobs', 'ok' => $ok = $seen && $seen > now()->subHour()->timestamp, 'note' => $ok ? 'Last ran '.Carbon::createFromTimestamp($seen, config('app.timezone'))->format('H:i') : ($seen ? 'Stopped: check the cron job' : 'Not running: add the cron job')];
        $problems = Vault::problems();
        $checks[] = ['label' => 'Backups', 'ok' => ! $problems, 'note' => $problems ? $problems[0]['title'] : 'Up to date'];
        $checks[] = ['label' => 'Server', 'ok' => true, 'note' => 'PHP '.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION];

        return $checks;
    }

    /** Things that need attention. The bell counts the ones not seen yet in this browser. */
    public function notifications()
    {
        $user = auth()->user();
        $inbox = $user->allowed('messages.view');
        $amounts = $user->allowed('invoice.sensitive');
        $items = collect();
        if ($user->allowed('approvals.approve')) {
            foreach (Approval::with('requester:id,name')->where('status', 'pending')->where('requested_by', '!=', $user->id)->latest()->take(10)->get() as $a) {
                $items->push(['key' => "approval-$a->id", 'icon' => 'shield', 'tone' => 'warn', 'title' => $a->label, 'sub' => 'Approval asked by '.($a->requester?->name ?? 'a removed account'), 'at' => $a->created_at->toIso8601String(), 'url' => route('admin.approvals.show', $a, false)]);
            }
        }
        foreach (Approval::where('requested_by', $user->id)->whereIn('status', ['approved', 'rejected', 'failed'])->where('decided_at', '>', now()->subDays(7))->latest('decided_at')->take(5)->get() as $a) {
            $items->push(['key' => "decided-$a->id", 'icon' => 'shield', 'tone' => $a->status === 'approved' ? 'info' : 'bad', 'title' => $a->label, 'sub' => Approval::STATUSES[$a->status], 'at' => $a->decided_at->toIso8601String(), 'url' => route('admin.approvals.show', $a, false)]);
        }
        foreach (Task::visibleTo($user)->where('assigned_to', $user->id)->where('status', 'todo')->where(fn ($q) => $q->whereNull('created_by')->orWhere('created_by', '!=', $user->id))->where('updated_at', '>', now()->subDays(7))->latest('updated_at')->take(10)->get() as $t) {
            $items->push(['key' => "assigned-$t->id", 'icon' => 'check-square', 'tone' => 'info', 'title' => $t->title, 'sub' => 'Assigned to you', 'at' => $t->updated_at->toIso8601String(), 'url' => $t->activityUrl()]);
        }
        foreach ($inbox ? Contact::where('is_read', false)->latest()->take(10)->get() : [] as $c) {
            $items->push(['key' => "contact-$c->id", 'icon' => 'mail', 'tone' => 'info', 'title' => 'New message from '.$c->name, 'sub' => Str::limit($c->subject ?: $c->message, 70), 'at' => $c->created_at->toIso8601String(), 'url' => route('admin.contacts.show', $c, false)]);
        }
        foreach ($inbox ? AuditLead::where('is_read', false)->latest()->take(10)->get() : [] as $l) {
            $items->push(['key' => "lead-$l->id", 'icon' => 'search', 'tone' => 'info', 'title' => 'Audit request from '.$l->name, 'sub' => $l->website_url, 'at' => $l->created_at->toIso8601String(), 'url' => route('admin.audit-leads.show', $l, false)]);
        }
        foreach ($this->docs('invoice')->whereIn('status', Document::OPEN)->whereDate('due_date', '<', today())->orderBy('due_date')->take(10)->get() as $d) {
            $items->push(['key' => "overdue-$d->id-".$d->due_date->format('Ymd'), 'icon' => 'receipt', 'tone' => 'bad', 'title' => $d->number.' is overdue', 'sub' => $d->client_name.($amounts ? ', '.$d->currency.' '.number_format($d->balance, 2).' open' : ''), 'at' => $d->due_date->toIso8601String(), 'url' => $d->activityUrl()]);
        }
        foreach (Expense::readableBy($user)->owed()->whereDate('due_date', '<=', today()->addDays(3))->orderBy('due_date')->take(10)->get() as $e) {
            $late = $e->due_date->lt(today());
            $items->push(['key' => "payable-$e->id-".$e->due_date->format('Ymd').($late ? 'l' : ''), 'icon' => 'wallet', 'tone' => $late ? 'bad' : 'warn', 'title' => $e->title, 'sub' => ($late ? 'Payment overdue, ' : 'To pay by '.$e->due_date->format('j M').', ').$e->currency.' '.number_format($e->balance, 2), 'at' => $e->due_date->toIso8601String(), 'url' => $e->activityUrl()]);
        }
        foreach ($user->allowed('budgets.view') ? Budget::with(['account.parent', 'project'])->where(fn ($q) => $q->whereNull('month')->orWhereDate('month', today()->startOfMonth()))->get()->filter(fn ($b) => $b->spent > (float) $b->amount)->take(10) : [] as $b) {
            $items->push(['key' => "budget-$b->id-".(int) $b->amount, 'icon' => 'target', 'tone' => 'bad', 'title' => $b->label.' is over budget', 'sub' => $b->currency.' '.number_format($b->spent, 2).' of '.number_format((float) $b->amount, 2), 'at' => now()->startOfDay()->toIso8601String(), 'url' => route('admin.finance.budgets.index', [], false)]);
        }
        foreach ($user->allowed('compliance.view') ? ComplianceItem::where('status', '!=', 'completed')->whereDate('due_date', '<=', today()->addDays(14))->orderBy('due_date')->take(10)->get() : [] as $c) {
            $items->push(['key' => "compliance-$c->id-".$c->due_date->format('Ymd').($c->is_overdue ? 'l' : ''), 'icon' => 'lock', 'tone' => $c->is_overdue ? 'bad' : 'warn', 'title' => $c->title, 'sub' => ($c->is_overdue ? 'Was due ' : 'Due ').$c->due_date->format('j M Y'), 'at' => $c->due_date->toIso8601String(), 'url' => $c->activityUrl()]);
        }
        // The key holds the date and the reminder step: each step shows as new once, and a renewed service starts over
        foreach (Renewal::visibleTo($user)->where('status', 'active')->whereDate('expires_on', '<=', today()->addDays(60))->orderBy('expires_on')->get()->filter(fn ($r) => $r->reminder)->take(15) as $r) {
            $items->push(['key' => "renewal-$r->id-".$r->expires_on->format('Ymd').'-'.$r->reminder, 'icon' => 'refresh', 'tone' => $r->days < 0 ? 'bad' : 'warn', 'title' => $r->name.($r->days < 0 ? ' has expired' : ' needs renewal'), 'sub' => ($r->days < 0 ? 'Ended ' : 'Ends ').$r->when.', '.$r->expires_on->format('j M Y').($r->auto_renew ? '. Auto-renew is on: check it with the provider' : ''), 'at' => $r->expires_on->copy()->min(now())->toIso8601String(), 'url' => $r->activityUrl()]);
        }
        foreach (Contract::visibleTo($user)->where('status', 'active')->whereNotNull('end_date')->whereDate('end_date', '<=', today()->addDays(30))->orderBy('end_date')->take(10)->get() as $c) {
            $items->push(['key' => "contract-$c->id-".$c->end_date->format('Ymd'), 'icon' => 'refresh', 'tone' => 'warn', 'title' => $c->title.' is ending', 'sub' => 'Maintenance contract ends '.$c->end_date->format('j M Y'), 'at' => now()->startOfDay()->toIso8601String(), 'url' => $c->activityUrl()]);
        }
        foreach (ContractPeriod::with(['contract', 'document'])->whereIn('contract_id', Contract::visibleTo($user)->select('contracts.id'))->whereHas('document', fn ($d) => $d->where('status', 'draft'))->orderBy('due_on')->take(10)->get() as $p) {
            $items->push(['key' => "draft-$p->document_id", 'icon' => 'receipt', 'tone' => 'warn', 'title' => $p->document->number.' is ready to check', 'sub' => $p->contract->title.', '.$p->label, 'at' => $p->document->created_at->toIso8601String(), 'url' => $p->contract->activityUrl()]);
        }
        foreach (Engagement::visibleTo($user)->with('vendor:id,name')->whereIn('status', Engagement::RUNNING)->where(fn ($q) => $q->where('status', 'review')->orWhereDate('deadline', '<=', today()->addDays(3)))->orderBy('deadline')->take(10)->get() as $e) {
            $items->push(['key' => "engagement-$e->id-$e->status-".$e->deadline?->format('Ymd').($e->is_late ? 'l' : ''), 'icon' => 'handshake', 'tone' => $e->is_late ? 'bad' : 'warn', 'title' => $e->title, 'sub' => ($e->status === 'review' ? 'Ready for review, ' : ($e->is_late ? 'Outsourced work is late, ' : 'Outsourced work due '.$e->deadline->format('j M').', ')).$e->vendor->name, 'at' => $e->status === 'review' ? $e->updated_at->toIso8601String() : $e->deadline->copy()->min(now())->toIso8601String(), 'url' => $e->activityUrl()]);
        }
        $this->operationNotes($user, $items);
        $this->knowledgeNotes($user, $items);
        $this->emailNotes($user, $items);
        foreach (Task::visibleTo($user)->where('status', '!=', 'done')->whereDate('due_date', '<=', today())->orderBy('due_date')->take(10)->get() as $t) {
            $late = $t->due_date->lt(today());
            $items->push(['key' => "task-$t->id-".$t->due_date->format('Ymd').($late ? 'l' : ''), 'icon' => 'check-square', 'tone' => $late ? 'bad' : 'warn', 'title' => $t->title, 'sub' => $late ? 'Task overdue' : 'Task due today', 'at' => $t->due_date->toIso8601String(), 'url' => $t->activityUrl()]);
        }
        foreach (Project::visibleTo($user)->whereIn('status', ['planned', 'active'])->whereDate('deadline', '<', today())->take(10)->get() as $p) {
            $items->push(['key' => "project-$p->id-".$p->deadline->format('Ymd'), 'icon' => 'folder', 'tone' => 'bad', 'title' => $p->name, 'sub' => 'Project past its deadline', 'at' => $p->deadline->toIso8601String(), 'url' => $p->activityUrl()]);
        }

        return response()->json(['items' => $items->sortByDesc('at')->values()]);
    }

    /** Emails that wait for a check or did not leave, and a mailbox that stopped working. */
    private function emailNotes(User $user, $items): void
    {
        $add = fn (string $key, string $tone, string $title, string $sub, $at, string $url) => $items->push(['key' => $key, 'icon' => 'mail', 'tone' => $tone, 'title' => $title, 'sub' => $sub, 'at' => $at->toIso8601String(), 'url' => $url]);
        if ($user->allowed('clientmail.view')) {
            foreach (EmailMessage::readableBy($user)->where(fn ($q) => $q->where('status', 'review')->orWhere(fn ($x) => $x->whereIn('status', ['failed', 'bounced'])->where('updated_at', '>', now()->subDays(7))))->latest('id')->take(8)->get() as $m) {
                $review = $m->status === 'review';
                $add("mail-$m->id-$m->status", $review ? 'warn' : 'bad', $m->title ?: $m->type, ($review ? 'Email waits for your check, to ' : 'Email did not arrive, to ').($m->to_name ?: $m->to_email), $review ? $m->created_at : $m->updated_at, $m->activityUrl());
            }
        }
        if ($user->allowed('email.view')) {
            foreach (EmailCampaign::where('status', 'sent')->where('finished_at', '>', now()->subDays(3))->latest('finished_at')->take(3)->get() as $c) {
                $add("campaign-$c->id", 'info', $c->name, 'Campaign finished', $c->finished_at, $c->activityUrl());
            }
        }
        foreach ($user->allowed('email.settings') ? EmailAccount::where('active', true)->get() : [] as $a) {
            if ($a->badge[0] === 'Not working') {
                $add('mailbox-'.$a->id.'-'.$a->last_error_at->format('Ymd'), 'bad', $a->email.' cannot send', Str::limit($a->last_error, 90), $a->last_error_at, route('admin.email.mailboxes.index', [], false));
            }
        }
    }

    /** New instructions for this person's role, and drafts that wait for someone who may make them official. */
    private function knowledgeNotes(User $user, $items): void
    {
        if (! $user->allowed('knowledge.view')) {
            return;
        }
        $library = new Library($user);
        $add = fn (string $key, string $tone, $r, string $sub, $at) => $items->push(['key' => $key, 'icon' => 'book', 'tone' => $tone, 'title' => $r->title, 'sub' => $sub, 'at' => $at->toIso8601String(), 'url' => $r->activityUrl()]);
        foreach ($library->limit(KnowledgeItem::where('kind', 'sop')->where('status', 'official')->where('published_at', '>', now()->subDays(7)))->where(fn ($q) => $q->whereNull('updated_by')->orWhere('updated_by', '!=', $user->id))->where(fn ($q) => $q->where('owner_id', $user->id)->orWhereJsonContains('roles', $user->role_id))->latest('published_at')->take(5)->get() as $r) {
            $add("sop-$r->id-$r->version", 'info', $r, $r->version > 1 ? 'Instructions for you were updated' : 'New instructions for you', $r->published_at);
        }
        foreach ($library->limit(KnowledgeItem::where('status', 'draft'))->where(fn ($q) => $q->whereNull('created_by')->orWhere('created_by', '!=', $user->id))->latest('updated_at')->take(15)->get()->filter(fn ($r) => $library->can('edit', $r))->take(5) as $r) {
            $add("knowledge-draft-$r->id-$r->version", 'warn', $r, 'Draft waiting to become official', $r->updated_at);
        }
    }

    private function operationNotes(User $user, $items): void
    {
        $add = fn (string $key, string $icon, string $tone, string $title, string $sub, $at, string $url) => $items->push(['key' => $key, 'icon' => $icon, 'tone' => $tone, 'title' => $title, 'sub' => $sub, 'at' => $at->toIso8601String(), 'url' => $url]);
        $bugs = fn () => Bug::visibleTo($user)->latest('updated_at')->take(10);
        $told = [];
        foreach ($bugs()->where('assigned_to', $user->id)->whereIn('status', ['assigned', 'reopened'])->where(fn ($q) => $q->where('assigned_by', '!=', $user->id)->orWhere('status', 'reopened'))->get() as $b) {
            $told[] = $b->id;
            $add("bug-mine-$b->id-".($b->reopened.'-'.$b->assigned_at?->timestamp), 'bug', $b->priority === 'critical' ? 'bad' : 'info', $b->title, $b->number.($b->status === 'reopened' ? ' was reopened' : ' is assigned to you'), $b->status === 'reopened' ? $b->updated_at : $b->assigned_at, $b->activityUrl());
        }
        if ($user->allowed('bugs.assign')) {
            foreach ($bugs()->whereNotIn('id', $told)->where('priority', 'critical')->whereIn('status', Bug::UNRESOLVED)->get() as $b) {
                $told[] = $b->id;
                $add("bug-critical-$b->id-$b->reopened", 'bug', 'bad', $b->title, 'Critical bug, '.strtolower($b->badge[0]), $b->created_at, $b->activityUrl());
            }
        }
        foreach ($bugs()->where('reporter_id', $user->id)->where('status', 'resolved')->where('resolved_by', '!=', $user->id)->where('resolved_at', '>', now()->subDays(7))->get() as $b) {
            $add("bug-done-$b->id-$b->reopened", 'bug', 'info', $b->title, 'The bug you reported is resolved. Check it and close it', $b->resolved_at, $b->activityUrl());
        }
        foreach ($bugs()->whereNotIn('id', $told)->whereIn('status', Bug::UNRESOLVED)->whereDate('target_date', '<', today())->when(! $user->allowed('bugs.assign'), fn ($q) => $q->where('assigned_to', $user->id))->get() as $b) {
            $add("bug-late-$b->id-".$b->target_date->format('Ymd'), 'bug', 'bad', $b->title, 'Bug past its target date', $b->target_date, $b->activityUrl());
        }
        foreach (Release::visibleTo($user)->with('project:id,name')->where(fn ($q) => $q->where('status', 'ready_testing')->orWhere(fn ($w) => $w->whereIn('status', ['failed', 'rolled_back'])->where('updated_at', '>', now()->subDays(14)))->orWhere(fn ($w) => $w->whereIn('status', Release::PENDING)->whereDate('target_date', '<=', today()->addDays(3))))->latest('updated_at')->take(10)->get() as $r) {
            $bad = in_array($r->status, ['failed', 'rolled_back']);
            $soon = ! $bad && $r->target_date?->lte(today()->addDays(3));
            $add("release-$r->id-$r->status-".($soon ? $r->target_date->format('Ymd').($r->is_late ? 'l' : '') : ''), 'rocket', $bad || $r->is_late ? 'bad' : 'warn', $r->project->name.' '.$r->version, $r->is_late ? 'Release past its target date' : ($soon ? 'Release due '.$r->target_date->format('j M').', ' : 'Release: ').strtolower($r->badge[0]), $r->updated_at, $r->activityUrl());
        }
        if ($user->allowed('backups.view')) {
            foreach (Vault::problems() as $p) {
                $add($p['key'], 'database', 'bad', $p['title'], $p['sub'], $p['at'], $p['url']);
            }
            foreach (BackupRestore::with('backup')->where('status', 'approved')->where('approved_at', '>', now()->subDay())->get() as $r) {
                $add("restore-$r->id", 'database', 'warn', 'Restoration of '.$r->backup->number.' is authorised', 'It can be run until '.$r->approved_at->addDay()->format('j M, H:i'), $r->approved_at, route('admin.backups.show', $r->backup_id, false));
            }
        }
        if ($user->allowed('access.view')) {
            foreach (User::where('status', 'active')->whereBetween('access_expires_at', [now(), now()->addDays(3)])->take(10)->get() as $u) {
                $add("access-$u->id-".$u->access_expires_at->timestamp, 'shield', 'warn', 'Access of '.$u->name.' is ending', 'Ends '.$u->access_expires_at->format('j M Y, H:i'), now()->startOfDay(), route('admin.access.users.show', $u, false));
            }
            foreach (AccessGrant::active()->with(['user:id,name', 'subject'])->whereBetween('expires_at', [now(), now()->addDays(3)])->take(10)->get() as $g) {
                $add("grant-$g->id-".$g->expires_at->timestamp, 'shield', 'warn', 'Extra access of '.($g->user?->name ?? 'a person').' is ending', $g->label.', '.$g->expires_at->format('j M, H:i'), now()->startOfDay(), route('admin.access.users.show', $g->user_id, false));
            }
            // The same address refused again and again within a day
            foreach (AuditLog::where('action', 'login_failed')->where('created_at', '>', now()->subDay())->selectRaw('subject_label, count(*) as n, max(created_at) as last')->groupBy('subject_label')->havingRaw('count(*) >= 5')->limit(5)->get() as $l) {
                $add('login-'.md5($l->subject_label).'-'.today()->format('Ymd'), 'alert', 'bad', 'Many failed sign-ins', $l->n.' wrong passwords for '.$l->subject_label, Carbon::parse($l->last), $user->allowed('audit.view') ? route('admin.audit.index', ['action' => 'login_failed'], false) : route('admin.access.users.index', [], false));
            }
        }
    }

    public function search(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['results' => []]);
        }
        $like = '%'.addcslashes($q, '%_\\').'%';
        $results = collect();
        $add = function (string $type, string $icon, $query, array $columns, callable $map) use ($like, $results) {
            if (! $query) {
                return;
            }
            $query->where(fn ($w) => collect($columns)->each(fn ($c) => $w->orWhere($c, 'like', $like)))->limit(4)->get()
                ->each(fn ($row) => $results->push(['type' => $type, 'icon' => $icon] + $map($row)));
        };
        $user = $request->user();
        $see = fn (string $section, string $model) => $user->allowed("$section.view") ? $model::query() : null;
        $add('Client', 'users', Client::visibleTo($user), $user->allowed('clients.sensitive') ? ['name', 'company', 'email', 'phone'] : ['name', 'company'], fn ($r) => ['label' => $r->name, 'url' => $r->activityUrl()]);
        $add('Document', 'receipt', Document::visibleInAnyType($user), ['number', 'client_name', 'title'], fn ($r) => ['label' => trim($r->number.' '.$r->client_name), 'url' => $r->activityUrl()]);
        $add('Project', 'folder', Project::visibleTo($user), ['name'], fn ($r) => ['label' => $r->name, 'url' => $r->activityUrl()]);
        $add('Task', 'check-square', Task::visibleTo($user), ['title'], fn ($r) => ['label' => $r->title, 'url' => $r->activityUrl()]);
        if (preg_match('/^(bug|rel)-0*(\d+)$/i', $q, $m) && $hit = (strtolower($m[1]) === 'bug' ? Bug::class : Release::class)::visibleTo($user)->find((int) $m[2])) {
            $results->push(['type' => $hit instanceof Bug ? 'Bug' : 'Release', 'icon' => $hit instanceof Bug ? 'bug' : 'rocket', 'label' => $hit->number.' '.($hit->title ?? $hit->version), 'url' => $hit->activityUrl()]);
        }
        $add('Bug', 'bug', Bug::visibleTo($user), ['title'], fn ($r) => ['label' => $r->number.' '.$r->title, 'url' => $r->activityUrl()]);
        $add('Release', 'rocket', Release::visibleTo($user)->with('project:id,name'), ['version', 'name'], fn ($r) => ['label' => $r->project->name.' '.$r->version, 'url' => $r->activityUrl()]);
        $add('Knowledge Base', 'book', KnowledgeItem::visibleTo($user)->where('status', '!=', 'archived')->orderByRaw("case when title like ? then 0 else 1 end", [$like]), ['title', 'description', 'tags', 'body'], fn ($r) => ['label' => $r->title, 'url' => $r->activityUrl()]);
        $add('Campaign', 'megaphone', $see('email', EmailCampaign::class), ['name', 'subject'], fn ($r) => ['label' => $r->name, 'url' => $r->activityUrl()]);
        $add('Email template', 'layers', $user->allowed('email.edit') ? EmailTemplate::query() : null, ['name', 'subject'], fn ($r) => ['label' => $r->name, 'url' => $r->activityUrl()]);
        $add('Email contact', 'users', $user->allowed('email.view') && $user->allowed('email.edit') ? EmailContact::query() : null, ['name', 'email', 'company'], fn ($r) => ['label' => $r->name ?: $r->email, 'url' => $r->activityUrl()]);
        $add('Client email', 'mail', $user->allowed('clientmail.view') ? EmailMessage::readableBy($user)->latest('id') : null, ['title', 'to_name', 'to_email'], fn ($r) => ['label' => trim($r->title.', '.$r->to_name, ', '), 'url' => $r->activityUrl()]);
        $add('Expense', 'wallet', Expense::readableBy($user), ['title', 'reference'], fn ($r) => ['label' => $r->number.' '.$r->title, 'url' => $r->activityUrl()]);
        $add('Vendor', 'handshake', $user->allowed('vendors.edit') ? Vendor::query() : null, ['name', 'business_name', 'email'], fn ($r) => ['label' => $r->name, 'url' => $r->activityUrl()]);
        $add('Maintenance', 'server', Contract::visibleTo($user), ['title', 'website'], fn ($r) => ['label' => $r->title, 'url' => $r->activityUrl()]);
        $add('Renewal', 'refresh', Renewal::visibleTo($user), ['name'], fn ($r) => ['label' => $r->name, 'url' => $r->activityUrl()]);
        $add('Outsourced work', 'handshake', Engagement::visibleTo($user), ['title'], fn ($r) => ['label' => $r->title, 'url' => $r->activityUrl()]);
        $add('Payment', 'dollar', $see('income', Payment::class)?->with('client:id,name')->where('kind', '!=', 'out'), ['reference', 'notes'], fn ($r) => ['label' => trim($r->number.' '.$r->client?->name), 'url' => route('admin.finance.income.show', $r, false)]);
        $add('Legal and tax', 'lock', $see('compliance', ComplianceItem::class), ['title', 'reference', 'authority'], fn ($r) => ['label' => $r->title, 'url' => $r->activityUrl()]);
        $add('Message', 'mail', $see('messages', Contact::class), ['name', 'email', 'subject'], fn ($r) => ['label' => trim($r->name.' '.$r->subject), 'url' => route('admin.contacts.show', $r, false)]);
        $add('Service', 'layers', $see('pages', Service::class), ['title'], fn ($r) => ['label' => $r->title, 'url' => route('admin.services.edit', $r, false)]);
        $add('Blog post', 'pen', $see('blog', BlogPost::class), ['title'], fn ($r) => ['label' => $r->title, 'url' => route('admin.blog.edit', $r, false)]);
        $add('Portfolio', 'palette', $see('portfolio', Portfolio::class), ['title'], fn ($r) => ['label' => $r->title, 'url' => route('admin.portfolio.edit', $r, false)]);
        $add('Page', 'file', $see('pages', Page::class), ['title'], fn ($r) => ['label' => $r->title, 'url' => route('admin.pages.edit', $r, false)]);
        $add('Team', 'user', $see('people', TeamMember::class), ['name'], fn ($r) => ['label' => $r->name, 'url' => route('admin.team.edit', $r, false)]);

        return response()->json(['results' => $results->take(20)->values()]);
    }
}
