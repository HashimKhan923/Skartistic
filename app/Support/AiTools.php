<?php

namespace App\Support;

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\Finance\ReportController;
use App\Models\AiChat;
use App\Models\AiDraft;
use App\Models\Backup;
use App\Models\Bug;
use App\Models\Client;
use App\Models\ComplianceItem;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Document;
use App\Models\EmailCampaign;
use App\Models\Engagement;
use App\Models\Expense;
use App\Models\KnowledgeItem;
use App\Models\Payment;
use App\Models\Presence;
use App\Models\Project;
use App\Models\Release;
use App\Models\Renewal;
use App\Models\Task;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * What the assistant can do, for one person. Everything here only reads, inside that person's own permissions, or
 * prepares a draft. There is no way to pay, send, delete, deploy, restore or change access. Email addresses, phone
 * numbers, postal addresses and bank details are never handed over.
 */
class AiTools
{
    private const MANY = 30;

    /** @var array<int, array{label: string, url: ?string}> records used for this question */
    public array $used = [];

    public function __construct(private User $user) {}

    /* ── The kinds of records ── */

    /** @return array<string, array<string, mixed>> kind => query, search columns, date column, open and closed states, row, details */
    private function kinds(): array
    {
        $u = $this->user;
        $can = fn (string $a) => $u->allowed($a);
        $who = $can('clients.view');
        $day = fn (?Carbon $d) => $d?->format('Y-m-d');
        $money = fn (bool $ok, $n, ?string $c) => $ok ? ($n === null ? null : number_format((float) $n, 2, '.', '').' '.$c) : 'hidden, no permission';
        $doc = fn (string $type) => ['q' => Document::where('type', $type)->visibleTo($u, $type), 'find' => ['number', 'title', 'client_name'], 'date' => 'due_date', 'made' => 'issue_date',
            'open' => fn ($q) => $q->whereIn('status', config("documents.types.$type.open")), 'closed' => fn ($q) => $q->whereNotIn('status', config("documents.types.$type.open")), 'status' => 'status', 'sum' => $can("$type.sensitive") ? 'total' : null,
            'row' => fn ($d) => ['number' => $d->number, 'title' => $d->title, 'client' => $d->client_name, 'status' => config("documents.types.$type.statuses")[$d->status] ?? $d->status, 'overdue' => $type === 'invoice' ? $d->is_overdue : null, 'issued' => $day($d->issue_date), $type === 'invoice' ? 'due' : 'valid_until' => $day($d->due_date),
                'total' => $money($can("$type.sensitive"), $d->total, $d->currency)] + ($type === 'invoice' ? ['received' => $money($can("$type.sensitive"), $d->received, $d->currency), 'still_owed' => $money($can("$type.sensitive"), in_array($d->status, Document::OPEN) ? $d->balance : 0, $d->currency)] : []),
            'more' => fn ($d) => $can("$type.sensitive") ? ['items' => collect($d->data['items'] ?? [])->map(fn ($i) => array_intersect_key($i, array_flip(['name', 'details', 'qty', 'price'])))->all(), 'sections' => $d->data['sections'] ?? [], 'notes' => $d->data['notes'] ?? null] : []];
        $all = [
            'client' => ['q' => Client::visibleTo($u), 'find' => ['name', 'company'], 'made' => 'created_at',
                'row' => fn ($c) => ['name' => $c->name, 'company' => $c->company, 'projects' => Project::visibleTo($u)->where('client_id', $c->id)->count(), 'since' => $day($c->created_at)],
                'more' => fn ($c) => ['notes' => $can('clients.sensitive') ? $c->notes : null, 'project_list' => Project::visibleTo($u)->where('client_id', $c->id)->limit(20)->get()->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'status' => $p->status])->all(),
                    'open_invoices' => $can('invoice.sensitive') ? Document::where('type', 'invoice')->visibleTo($u, 'invoice')->where('client_id', $c->id)->whereIn('status', Document::OPEN)->get()->map(fn ($d) => $d->number.': '.$d->balance.' '.$d->currency.' still owed')->all() : null]],
            'project' => ['q' => Project::visibleTo($u)->withProgress()->with(['client:id,name', 'members:id,name']), 'find' => ['name', 'description'], 'date' => 'deadline', 'made' => 'created_at', 'status' => 'status', 'client' => true,
                'open' => fn ($q) => $q->where('status', '!=', 'completed'), 'closed' => fn ($q) => $q->where('status', 'completed'), 'mine' => fn ($q) => $q->whereHas('members', fn ($m) => $m->whereKey($u->id)),
                'row' => fn ($p) => ['name' => $p->name, 'client' => $who ? $p->client?->name : null, 'status' => Project::STATUSES[$p->status], 'progress_percent' => $p->progress, 'tasks_done' => "$p->done_count of $p->tasks_count", 'deadline' => $day($p->deadline), 'overdue' => $p->status !== 'completed' && (bool) $p->deadline?->lt(today()), 'team' => $p->members->pluck('name')->all()],
                'more' => fn ($p) => ['description' => $p->description, 'started' => $day($p->start_date), 'contract_value' => $money($can('finance.view'), $p->contract_value, $p->contract_currency),
                    'open_tasks' => Task::visibleTo($u)->where('project_id', $p->id)->where('status', '!=', 'done')->with('assignee:id,name')->orderByRaw('due_date is null')->orderBy('due_date')->limit(25)->get()->map(fn ($t) => ['id' => $t->id, 'title' => $t->title, 'status' => $t->status, 'due' => $day($t->due_date), 'person' => $t->assignee?->name])->all(),
                    'open_bugs' => Bug::visibleTo($u)->where('project_id', $p->id)->whereIn('status', Bug::UNRESOLVED)->count(), 'releases_on_the_way' => Release::visibleTo($u)->where('project_id', $p->id)->whereIn('status', Release::PENDING)->pluck('version')->all()]],
            'task' => ['q' => Task::visibleTo($u)->with(['project:id,name', 'assignee:id,name']), 'find' => ['title', 'notes'], 'date' => 'due_date', 'made' => 'created_at', 'status' => 'status', 'project' => true,
                'open' => fn ($q) => $q->where('status', '!=', 'done'), 'closed' => fn ($q) => $q->where('status', 'done'), 'mine' => fn ($q) => $q->where('assigned_to', $u->id),
                'row' => fn ($t) => ['title' => $t->title, 'project' => $t->project?->name, 'status' => Task::STATUSES[$t->status], 'priority' => $t->priority, 'due' => $day($t->due_date), 'overdue' => $t->status !== 'done' && (bool) $t->due_date?->lt(today()), 'person' => $t->assignee?->name ?? 'nobody', 'finished' => $day($t->completed_at)],
                'more' => fn ($t) => ['notes' => $t->notes]],
            'invoice' => $doc('invoice') + ['client' => true, 'project' => true], 'proposal' => $doc('proposal') + ['client' => true, 'project' => true], 'quotation' => $doc('quotation') + ['client' => true, 'project' => true],
            'maintenance_contract' => ['q' => Contract::visibleTo($u)->with(['client:id,name', 'periods.document']), 'find' => ['title', 'website'], 'date' => 'end_date', 'made' => 'start_date', 'status' => 'status', 'client' => true, 'project' => true,
                'open' => fn ($q) => $q->where('status', 'active'), 'closed' => fn ($q) => $q->where('status', 'ended'),
                'row' => fn ($c) => ['title' => $c->title, 'client' => $who ? $c->client?->name : null, 'website' => $c->website, 'status' => $c->badge[0], 'payment' => $c->payment[0], 'amount' => $money($can('contracts.sensitive'), $c->amount, $c->currency), 'billed' => $c->cycle, 'started' => $day($c->start_date), 'ends' => $day($c->end_date)],
                'more' => fn ($c) => ['scope' => $c->scope, 'notes' => $c->notes]],
            'renewal' => ['q' => Renewal::visibleTo($u)->with('client:id,name'), 'find' => ['name'], 'date' => 'expires_on', 'made' => 'created_at', 'status' => 'status', 'client' => true, 'project' => true,
                'open' => fn ($q) => $q->where('status', 'active'), 'closed' => fn ($q) => $q->where('status', '!=', 'active'),
                'row' => fn ($r) => ['name' => $r->name, 'type' => $r->type, 'client' => $who ? $r->client?->name : null, 'status' => $r->badge[0], 'expires' => $day($r->expires_on), 'when' => $r->when, 'renews_by_itself' => $r->auto_renew, 'cost' => $money($can('renewals.sensitive'), $r->cost, $r->currency), 'paid_by' => $r->paid_by],
                'more' => fn ($r) => ['notes' => $r->notes]],
            'outsourced_work' => ['q' => Engagement::visibleTo($u)->with(['project:id,name', 'vendor:id,name']), 'find' => ['title', 'scope'], 'date' => 'deadline', 'made' => 'created_at', 'status' => 'status', 'project' => true,
                'open' => fn ($q) => $q->whereIn('status', ['planned', ...Engagement::RUNNING]), 'closed' => fn ($q) => $q->whereNotIn('status', ['planned', ...Engagement::RUNNING]),
                'row' => fn ($e) => ['title' => $e->title, 'project' => $e->project?->name, 'done_by' => $e->vendor?->name, 'status' => $e->badge[0], 'progress_percent' => $e->progress, 'deadline' => $day($e->deadline), 'overdue' => $e->is_late, 'agreed_cost' => $money($can('engagements.sensitive'), $e->agreed_cost, $e->currency)],
                'more' => fn ($e) => ['scope' => $e->scope, 'deliverables' => $e->deliverables->map(fn ($d) => $d->title.($d->done_at ? ' (delivered)' : ' (open)'))->all()]],
            'vendor' => ['q' => $can('vendors.view') ? Vendor::query() : null, 'find' => ['name', 'business_name', 'services'], 'made' => 'created_at', 'status' => 'status',
                'row' => fn ($v) => ['name' => $v->name, 'business' => $v->business_name, 'type' => $v->type, 'services' => Str::limit((string) $v->services, 200), 'status' => $v->status], 'more' => fn ($v) => ['services' => $v->services, 'agreement' => $v->agreement]],
            'bug' => ['q' => Bug::visibleTo($u)->with(['project:id,name', 'assignee:id,name']), 'find' => ['title', 'description'], 'date' => 'target_date', 'made' => 'reported_on', 'status' => 'status', 'project' => true,
                'open' => fn ($q) => $q->whereIn('status', Bug::UNRESOLVED), 'closed' => fn ($q) => $q->whereNotIn('status', Bug::UNRESOLVED), 'mine' => fn ($q) => $q->where('assigned_to', $u->id),
                'row' => fn ($b) => ['number' => $b->number, 'title' => $b->title, 'project' => $b->project?->name, 'type' => $b->type, 'status' => $b->badge[0], 'priority' => $b->priority, 'severity' => $b->severity, 'reported' => $day($b->reported_on), 'target' => $day($b->target_date), 'overdue' => $b->is_late, 'person' => $b->assignee?->name ?? 'nobody'],
                'more' => fn ($b) => ['description' => $b->description, 'steps' => $b->steps, 'affected_version' => $b->affected_version, 'fixed_version' => $b->fixed_version]],
            'release' => ['q' => Release::visibleTo($u)->with(['project:id,name', 'developer:id,name']), 'find' => ['version', 'name'], 'date' => 'target_date', 'made' => 'created_at', 'status' => 'status', 'project' => true,
                'open' => fn ($q) => $q->whereIn('status', Release::PENDING), 'closed' => fn ($q) => $q->whereNotIn('status', Release::PENDING), 'mine' => fn ($q) => $q->where('developer_id', $u->id),
                'row' => fn ($r) => ['number' => $r->number, 'project' => $r->project?->name, 'version' => $r->version, 'name' => $r->name, 'status' => $r->badge[0], 'target' => $day($r->target_date), 'overdue' => $r->is_late, 'released' => $day($r->released_at), 'developer' => $r->developer?->name],
                'more' => fn ($r) => ['description' => $r->description, 'notes' => $r->notes]],
            'expense' => $this->cost('expense', 'expenses.view'), 'team_payment' => $this->cost('team', 'teampay.view'),
            'client_payment' => ['q' => $can('income.view') ? Payment::whereIn('kind', ['receipt', 'refund'])->whereNull('voided_at')->with('client:id,name') : null, 'find' => ['reference', 'notes'], 'made' => 'date', 'client' => true, 'sum' => 'amount',
                'row' => fn ($p) => ['number' => $p->number, 'kind' => $p->kind === 'refund' ? 'refund to the client' : 'received', 'client' => $p->client?->name, 'date' => $day($p->date), 'amount' => $money(true, $p->amount, $p->currency)], 'url' => fn ($p) => route('admin.finance.income.show', $p, false)],
            'legal_or_tax_item' => ['q' => $can('compliance.view') ? ComplianceItem::with('responsible:id,name') : null, 'find' => ['title', 'authority'], 'date' => 'due_date', 'made' => 'created_at', 'status' => 'status',
                'open' => fn ($q) => $q->where('status', '!=', 'completed'), 'closed' => fn ($q) => $q->where('status', 'completed'),
                'row' => fn ($c) => ['title' => $c->title, 'category' => $c->category, 'authority' => $c->authority, 'status' => $c->badge[0], 'due' => $day($c->due_date), 'overdue' => $c->is_overdue, 'amount' => $money(true, $c->amount, $c->currency), 'person' => $c->responsible?->name], 'more' => fn ($c) => ['notes' => $c->notes]],
            'website_message' => ['q' => $can('messages.view') ? Contact::genuine() : null, 'find' => ['name', 'subject', 'message'], 'made' => 'created_at',
                'open' => fn ($q) => $q->where('is_read', false), 'closed' => fn ($q) => $q->where('is_read', true),
                'row' => fn ($m) => ['name' => $m->name, 'subject' => $m->subject, 'service' => $m->service, 'budget' => $m->budget, 'received' => $day($m->created_at), 'read' => (bool) $m->is_read, 'text' => Str::limit((string) $m->message, 200)], 'more' => fn ($m) => ['text' => $m->message]],
            'email_campaign' => ['q' => $can('email.view') ? EmailCampaign::query() : null, 'find' => ['name', 'subject'], 'made' => 'created_at', 'status' => 'status',
                'row' => fn ($c) => ['name' => $c->name, 'subject' => $c->subject, 'status' => $c->badge[0], 'planned_for' => $day($c->scheduled_at), 'finished' => $day($c->finished_at)]],
            'backup' => ['q' => $can('backups.view') ? Backup::query() : null, 'find' => ['kind'], 'made' => 'started_at', 'status' => 'status',
                'row' => fn ($b) => ['number' => $b->number, 'what' => config('ops.backup_kinds')[$b->kind] ?? $b->kind, 'result' => $b->badge[0], 'made' => $b->started_at->format('Y-m-d H:i'), 'opened_and_checked' => (bool) $b->verified, 'copy_in_the_cloud' => (bool) $b->offsite_key], 'url' => fn ($b) => route('admin.backups.show', $b, false)],
        ];
        $needs = ['client' => 'clients', 'project' => 'projects', 'task' => 'tasks', 'maintenance_contract' => 'contracts', 'renewal' => 'renewals', 'outsourced_work' => 'engagements', 'bug' => 'bugs', 'release' => 'releases', 'invoice' => 'invoice', 'proposal' => 'proposal', 'quotation' => 'quotation'];

        return array_filter($all, fn ($k, $name) => $k['q'] && (! isset($needs[$name]) || $can($needs[$name].'.view')), ARRAY_FILTER_USE_BOTH);
    }

    private function cost(string $kind, string $needs): array
    {
        $day = fn (?Carbon $d) => $d?->format('Y-m-d');

        return ['q' => $this->user->allowed($needs) ? Expense::where('kind', $kind)->where('state', '!=', 'void')->with(['vendor:id,name', 'user:id,name', 'project:id,name', 'account.parent']) : null, 'find' => ['title', 'reference'], 'date' => 'due_date', 'made' => 'date', 'project' => true, 'sum' => 'amount - deduction',
            'open' => fn ($q) => $q->owed(), 'closed' => fn ($q) => $q->where('state', 'confirmed')->whereRaw('amount - deduction - paid <= 0.004'),
            'row' => fn ($e) => ['number' => $e->number, 'title' => $e->title, 'category' => $e->account?->label, 'paid_to' => $e->payee, 'project' => $e->project?->name, 'status' => $e->status[0], 'date' => $day($e->date), 'due' => $day($e->due_date), 'amount' => $e->payable.' '.$e->currency, 'still_owed' => $e->balance.' '.$e->currency]];
    }

    /* ── What the AI service is told about them ── */

    /** The same person gets the same list every time, or a running conversation would break. */
    public function list(): array
    {
        $can = fn (string $a) => $this->user->allowed($a);
        $date = ['type' => 'string', 'description' => 'YYYY-MM-DD'];
        $id = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $tool = fn (string $name, string $text, array $props, array $needed = []) => ['name' => $name, 'description' => $text, 'input_schema' => ['type' => 'object', 'properties' => $props ?: (object) [], 'required' => $needed]];
        $kinds = array_keys($this->kinds());
        $tools = [];
        if ($kinds) {
            $tools[] = $tool('find_records', 'Lists or counts records of one kind, with the real number of matches and, for money, the exact sums per currency over all matches. Use it for questions such as which tasks are overdue, which invoices are unpaid, what expires soon or what was spent. The state "open" means not finished or not paid, "overdue" means open and past its date, "upcoming" means open and due within the given days.', [
                'kind' => ['type' => 'string', 'enum' => $kinds], 'state' => ['type' => 'string', 'enum' => ['all', 'open', 'overdue', 'upcoming', 'closed']], 'days' => ['type' => 'integer', 'description' => 'For upcoming: how many days ahead. 30 if left out.'], 'status' => ['type' => 'string', 'description' => 'One exact status value, for example active, ready_testing, draft or success'],
                'search' => ['type' => 'string', 'description' => 'Part of a name, title or number'], 'client_id' => $id('Only for this client'), 'project_id' => $id('Only for this project'), 'mine' => ['type' => 'boolean', 'description' => 'Only what belongs to the person asking'],
                'from' => ['type' => 'string', 'description' => 'Made, issued, received or paid on or after this day, YYYY-MM-DD'], 'to' => $date, 'limit' => ['type' => 'integer', 'description' => 'Rows to show, at most '.self::MANY],
            ], ['kind']);
            $tools[] = $tool('read_record', 'Opens one record with its texts and details. Take the id from find_records or search.', ['kind' => ['type' => 'string', 'enum' => $kinds], 'id' => $id('The id of the record')], ['kind', 'id']);
        }
        $tools[] = $tool('search', 'Searches everything this person may see by name, title or number, when it is not clear what kind of record is meant.', ['words' => ['type' => 'string']], ['words']);
        if ($can('finance.view')) {
            $reports = array_values(array_filter(array_keys(Reports::LIST), fn ($r) => $this->report($r)));
            $tools[] = $tool('financial_report', 'Builds a report from the books, with exact figures. "overview" gives invoiced, received, costs and profit in short. receivable, payable, projects and reconciliation always show today; the others need a period.', [
                'report' => ['type' => 'string', 'enum' => ['overview', ...$reports]], 'from' => $date, 'to' => $date, 'currency' => ['type' => 'string', 'enum' => config('documents.currencies')]], ['report', 'currency']);
        }
        if ($can('knowledge.view')) {
            $tools[] = $tool('search_knowledge', 'Searches the Knowledge Base: logos, brand colours, fonts, guidelines, coding standards, instructions and company information.', ['words' => ['type' => 'string', 'description' => 'One or two words. Try another word when nothing is found.']], ['words']);
            $tools[] = $tool('read_knowledge', 'Reads one Knowledge Base entry.', ['id' => $id('The id from search_knowledge')], ['id']);
        }
        if ($can('monitoring.view')) {
            $tools[] = $tool('team_activity', 'Shows who has the dashboard open now, when each person was last here, and how many open and overdue tasks each has. It knows nothing about work outside the dashboard.', []);
        }
        if ($can('automation.view')) {
            $tools[] = $tool('system_health', 'Shows the measured state of the website, certificate, email, scheduled jobs, backups and connected services.', []);
        }
        $draft = 'Nothing happens until the person presses the button under the draft.';
        if ($can('tasks.create')) {
            $tools[] = $tool('draft_task', 'Prepares a task. '.$draft, ['title' => ['type' => 'string'], 'notes' => ['type' => 'string'], 'project_id' => $id('Leave out when it belongs to no project'), 'priority' => ['type' => 'string', 'enum' => array_keys(Task::PRIORITIES)], 'due_date' => $date] + ($can('tasks.assign') ? ['person' => ['type' => 'string', 'description' => 'Full name of the team member']] : []), ['title']);
        }
        if ($can('clientmail.create') && $can('clients.view')) {
            $tools[] = $tool('draft_email', 'Prepares an email to a client. It opens in the email form, where the person checks and sends it. '.$draft, ['client_id' => $id('The client'), 'subject' => ['type' => 'string'], 'message' => ['type' => 'string', 'description' => 'The whole email with greeting and closing. A blank line starts a new paragraph.']], ['client_id', 'subject', 'message']);
        }
        if ($types = array_values(array_filter(['proposal', 'quotation'], fn ($t) => $can("$t.create") && $can("$t.sensitive")))) {
            $tools[] = $tool('draft_document', 'Prepares a proposal or quotation as a draft document. Use only prices the person gave you or that are in the records; otherwise use 0 and say so. '.$draft, ['type' => ['type' => 'string', 'enum' => $types], 'title' => ['type' => 'string'], 'client_id' => $id('Leave out when the client is new'), 'client_name' => ['type' => 'string'], 'project_id' => $id('Leave out when there is none'),
                'currency' => ['type' => 'string', 'enum' => config('documents.currencies')], 'items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string'], 'details' => ['type' => 'string'], 'qty' => ['type' => 'number'], 'price' => ['type' => 'number']], 'required' => ['name', 'qty', 'price']]],
                'sections' => ['type' => 'array', 'description' => 'For a proposal: overview, scope of work, timeline and so on. Plain text, no Markdown. A line that starts with - becomes a list.', 'items' => ['type' => 'object', 'properties' => ['heading' => ['type' => 'string'], 'body' => ['type' => 'string']], 'required' => ['heading', 'body']]], 'notes' => ['type' => 'string']], ['type', 'title', 'client_name', 'currency']);
        }
        if ($can('knowledge.view') && (new Library($this->user))->paths('upload')) {
            $tools[] = $tool('draft_article', 'Prepares a page or instruction for the Knowledge Base, for example a meeting summary. '.$draft, ['type' => ['type' => 'string', 'enum' => ['page', 'sop']], 'title' => ['type' => 'string'], 'description' => ['type' => 'string'], 'body' => ['type' => 'string', 'description' => 'Markdown']], ['type', 'title', 'body']);
        }

        return $tools;
    }

    private function report(string $key): bool
    {
        return $this->user->allowed('finance.view') && ReportController::allowed($key, $this->user);
    }

    /* ── Running them ── */

    /** @return array{0: string, 1: bool} the text for the AI service, and whether it went wrong */
    public function run(string $name, array $in, AiChat $chat): array
    {
        $tool = collect($this->list())->firstWhere('name', $name);
        try {
            $tool ?? throw new \DomainException('This is not possible for this person.');
            $in = array_filter(array_intersect_key($in, (array) $tool['input_schema']['properties']), fn ($v) => $v !== null && $v !== '');
            $out = str_starts_with($name, 'draft_') ? $this->draft(substr($name, 6), $in, $chat) : $this->{Str::camel($name)}($in);
        } catch (\DomainException $e) {
            return [$e->getMessage(), true];
        } catch (\Throwable $e) {
            report($e);

            return ['This could not be looked up because of a technical problem.', true];
        }

        $text = json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if (! str_contains($name, 'knowledge')) {
            // People write their address and number into messages and notes too
            $text = preg_replace(['/[\w.+-]+@[\w-]+(\.[\w-]+)+/u', '/(?<![\d.,-])(\+|00?)[1-9][\d ()-]{7,}\d/'], ['(address left out)', '(number left out)'], $text) ?? $text;
        }

        return [Str::limit($text, 40000, '... cut off, ask for less'), false];
    }

    private function valid(array $in, array $rules): array
    {
        $v = Validator::make($in, $rules);

        return $v->fails() ? throw new \DomainException('Wrong input: '.$v->errors()->first()) : $v->validated();
    }

    private function use(string $label, ?string $url): void
    {
        $this->used[] = ['label' => Str::limit($label, 60), 'url' => $url];
    }

    private function row(string $kind, array $k, $r): array
    {
        $row = ['id' => $r->id] + array_filter($k['row']($r), fn ($v) => $v !== null && $v !== '') + ['link' => isset($k['url']) ? $k['url']($r) : $r->activityUrl()];
        $this->use((string) ($row['number'] ?? $row['name'] ?? $row['title'] ?? Str::headline($kind)), $row['link']);

        return $row;
    }

    private function findRecords(array $in): array
    {
        $kinds = $this->kinds();
        $in = $this->valid($in, ['kind' => ['required', Rule::in(array_keys($kinds))], 'state' => 'in:all,open,overdue,upcoming,closed', 'days' => 'integer|min:1|max:730', 'status' => 'string|max:40', 'search' => 'string|max:100', 'client_id' => 'integer', 'project_id' => 'integer', 'mine' => 'boolean', 'from' => 'date', 'to' => 'date', 'limit' => 'integer|min:1']);
        $k = $kinds[$in['kind']];
        $q = $k['q'];
        $state = $in['state'] ?? 'all';
        $no = fn (string $what) => throw new \DomainException("Records of this kind have no $what. Ask without it.");
        if ($state !== 'all') {
            isset($k[$state === 'closed' ? 'closed' : 'open']) || $no('such state');
            $q->where(fn ($w) => $k[$state === 'closed' ? 'closed' : 'open']($w));
        }
        if (in_array($state, ['overdue', 'upcoming'])) {
            isset($k['date']) || $no('due date');
            $state === 'overdue' ? $q->where($k['date'], '<', today()->toDateString()) : $q->whereBetween($k['date'], [today()->toDateString(), today()->addDays($in['days'] ?? 30)->toDateString().' 23:59:59']);
        }
        isset($in['status']) && (isset($k['status']) ? $q->where($k['status'], $in['status']) : $no('status'));
        foreach (['client_id' => 'client', 'project_id' => 'project'] as $column => $has) {
            isset($in[$column]) && (isset($k[$has]) ? $q->where($column, $in[$column]) : $no($has));
        }
        ! empty($in['mine']) && (isset($k['mine']) ? $q->where(fn ($w) => $k['mine']($w)) : $no('person'));
        isset($in['from']) && $q->where($k['made'], '>=', Carbon::parse($in['from'])->toDateString());
        isset($in['to']) && $q->where($k['made'], '<=', Carbon::parse($in['to'])->toDateString().' 23:59:59');
        if (isset($in['search'])) {
            $like = '%'.addcslashes($in['search'], '%_\\').'%';
            $q->where(fn ($w) => collect($k['find'])->each(fn ($c) => $w->orWhere($c, 'like', $like)));
        }
        $out = ['matches' => $total = (clone $q)->count()];
        if ($total && ! empty($k['sum'])) {
            $sum = fn (string $sql, $w) => $w->toBase()->reorder()->groupBy('currency')->selectRaw("currency, sum($sql) as s")->pluck('s', 'currency')->map(fn ($s) => round((float) $s, 2))->all();
            // Refunds are money that went back
            $out['sum_of_all_matches'] = $sum($in['kind'] === 'client_payment' ? "case when kind = 'refund' then -amount else amount end" : $k['sum'], clone $q);
            if ($in['kind'] === 'invoice') {
                $out['still_owed_of_all_matches'] = $sum('total + adjusted - received', (clone $q)->whereIn('status', Document::OPEN));
            } elseif (in_array($in['kind'], ['expense', 'team_payment'])) {
                $out['still_owed_of_all_matches'] = $sum('amount - deduction - paid', (clone $q)->owed());
            }
        }
        $sort = isset($k['date']) && $state !== 'all' && $state !== 'closed' ? [$k['date'], 'asc'] : [$k['made'], 'desc'];
        $rows = $q->orderByRaw("$sort[0] is null")->orderBy(...$sort)->limit(min($in['limit'] ?? 15, self::MANY))->get();
        $out['shown'] = $rows->count();
        $out['records'] = $rows->map(fn ($r) => $this->row($in['kind'], $k, $r))->all();
        $total || $this->use(Str::headline($in['kind']).': nothing found', null);

        return $out;
    }

    private function readRecord(array $in): array
    {
        $kinds = $this->kinds();
        $in = $this->valid($in, ['kind' => ['required', Rule::in(array_keys($kinds))], 'id' => 'required|integer']);
        $k = $kinds[$in['kind']];
        $r = $k['q']->find($in['id']) ?? throw new \DomainException('There is no such record, or this person may not see it.');

        return $this->row($in['kind'], $k, $r) + (isset($k['more']) ? array_map(fn ($v) => is_string($v) ? Str::limit($v, 6000) : $v, array_filter($k['more']($r))) : []);
    }

    private function search(array $in): array
    {
        $in = $this->valid($in, ['words' => 'required|string|min:2|max:100']);
        $r = Request::create('/', 'GET', ['q' => $in['words']])->setUserResolver(fn () => $this->user);
        // Records of email contacts can be named by their address, which stays here
        $hits = collect(app(DashboardController::class)->search($r)->getData(true)['results'])->where('type', '!=', 'Email contact')->values();
        $hits->each(fn ($h) => $this->use($h['label'], $h['url']));

        return ['found' => $hits->map(fn ($h) => ['kind' => $h['type'], 'name' => $h['label'], 'link' => $h['url'], 'id' => preg_match('~/(\d+)(/|$)~', $h['url'], $m) ? (int) $m[1] : null])->all()];
    }

    private function financialReport(array $in): array
    {
        $in = $this->valid($in, ['report' => ['required', Rule::in(['overview', ...array_keys(Reports::LIST)])], 'from' => 'date', 'to' => 'date|after_or_equal:from', 'currency' => ['required', Rule::in(config('documents.currencies'))]]);
        $period = new Period('custom', Carbon::parse($in['from'] ?? today()->startOfMonth())->startOfDay(), Carbon::parse($in['to'] ?? today())->startOfDay());
        if ($in['report'] === 'overview') {
            $this->user->allowed('finance.view') || throw new \DomainException('This person may not see the finances.');
            $this->use('Finance, '.$period->label(), route('admin.finance.home', [], false));
            $t = Reports::totals($period, $in['currency']);

            return ['period' => $period->label(), 'currency' => $in['currency'], 'invoiced' => $t['invoiced'], 'received_from_clients' => $t['received'], 'income' => $t['income'], 'costs' => $t['expenses'], 'paid_out' => $t['paid_out'], 'profit_by_invoices_and_bills' => $t['estimated'], 'money_in_minus_money_out' => $t['actual']];
        }
        $this->report($in['report']) || throw new \DomainException('This person may not see that report.');
        $r = Reports::build($in['report'], $period, $in['currency'], $this->user);
        $this->use($r['title'].' report', route('admin.finance.reports.show', $in['report'], false));
        $rows = array_map(fn ($row) => $row['cells'] ?? $row, $r['rows']);

        return ['title' => $r['title'], 'period' => $r['when'], 'currency' => $in['currency'], 'columns' => array_column($r['cols'], 0), 'rows' => count($rows) > 120 ? [...array_slice($rows, 0, 119), end($rows)] : $rows, 'rows_left_out' => max(0, count($rows) - 120), 'note' => $r['note']];
    }

    private function searchKnowledge(array $in): array
    {
        $like = '%'.addcslashes($this->valid($in, ['words' => 'required|string|min:2|max:100'])['words'], '%_\\').'%';
        $items = KnowledgeItem::visibleTo($this->user)->where('status', '!=', 'archived')->with('folder:id,name')->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('description', 'like', $like)->orWhere('tags', 'like', $like)->orWhere('body', 'like', $like)->orWhereHas('folder', fn ($f) => $f->where('name', 'like', $like)))
            ->orderByRaw('case when title like ? then 0 else 1 end', [$like])->limit(12)->get();

        return ['found' => $items->map(fn ($i) => $this->entry($i))->all()];
    }

    private function entry(KnowledgeItem $i): array
    {
        $this->use($i->title, $i->activityUrl());

        return array_filter(['id' => $i->id, 'title' => $i->title, 'kind' => config('knowledge.kinds')[$i->kind][0], 'folder' => $i->folder?->name, 'status' => $i->badge[0], 'description' => $i->description, 'colour' => $i->hex, 'rgb' => $i->rgb, 'address' => $i->url, 'link' => $i->activityUrl()]);
    }

    private function readKnowledge(array $in): array
    {
        $i = KnowledgeItem::visibleTo($this->user)->where('status', '!=', 'archived')->with('folder:id,name')->find($this->valid($in, ['id' => 'required|integer'])['id']) ?? throw new \DomainException('There is no such entry, or this person may not see it.');

        return $this->entry($i) + ['text' => Str::limit((string) $i->body, 20000), 'changed' => $i->updated_at->format('Y-m-d')] + ($i->kind === 'file' ? ['hint' => 'The file itself cannot be read here. Give the person the link.'] : []);
    }

    private function teamActivity(array $in): array
    {
        $live = Presence::live()->get()->groupBy('user_id');
        $last = Presence::selectRaw('user_id, max(seen_at) as seen')->groupBy('user_id')->pluck('seen', 'user_id');
        $tasks = fn () => Task::visibleTo($this->user)->where('status', '!=', 'done');
        $count = fn ($q) => $q->whereNotNull('assigned_to')->toBase()->groupBy('assigned_to')->selectRaw('assigned_to, count(*) as n')->pluck('n', 'assigned_to');
        [$open, $late] = [$count($tasks()), $count($tasks()->where('due_date', '<', today()->toDateString()))];
        $this->use('Live activity', route('admin.monitoring.index', [], false));

        return ['people' => User::where('status', 'active')->orderBy('name')->limit(60)->get()->map(fn ($u) => ['name' => $u->name, 'job' => $u->designation, 'dashboard_open_now' => isset($live[$u->id]), 'last_seen' => isset($last[$u->id]) ? Carbon::parse($last[$u->id])->format('Y-m-d H:i') : null] + ($this->user->allowed('tasks.view') ? ['open_tasks' => (int) ($open[$u->id] ?? 0), 'overdue_tasks' => (int) ($late[$u->id] ?? 0)] : []))->all()];
    }

    private function systemHealth(array $in): array
    {
        $this->use('System health', route('admin.automation.health', [], false));

        return ['checks' => array_map(fn ($c) => ['part' => $c['label'], 'state' => $c['ok'] === null ? 'not measured yet' : ($c['ok'] ? 'fine' : 'problem'), 'note' => preg_replace('/[\w.+-]+@[\w.-]+/', '(address)', $c['note'])], Health::checks())];
    }

    /* ── Drafts ── */

    private function draft(string $kind, array $in, AiChat $chat): array
    {
        $see = fn (string $model, ?int $id, string $name) => $id === null ? null : ($model::visibleTo($this->user)->find($id) ?? throw new \DomainException("There is no such $name, or this person may not see it."));
        $data = match ($kind) {
            'task' => $this->valid($in, ['title' => 'required|string|max:255', 'notes' => 'string|max:5000', 'project_id' => 'integer', 'priority' => 'in:'.implode(',', array_keys(Task::PRIORITIES)), 'due_date' => 'date', 'person' => 'string|max:255']),
            'email' => $this->valid($in, ['client_id' => 'required|integer', 'subject' => 'required|string|max:200', 'message' => 'required|string|max:20000']),
            'document' => $this->valid($in, ['type' => 'required|in:proposal,quotation', 'title' => 'required|string|max:255', 'client_id' => 'integer', 'client_name' => 'required|string|max:255', 'project_id' => 'integer', 'currency' => ['required', Rule::in(config('documents.currencies'))], 'notes' => 'string|max:5000',
                'items' => 'array|max:60', 'items.*.name' => 'required|string|max:255', 'items.*.details' => 'nullable|string|max:2000', 'items.*.qty' => 'required|numeric|min:0|max:1000000', 'items.*.price' => 'required|numeric|min:0|max:1000000000', 'sections' => 'array|max:30', 'sections.*.heading' => 'required|string|max:255', 'sections.*.body' => 'required|string|max:10000']),
            'article' => $this->valid($in, ['type' => 'required|in:page,sop', 'title' => 'required|string|max:255', 'description' => 'string|max:1000', 'body' => 'required|string|max:100000']),
        };
        $client = $see(Client::class, $data['client_id'] ?? null, 'client');
        $project = $see(Project::class, $data['project_id'] ?? null, 'project');
        if (isset($data['person'])) {
            $people = Access::team()->filter(fn ($p) => str_contains(Str::lower($p->name), Str::lower($data['person'])))->values();
            $people->count() === 1 || throw new \DomainException($people->isEmpty() ? 'No team member has this name.' : 'Several team members fit: '.$people->pluck('name')->implode(', '));
            [$data['assigned_to'], $data['person']] = [$people[0]->id, $people[0]->name];
        }
        if ($client) {
            $data['client_name'] = $client->name;
        }
        if ($project) {
            $data['project'] = $project->name;
        }
        AiDraft::create(['chat_id' => $chat->id, 'user_id' => $this->user->id, 'kind' => $kind === 'document' ? $data['type'] : $kind, 'data' => $data]);

        return ['prepared' => true, 'note' => 'The draft is shown to the person with a button. It is not created or sent yet.'];
    }

    /** The person pressed the button. Everything is checked again, now with the rights of this moment. @return string where to go */
    public static function accept(AiDraft $d, User $user): string
    {
        $data = $d->data;
        $see = fn (string $model, ?int $id) => $id && $model::visibleTo($user)->whereKey($id)->exists() ? $id : null;
        abort_unless($user->allowed(AiDraft::KINDS[$d->kind][3]), 403);
        if ($d->kind === 'task') {
            $t = Task::create(['title' => $data['title'], 'notes' => $data['notes'] ?? null, 'status' => 'todo', 'priority' => $data['priority'] ?? 'normal', 'due_date' => $data['due_date'] ?? null, 'project_id' => $see(Project::class, $data['project_id'] ?? null),
                'assigned_to' => $user->allowed('tasks.assign') && Access::team()->contains('id', $data['assigned_to'] ?? 0) ? $data['assigned_to'] : null]);

            return $t->activityUrl();
        }
        if (in_array($d->kind, ['proposal', 'quotation'])) {
            abort_unless($user->allowed("$d->kind.sensitive"), 403);
            $client = Client::visibleTo($user)->find($data['client_id'] ?? 0);
            $own = fn (string $k) => $user->allowed('clients.sensitive') ? $client?->$k : null;
            $doc = Document::create(['type' => $d->kind, 'number' => Document::nextNumber($d->kind), 'title' => $data['title'], 'status' => 'draft', 'issue_date' => today(), 'due_date' => today()->addDays(14), 'currency' => $data['currency'], 'client_id' => $client?->id, 'client_name' => $client?->name ?? $data['client_name'], 'project_id' => $see(Project::class, $data['project_id'] ?? null),
                'data' => array_filter(['client_company' => $client?->company, 'client_email' => $own('email'), 'client_phone' => $own('phone'), 'client_address' => $own('address'), 'items' => $data['items'] ?? [], 'sections' => $data['sections'] ?? [], 'notes' => $data['notes'] ?? null])]);

            return $doc->activityUrl();
        }
        if ($d->kind === 'email') {
            $client = Client::visibleTo($user)->findOrFail($data['client_id']);
            session()->flashInput(['subject' => $data['subject'], 'message' => $data['message']]);

            return route('admin.clientmail.create', ['client' => $client->id], false);
        }
        session()->flashInput(['title' => $data['title'], 'description' => $data['description'] ?? '', 'body' => $data['body'], 'status' => 'draft']);

        return route('admin.knowledge.create', ['kind' => $data['type']], false);
    }
}
