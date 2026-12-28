<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\AuditLead;
use App\Models\Backup;
use App\Models\BlogPost;
use App\Models\Bug;
use App\Models\Career;
use App\Models\Client;
use App\Models\ComplianceItem;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Document;
use App\Models\EmailCampaign;
use App\Models\EmailContact;
use App\Models\EmailMessage;
use App\Models\EmailTemplate;
use App\Models\Engagement;
use App\Models\Expense;
use App\Models\Notice;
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
use App\Support\Health;
use App\Support\Notices;
use App\Support\Vault;
use Carbon\Carbon;
use Illuminate\Http\Request;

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
            'unread'          => $user->allowed('messages.view') ? Contact::genuine()->where('is_read', false)->count() : 0,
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
                'enquiries' => Contact::genuine()->whereBetween('created_at', [$a, $b])->count() + AuditLead::genuine()->whereBetween('created_at', [$a, $b])->count()];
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
        return Health::checks();
    }

    /** The bell. Read and archived are kept per person, so they are the same on every device. */
    public function notifications()
    {
        $user = auth()->user();
        Notices::sync($user);
        Notices::lend();
        $open = Notice::where('user_id', $user->id)->where('bell', true)->whereNull('closed_at')->whereNull('archived_at');

        return response()->json([
            'unread' => (clone $open)->whereNull('read_at')->count(),
            'last'   => (int) (clone $open)->max('id'),
            'items'  => $open->orderByRaw('case when read_at is null then 0 else 1 end')->orderByDesc('at')->orderByDesc('id')->limit(40)->get()
                ->map(fn ($n) => ['id' => $n->id, 'key' => $n->key, 'icon' => $n->icon, 'tone' => $n->tone, 'title' => $n->title, 'sub' => $n->sub, 'at' => $n->at?->min(now())->toIso8601String(), 'url' => $n->url, 'read' => (bool) $n->read_at]),
        ]);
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
        $add('Message', 'mail', $see('messages', Contact::class)?->where('is_spam', false), ['name', 'email', 'subject'], fn ($r) => ['label' => trim($r->name.' '.$r->subject), 'url' => route('admin.contacts.show', $r, false)]);
        $add('Service', 'layers', $see('pages', Service::class), ['title'], fn ($r) => ['label' => $r->title, 'url' => route('admin.services.edit', $r, false)]);
        $add('Blog post', 'pen', $see('blog', BlogPost::class), ['title'], fn ($r) => ['label' => $r->title, 'url' => route('admin.blog.edit', $r, false)]);
        $add('Portfolio', 'palette', $see('portfolio', Portfolio::class), ['title'], fn ($r) => ['label' => $r->title, 'url' => route('admin.portfolio.edit', $r, false)]);
        $add('Page', 'file', $see('pages', Page::class), ['title'], fn ($r) => ['label' => $r->title, 'url' => route('admin.pages.edit', $r, false)]);
        $add('Team', 'user', $see('people', TeamMember::class), ['name'], fn ($r) => ['label' => $r->name, 'url' => route('admin.team.edit', $r, false)]);

        return response()->json(['results' => $results->take(20)->values()]);
    }
}
