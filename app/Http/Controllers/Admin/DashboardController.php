<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Approval;
use App\Models\AuditLead;
use App\Models\BlogPost;
use App\Models\Career;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Document;
use App\Models\Page;
use App\Models\PageView;
use App\Models\Portfolio;
use App\Models\Project;
use App\Models\Service;
use App\Models\Task;
use App\Models\TeamMember;
use Carbon\Carbon;
use Illuminate\Http\Request;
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
            'unpaid'          => (int) (($invoices['unpaid'] ?? 0) + ($invoices['pending'] ?? 0)),
            'quotations'      => $this->docs('quotation')->count(),
            'open_quotations' => $this->docs('quotation')->whereIn('status', ['draft', 'sent'])->count(),
            'unread'          => $user->allowed('messages.view') ? Contact::where('is_read', false)->count() : 0,
        ];
    }

    /** Currencies are never added together, so each one gets its own figures. */
    private function money(Carbon $start, Carbon $end): array
    {
        $invoices = $this->docs('invoice')->where('status', '!=', 'draft')->get(['status', 'currency', 'total', 'paid_at', 'due_date']);
        $months = collect(range(11, 0))->map(fn ($i) => now()->startOfMonth()->subMonthsNoOverflow($i));

        return $invoices->groupBy('currency')->sortByDesc(fn ($group) => $group->count())->map(function ($group, $currency) use ($start, $end, $months) {
            $paid = $group->where('status', 'paid');
            $open = $group->whereIn('status', ['pending', 'unpaid']);

            return [
                'currency'    => $currency,
                'revenue'     => round((float) $paid->sum('total'), 2),
                'paid'        => round((float) $paid->filter(fn ($d) => $d->paid_at?->between($start, $end))->sum('total'), 2),
                'outstanding' => round((float) $open->sum('total'), 2),
                'overdue'     => round((float) $open->filter(fn ($d) => $d->due_date?->lt(today()))->sum('total'), 2),
                'months'      => $months->map(fn ($m) => [
                    'label' => $m->format('M'), 'full' => $m->format('F Y'),
                    'value' => round((float) $paid->filter(fn ($d) => $d->paid_at?->isSameMonth($m))->sum('total'), 2),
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

        return $tasks->concat($projects)->sortBy('date')->take(6)->values();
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
        foreach ($this->docs('invoice')->whereIn('status', ['pending', 'unpaid'])->whereDate('due_date', '<', today())->orderBy('due_date')->take(10)->get() as $d) {
            $items->push(['key' => "overdue-$d->id-".$d->due_date->format('Ymd'), 'icon' => 'receipt', 'tone' => 'bad', 'title' => $d->number.' is overdue', 'sub' => $d->client_name.($amounts ? ', '.$d->currency.' '.number_format((float) $d->total, 2) : ''), 'at' => $d->due_date->toIso8601String(), 'url' => $d->activityUrl()]);
        }
        foreach (Task::visibleTo($user)->where('status', '!=', 'done')->whereDate('due_date', '<=', today())->orderBy('due_date')->take(10)->get() as $t) {
            $late = $t->due_date->lt(today());
            $items->push(['key' => "task-$t->id-".$t->due_date->format('Ymd').($late ? 'l' : ''), 'icon' => 'check-square', 'tone' => $late ? 'bad' : 'warn', 'title' => $t->title, 'sub' => $late ? 'Task overdue' : 'Task due today', 'at' => $t->due_date->toIso8601String(), 'url' => $t->activityUrl()]);
        }
        foreach (Project::visibleTo($user)->whereIn('status', ['planned', 'active'])->whereDate('deadline', '<', today())->take(10)->get() as $p) {
            $items->push(['key' => "project-$p->id-".$p->deadline->format('Ymd'), 'icon' => 'folder', 'tone' => 'bad', 'title' => $p->name, 'sub' => 'Project past its deadline', 'at' => $p->deadline->toIso8601String(), 'url' => $p->activityUrl()]);
        }

        return response()->json(['items' => $items->sortByDesc('at')->values()]);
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
        $add('Message', 'mail', $see('messages', Contact::class), ['name', 'email', 'subject'], fn ($r) => ['label' => trim($r->name.' '.$r->subject), 'url' => route('admin.contacts.show', $r, false)]);
        $add('Service', 'layers', $see('pages', Service::class), ['title'], fn ($r) => ['label' => $r->title, 'url' => route('admin.services.edit', $r, false)]);
        $add('Blog post', 'pen', $see('blog', BlogPost::class), ['title'], fn ($r) => ['label' => $r->title, 'url' => route('admin.blog.edit', $r, false)]);
        $add('Portfolio', 'palette', $see('portfolio', Portfolio::class), ['title'], fn ($r) => ['label' => $r->title, 'url' => route('admin.portfolio.edit', $r, false)]);
        $add('Page', 'file', $see('pages', Page::class), ['title'], fn ($r) => ['label' => $r->title, 'url' => route('admin.pages.edit', $r, false)]);
        $add('Team', 'user', $see('people', TeamMember::class), ['name'], fn ($r) => ['label' => $r->name, 'url' => route('admin.team.edit', $r, false)]);

        return response()->json(['results' => $results->take(20)->values()]);
    }
}
