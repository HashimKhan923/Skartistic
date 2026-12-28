<?php

namespace App\Support;

use App\Models\AccessGrant;
use App\Models\Approval;
use App\Models\AuditLead;
use App\Models\AuditLog;
use App\Models\BackupRestore;
use App\Models\Budget;
use App\Models\Bug;
use App\Models\ComplianceItem;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\ContractPeriod;
use App\Models\Document;
use App\Models\EmailAccount;
use App\Models\EmailCampaign;
use App\Models\EmailMessage;
use App\Models\Engagement;
use App\Models\Expense;
use App\Models\KnowledgeItem;
use App\Models\Notice;
use App\Models\NoticeSend;
use App\Models\NotifyRule;
use App\Models\Payment;
use App\Models\Project;
use App\Models\Release;
use App\Models\Renewal;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Who has to know what. First it looks up what needs attention in the records one person may open; only then do
 * the rules choose from that. So no rule, however it is set, can tell someone about a record they may not see.
 * Every event has a key with its date in it: the same event is told once, a new date starts over, and a settled one stops.
 */
class Notices
{
    /* ── What needs attention, for one person ── */

    /** @return array<int, array<string, mixed>> */
    public static function facts(User $user): array
    {
        $items = [];
        $add = function (string $type, string $key, string $tone, string $title, ?string $sub, $at, string $url, array $more = []) use (&$items) {
            $items[] = ['type' => $type, 'key' => $key, 'tone' => $tone, 'title' => $title, 'sub' => $sub, 'at' => $at, 'url' => $url] + $more;
        };
        // Full days until a date; the rules compare their own days with it
        $left = fn ($date) => ['left' => (int) today()->diffInDays($date, false)];

        self::inbox($user, $add);
        self::work($user, $add, $left);
        self::money($user, $add, $left);
        self::services($user, $add, $left);
        self::development($user, $add);
        self::knowledge($user, $add);
        self::email($user, $add);
        self::system($user, $add);

        return $items;
    }

    private static function inbox(User $user, callable $add): void
    {
        if ($user->allowed('approvals.approve')) {
            foreach (Approval::with('requester:id,name')->where('status', 'pending')->where('requested_by', '!=', $user->id)->latest()->take(50)->get() as $a) {
                $add('approval.asked', "approval-$a->id", 'warn', $a->label, 'Approval asked by '.($a->requester?->name ?? 'a removed account'), $a->created_at, route('admin.approvals.show', $a, false));
            }
        }
        foreach (Approval::where('requested_by', $user->id)->whereIn('status', ['approved', 'rejected', 'failed'])->where('decided_at', '>', now()->subDays(7))->latest('decided_at')->take(10)->get() as $a) {
            $add('approval.decided', "decided-$a->id", $a->status === 'approved' ? 'info' : 'bad', $a->label, Approval::STATUSES[$a->status], $a->decided_at, route('admin.approvals.show', $a, false));
        }
        if ($user->allowed('messages.view')) {
            foreach (Contact::genuine()->where('is_read', false)->latest()->take(50)->get() as $c) {
                $add('message.new', "contact-$c->id", 'info', 'New message from '.$c->name, Str::limit($c->subject ?: $c->message, 70), $c->created_at, route('admin.contacts.show', $c, false));
            }
            foreach (AuditLead::genuine()->where('is_read', false)->latest()->take(50)->get() as $l) {
                $add('lead.new', "lead-$l->id", 'info', 'Audit request from '.$l->name, $l->website_url, $l->created_at, route('admin.audit-leads.show', $l, false));
            }
        }
    }

    private static function work(User $user, callable $add, callable $left): void
    {
        foreach (Task::visibleTo($user)->where('assigned_to', $user->id)->where('status', 'todo')->where(fn ($q) => $q->whereNull('created_by')->orWhere('created_by', '!=', $user->id))->where('updated_at', '>', now()->subDays(7))->latest('updated_at')->take(30)->get() as $t) {
            $add('task.assigned', "assigned-$t->id", 'info', $t->title, 'Assigned to you', $t->updated_at, $t->activityUrl());
        }
        foreach (Task::visibleTo($user)->where('status', '!=', 'done')->whereDate('due_date', '<=', today()->addDays(60))->orderBy('due_date')->take(200)->get() as $t) {
            $late = $t->due_date->lt(today());
            $days = $left($t->due_date);
            $add($late ? 'task.late' : 'task.due', "task-$t->id-".$t->due_date->format('Ymd').($late ? 'l' : ''), $late ? 'bad' : 'warn', $t->title, $late ? 'Task overdue' : ($days['left'] === 0 ? 'Task due today' : 'Task due '.$t->due_date->format('j M')), $t->due_date, $t->activityUrl(), ['mine' => $t->assigned_to === $user->id] + ($late ? [] : $days));
        }
        foreach (Project::visibleTo($user)->whereIn('status', ['planned', 'active'])->whereDate('deadline', '<=', today()->addDays(60))->orderBy('deadline')->take(100)->get() as $p) {
            $late = $p->deadline->lt(today());
            $add($late ? 'project.late' : 'project.due', "project-$p->id-".$p->deadline->format('Ymd').($late ? '' : 's'), $late ? 'bad' : 'warn', $p->name, $late ? 'Project past its deadline' : 'Project deadline '.$p->deadline->format('j M'), $p->deadline, $p->activityUrl(), $late ? [] : $left($p->deadline));
        }
        foreach (Engagement::visibleTo($user)->with('vendor:id,name')->whereIn('status', Engagement::RUNNING)->where(fn ($q) => $q->where('status', 'review')->orWhereDate('deadline', '<=', today()->addDays(60)))->orderBy('deadline')->take(100)->get() as $e) {
            $key = "engagement-$e->id-$e->status-".$e->deadline?->format('Ymd').($e->is_late ? 'l' : '');
            if ($e->status === 'review') {
                $add('outsourcing.check', $key, $e->is_late ? 'bad' : 'warn', $e->title, 'Ready for review, '.$e->vendor->name, $e->updated_at, $e->activityUrl());
            } else {
                $add($e->is_late ? 'outsourcing.late' : 'outsourcing.due', $key, $e->is_late ? 'bad' : 'warn', $e->title, ($e->is_late ? 'Outsourced work is late, ' : 'Outsourced work due '.$e->deadline->format('j M').', ').$e->vendor->name, $e->deadline, $e->activityUrl(), $e->is_late ? [] : $left($e->deadline));
            }
        }
    }

    private static function money(User $user, callable $add, callable $left): void
    {
        $amounts = $user->allowed('invoice.sensitive');
        foreach (Document::where('type', 'invoice')->visibleTo($user, 'invoice')->whereIn('status', Document::OPEN)->whereDate('due_date', '<=', today()->addDays(60))->orderBy('due_date')->take(200)->get() as $d) {
            $late = $d->due_date->lt(today());
            $add($late ? 'invoice.late' : 'invoice.due', ($late ? 'overdue' : 'due')."-$d->id-".$d->due_date->format('Ymd'), $late ? 'bad' : 'warn', $d->number.($late ? ' is overdue' : ' is due '.$d->due_date->format('j M')), $d->client_name.($amounts ? ', '.$d->currency.' '.number_format($d->balance, 2).' open' : ''), $d->due_date, $d->activityUrl(), ['amount' => (float) $d->balance] + ($late ? [] : $left($d->due_date)));
        }
        if ($user->allowed('income.view')) {
            foreach (Payment::with('client:id,name')->where('kind', 'receipt')->whereNull('voided_at')->where('created_at', '>', now()->subDays(3))->where(fn ($q) => $q->whereNull('created_by')->orWhere('created_by', '!=', $user->id))->latest('id')->take(30)->get() as $p) {
                $add('payment.received', "payment-$p->id", 'info', 'Payment from '.($p->client?->name ?? 'a client'), $p->number.', '.$p->currency.' '.number_format((float) $p->amount, 2), $p->created_at, route('admin.finance.income.show', $p, false), ['amount' => (float) $p->amount]);
            }
        }
        foreach (Expense::readableBy($user)->owed()->whereDate('due_date', '<=', today()->addDays(60))->orderBy('due_date')->take(200)->get() as $e) {
            $late = $e->due_date->lt(today());
            $add($late ? 'expense.late' : 'expense.due', "payable-$e->id-".$e->due_date->format('Ymd').($late ? 'l' : ''), $late ? 'bad' : 'warn', $e->title, ($late ? 'Payment overdue, ' : 'To pay by '.$e->due_date->format('j M').', ').$e->currency.' '.number_format($e->balance, 2), $e->due_date, $e->activityUrl(), ['amount' => (float) $e->balance] + ($late ? [] : $left($e->due_date)));
        }
        foreach ($user->allowed('budgets.view') ? Budget::with(['account.parent', 'project'])->where(fn ($q) => $q->whereNull('month')->orWhereDate('month', today()->startOfMonth()))->get()->filter(fn ($b) => $b->spent > (float) $b->amount) : [] as $b) {
            $add('budget.over', "budget-$b->id-".(int) $b->amount, 'bad', $b->label.' is over budget', $b->currency.' '.number_format($b->spent, 2).' of '.number_format((float) $b->amount, 2), today(), route('admin.finance.budgets.index', [], false));
        }
        foreach ($user->allowed('compliance.view') ? ComplianceItem::where('status', '!=', 'completed')->whereDate('due_date', '<=', today()->addDays(120))->orderBy('due_date')->take(100)->get() : [] as $c) {
            $add($c->is_overdue ? 'compliance.late' : 'compliance.due', "compliance-$c->id-".$c->due_date->format('Ymd').($c->is_overdue ? 'l' : ''), $c->is_overdue ? 'bad' : 'warn', $c->title, ($c->is_overdue ? 'Was due ' : 'Due ').$c->due_date->format('j M Y'), $c->due_date, $c->activityUrl(), ['mine' => $c->responsible_id === $user->id] + ($c->is_overdue ? [] : $left($c->due_date)));
        }
    }

    private static function services(User $user, callable $add, callable $left): void
    {
        // Each renewal has its own reminder days, so its step is in the key already
        foreach (Renewal::visibleTo($user)->where('status', 'active')->whereDate('expires_on', '<=', today()->addDays(120))->orderBy('expires_on')->get()->filter(fn ($r) => $r->reminder) as $r) {
            $add('renewal.due', "renewal-$r->id-".$r->expires_on->format('Ymd').'-'.$r->reminder, $r->days < 0 ? 'bad' : 'warn', $r->name.($r->days < 0 ? ' has expired' : ' needs renewal'), ($r->days < 0 ? 'Ended ' : 'Ends ').$r->when.', '.$r->expires_on->format('j M Y').($r->auto_renew ? '. Auto-renew is on: check it with the provider' : ''), $r->expires_on, $r->activityUrl());
        }
        foreach (Contract::visibleTo($user)->where('status', 'active')->whereNotNull('end_date')->whereDate('end_date', '<=', today()->addDays(120))->orderBy('end_date')->take(100)->get() as $c) {
            $add('contract.ending', "contract-$c->id-".$c->end_date->format('Ymd'), 'warn', $c->title.' is ending', 'Maintenance contract ends '.$c->end_date->format('j M Y'), $c->end_date, $c->activityUrl(), ['left' => max(0, $left($c->end_date)['left'])]);
        }
        foreach (ContractPeriod::with(['contract', 'document'])->whereIn('contract_id', Contract::visibleTo($user)->select('contracts.id'))->whereHas('document', fn ($d) => $d->where('status', 'draft'))->orderBy('due_on')->take(50)->get() as $p) {
            $add('invoice.draft', "draft-$p->document_id", 'warn', $p->document->number.' is ready to check', $p->contract->title.', '.$p->label, $p->document->created_at, $p->contract->activityUrl());
        }
    }

    private static function development(User $user, callable $add): void
    {
        $bugs = fn () => Bug::visibleTo($user)->latest('updated_at')->take(50);
        $told = [];
        foreach ($bugs()->where('assigned_to', $user->id)->whereIn('status', ['assigned', 'reopened'])->where(fn ($q) => $q->where('assigned_by', '!=', $user->id)->orWhere('status', 'reopened'))->get() as $b) {
            $told[] = $b->id;
            $add('bug.assigned', "bug-mine-$b->id-".($b->reopened.'-'.$b->assigned_at?->timestamp), $b->priority === 'critical' ? 'bad' : 'info', $b->title, $b->number.($b->status === 'reopened' ? ' was reopened' : ' is assigned to you'), $b->status === 'reopened' ? $b->updated_at : $b->assigned_at, $b->activityUrl());
        }
        if ($user->allowed('bugs.assign')) {
            foreach ($bugs()->whereNotIn('id', $told)->where('priority', 'critical')->whereIn('status', Bug::UNRESOLVED)->get() as $b) {
                $told[] = $b->id;
                $add('bug.critical', "bug-critical-$b->id-$b->reopened", 'bad', $b->title, 'Critical bug, '.strtolower($b->badge[0]), $b->created_at, $b->activityUrl());
            }
        }
        foreach ($bugs()->where('reporter_id', $user->id)->where('status', 'resolved')->where('resolved_by', '!=', $user->id)->where('resolved_at', '>', now()->subDays(7))->get() as $b) {
            $add('bug.solved', "bug-done-$b->id-$b->reopened", 'info', $b->title, 'The bug you reported is resolved. Check it and close it', $b->resolved_at, $b->activityUrl());
        }
        foreach ($bugs()->whereNotIn('id', $told)->whereIn('status', Bug::UNRESOLVED)->whereDate('target_date', '<', today())->when(! $user->allowed('bugs.assign'), fn ($q) => $q->where('assigned_to', $user->id))->get() as $b) {
            $add('bug.late', "bug-late-$b->id-".$b->target_date->format('Ymd'), 'bad', $b->title, 'Bug past its target date', $b->target_date, $b->activityUrl(), ['mine' => $b->assigned_to === $user->id]);
        }
        foreach (Release::visibleTo($user)->with('project:id,name')->where(fn ($q) => $q->where('status', 'ready_testing')->orWhere(fn ($w) => $w->whereIn('status', ['failed', 'rolled_back'])->where('updated_at', '>', now()->subDays(14)))->orWhere(fn ($w) => $w->whereIn('status', Release::PENDING)->whereDate('target_date', '<=', today()->addDays(3))))->latest('updated_at')->take(50)->get() as $r) {
            $bad = in_array($r->status, ['failed', 'rolled_back']);
            $soon = ! $bad && $r->target_date?->lte(today()->addDays(3));
            $add($bad ? 'release.failed' : ($soon ? 'release.due' : 'release.test'), "release-$r->id-$r->status-".($soon ? $r->target_date->format('Ymd').($r->is_late ? 'l' : '') : ''), $bad || $r->is_late ? 'bad' : 'warn', $r->project->name.' '.$r->version, $r->is_late ? 'Release past its target date' : ($soon ? 'Release due '.$r->target_date->format('j M').', ' : 'Release: ').strtolower($r->badge[0]), $r->updated_at, $r->activityUrl(), ['mine' => $r->developer_id === $user->id]);
        }
    }

    /** New instructions for this person's role, and drafts that wait for someone who may make them official. */
    private static function knowledge(User $user, callable $add): void
    {
        if (! $user->allowed('knowledge.view')) {
            return;
        }
        $library = new Library($user);
        foreach ($library->limit(KnowledgeItem::where('kind', 'sop')->where('status', 'official')->where('published_at', '>', now()->subDays(7)))->where(fn ($q) => $q->whereNull('updated_by')->orWhere('updated_by', '!=', $user->id))->where(fn ($q) => $q->where('owner_id', $user->id)->orWhereJsonContains('roles', $user->role_id))->latest('published_at')->take(20)->get() as $r) {
            $add('knowledge.new', "sop-$r->id-$r->version", 'info', $r->title, $r->version > 1 ? 'Instructions for you were updated' : 'New instructions for you', $r->published_at, $r->activityUrl());
        }
        foreach ($library->limit(KnowledgeItem::where('status', 'draft'))->where(fn ($q) => $q->whereNull('created_by')->orWhere('created_by', '!=', $user->id))->latest('updated_at')->take(50)->get()->filter(fn ($r) => $library->can('edit', $r))->take(20) as $r) {
            $add('knowledge.draft', "knowledge-draft-$r->id-$r->version", 'warn', $r->title, 'Draft waiting to become official', $r->updated_at, $r->activityUrl());
        }
    }

    /** Emails that wait for a check or did not leave, and a mailbox that stopped working. */
    private static function email(User $user, callable $add): void
    {
        if ($user->allowed('clientmail.view')) {
            foreach (EmailMessage::readableBy($user)->where(fn ($q) => $q->where('status', 'review')->orWhere(fn ($x) => $x->whereIn('status', ['failed', 'bounced'])->where('updated_at', '>', now()->subDays(7))))->latest('id')->take(50)->get() as $m) {
                $review = $m->status === 'review';
                $add($review ? 'email.check' : 'email.failed', "mail-$m->id-$m->status", $review ? 'warn' : 'bad', $m->title ?: $m->type, ($review ? 'Email waits for your check, to ' : 'Email did not arrive, to ').($m->to_name ?: $m->to_email), $review ? $m->created_at : $m->updated_at, $m->activityUrl());
            }
        }
        if ($user->allowed('email.view')) {
            foreach (EmailCampaign::where('status', 'sent')->where('finished_at', '>', now()->subDays(3))->latest('finished_at')->take(10)->get() as $c) {
                $add('email.campaign', "campaign-$c->id", 'info', $c->name, 'Campaign finished', $c->finished_at, $c->activityUrl());
            }
        }
        foreach ($user->allowed('email.settings') ? EmailAccount::where('active', true)->get() : [] as $a) {
            if ($a->badge[0] === 'Not working') {
                $add('email.mailbox', 'mailbox-'.$a->id.'-'.$a->last_error_at->format('Ymd'), 'bad', $a->email.' cannot send', Str::limit($a->last_error, 90), $a->last_error_at, route('admin.email.mailboxes.index', [], false));
            }
        }
    }

    private static function system(User $user, callable $add): void
    {
        if ($user->allowed('backups.view')) {
            foreach (Vault::problems() as $p) {
                $add('backup.problem', $p['key'], 'bad', $p['title'], $p['sub'], $p['at'], $p['url']);
            }
            foreach (BackupRestore::with('backup')->where('status', 'approved')->where('approved_at', '>', now()->subDay())->get() as $r) {
                $add('backup.restore', "restore-$r->id", 'warn', 'Restoration of '.$r->backup->number.' is authorised', 'It can be run until '.$r->approved_at->addDay()->format('j M, H:i'), $r->approved_at, route('admin.backups.show', $r->backup_id, false));
            }
        }
        if ($user->allowed('automation.view')) {
            foreach (Health::problems() as $p) {
                $add($p['type'], $p['key'], $p['tone'], $p['title'], $p['sub'], $p['at'], $p['url']);
            }
        }
        if ($user->allowed('access.view')) {
            foreach (User::where('status', 'active')->whereBetween('access_expires_at', [now(), now()->addDays(3)])->take(30)->get() as $u) {
                $add('access.ending', "access-$u->id-".$u->access_expires_at->timestamp, 'warn', 'Access of '.$u->name.' is ending', 'Ends '.$u->access_expires_at->format('j M Y, H:i'), today(), route('admin.access.users.show', $u, false));
            }
            foreach (AccessGrant::active()->with(['user:id,name', 'subject'])->whereBetween('expires_at', [now(), now()->addDays(3)])->take(30)->get() as $g) {
                $add('access.ending', "grant-$g->id-".$g->expires_at->timestamp, 'warn', 'Extra access of '.($g->user?->name ?? 'a person').' is ending', $g->label.', '.$g->expires_at->format('j M, H:i'), today(), route('admin.access.users.show', $g->user_id, false));
            }
            // The same address refused again and again within a day
            foreach (AuditLog::where('action', 'login_failed')->where('created_at', '>', now()->subDay())->selectRaw('subject_label, count(*) as n, max(created_at) as last')->groupBy('subject_label')->havingRaw('count(*) >= 5')->limit(20)->get() as $l) {
                $last = Carbon::parse($l->last);
                $add('login.suspicious', 'login-'.md5($l->subject_label).'-'.$last->format('Ymd'), 'bad', 'Many failed sign-ins', $l->n.' wrong passwords for '.$l->subject_label, $last, $user->allowed('audit.view') ? route('admin.audit.index', ['action' => 'login_failed'], false) : route('admin.access.users.index', [], false));
            }
        }
    }

    /* ── What the rules make of it ── */

    /** Brings one person's notifications up to date. Safe to run at any time and twice at once. */
    public static function sync(User $user, ?Collection $rules = null): void
    {
        $rules ??= self::rules();
        $wanted = [];
        $facts = self::facts($user);
        $first = null;
        foreach ($facts as $f) {
            foreach ($rules[$f['type']] ?? [] as $rule) {
                if (($step = $rule->step($f)) === null) {
                    continue;
                }
                if ($rule->aims($user) && ($rule->audience !== 'mine' || ! empty($f['mine']))) {
                    self::want($wanted, $f, $f['key'].$step, $rule);
                }
                if ($rule->aimsUp($user)) {
                    // Passed on when someone was told long enough ago and it is still not settled
                    $first ??= Notice::where('up', false)->whereIn('base', array_column($facts, 'key'))->groupBy('base')->selectRaw('base, min(created_at) as t')->pluck('t', 'base');
                    if (isset($first[$f['key']]) && Carbon::parse($first[$f['key']])->max($rule->since)->addHours($rule->up_hours)->isPast()) {
                        self::want($wanted, ['title' => 'Still open: '.$f['title'], 'tone' => 'bad'] + $f, $f['key'].'-up'.$rule->id, $rule, true);
                    }
                }
            }
        }
        $have = Notice::where('user_id', $user->id)->whereIn('key', array_map('strval', array_keys($wanted)))->get()->keyBy('key');
        foreach ($wanted as $key => $w) {
            $n = $have[$key] ?? null;
            $row = ['title' => Str::limit($w['title'], 240), 'sub' => Str::limit((string) $w['sub'], 390) ?: null, 'tone' => $w['tone'], 'bell' => $w['bell'], 'url' => $w['url']];
            if (! $n) {
                [, $category, $icon] = config('notify.types')[$w['type']];
                $new = Notice::query()->toBase()->insertOrIgnore($row + ['user_id' => $user->id, 'key' => $key, 'base' => $w['key'], 'type' => $w['type'], 'category' => $category, 'icon' => $icon, 'up' => $w['up'], 'at' => $w['at'], 'told_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
                $new && self::hand(Notice::where('user_id', $user->id)->where('key', $key)->first(), $user, $w['rules'], 0);

                continue;
            }
            $n->fill($row + ['closed_at' => null]);
            $n->isDirty() && $n->save();
            foreach ($w['rules'] as $rule) {
                if ($rule->repeat_days && ! $n->archived_at && $n->repeats < $rule->repeat_max && $n->told_at->copy()->max($rule->since)->addDays($rule->repeat_days)->isPast()
                    && Notice::whereKey($n->id)->where('repeats', $n->repeats)->update(['repeats' => $n->repeats + 1, 'told_at' => now(), 'read_at' => null])) {
                    self::hand($n->refresh(), $user, [$rule], $n->repeats);
                }
            }
        }
        // Paid, done, renewed or moved to another date: nothing more is said about it
        Notice::where('user_id', $user->id)->whereNull('closed_at')->whereNotIn('key', array_map('strval', array_keys($wanted)))->update(['closed_at' => now()]);
    }

    private static function want(array &$wanted, array $f, string $key, NotifyRule $rule, bool $up = false): void
    {
        $wanted[$key] ??= $f + ['bell' => false, 'rules' => [], 'up' => $up];
        $wanted[$key]['bell'] = $wanted[$key]['bell'] || in_array('bell', $rule->channels);
        $wanted[$key]['rules'][] = $rule;
    }

    /** @return Collection<string, Collection<int, NotifyRule>> */
    public static function rules(): Collection
    {
        return NotifyRule::where('active', true)->orderByDesc('builtin')->orderBy('id')->get()->groupBy('type');
    }

    /** Puts a notification on its way by email and phone, once for each channel however many rules ask for it. */
    private static function hand(Notice $n, User $user, array $rules, int $round): void
    {
        $when = [];
        foreach ($rules as $rule) {
            foreach (array_diff($rule->channels, ['bell']) as $channel) {
                $at = self::moment($rule->timing);
                $when[$channel] = isset($when[$channel]) ? $when[$channel]->min($at) : $at;
            }
        }
        foreach ($when as $channel => $at) {
            if (in_array($n->category, $user->notify_mutes[$channel] ?? [])) {
                continue;
            }
            NoticeSend::query()->toBase()->insertOrIgnore(['notice_id' => $n->id, 'user_id' => $user->id, 'channel' => $channel, 'event_key' => "$n->id:$channel:$round", 'status' => 'queued', 'next_at' => $at, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public static function moment(string $timing): Carbon
    {
        $now = now();
        [$from, $to] = config('notify.day');
        if ($timing === 'digest') {
            $at = $now->copy()->setTime(config('notify.digest_hour'), 0);

            return $at->isPast() ? $at->addDay() : $at;
        }
        if ($timing === 'day' && ($now->hour < $from || $now->hour >= $to)) {
            return $now->copy()->addDays($now->hour >= $to ? 1 : 0)->setTime($from, 0);
        }

        return $now->copy();
    }

    /* ── Every few minutes ── */

    public static function tick(): void
    {
        $lock = Cache::lock('notices', 600);
        if (! $lock->get()) {
            return;
        }
        try {
            $rules = self::rules();
            $wrong = null;
            foreach (User::where('status', 'active')->with('accessRole')->get()->filter->isActive() as $user) {
                try {
                    self::sync($user, $rules);
                } catch (\Throwable $e) {
                    $wrong = $e; // one person's trouble must not keep the others from being told
                }
            }
            self::deliver();
            if ($wrong) {
                throw $wrong;
            }
        } finally {
            $lock->release();
        }
    }

    /** Without a scheduled job, the open dashboard does the work every five minutes. */
    public static function lend(): void
    {
        if (! Jobs::alive() && Cache::add('notices-lend', 1, 300)) {
            defer(fn () => Jobs::run('notifications'), 'notices');
        }
    }

    public static function deliver(): void
    {
        $due = NoticeSend::with(['notice', 'user.accessRole'])->where('status', 'queued')->where('next_at', '<=', now())->orderBy('id')->limit(2000)->get();
        foreach ($due->groupBy(fn ($s) => $s->channel.'|'.$s->user_id) as $group) {
            // Things can change between the event and this moment
            $send = $group->filter(function (NoticeSend $s) {
                $why = match (true) {
                    ! $s->user?->isActive() => 'This person has no access any more.',
                    (bool) $s->notice->closed_at => 'It was settled before it was sent.',
                    (bool) ($s->notice->read_at || $s->notice->archived_at) => 'It was already seen in the dashboard.',
                    default => null,
                };
                $why && $s->update(['status' => 'skipped', 'error' => $why]);

                return ! $why;
            });
            if ($send->isNotEmpty()) {
                $send->first()->channel === 'email' ? self::mail($send) : self::push($send);
            }
        }
    }

    private static function mail(Collection $send): void
    {
        $user = $send->first()->user;
        $account = EmailAccount::main();
        if (! $account) {
            NoticeSend::whereKey($send->modelKeys())->update(['status' => 'failed', 'error' => 'No mailbox is connected.', 'updated_at' => now()]);

            return;
        }
        $n = $send->count();
        $rows = $send->map(fn ($s) => $s->notice)->sortBy(fn ($x) => ['bad' => 0, 'warn' => 1, 'info' => 2][$x->tone] ?? 3)->take(40)->map(fn ($x) => '<p style="margin:0 0 16px"><a href="'.e(url($x->url)).'" style="font-weight:bold;color:#6756e8;text-decoration:none">'.e($x->title).'</a><br>'.e($x->sub).'</p>')->implode('');
        $html = EmailDesign::fill(EmailDesign::html(EmailDesign::starter(['head' => $n === 1 ? 'Something needs your attention' : "$n things need your attention", 'blocks' => ['message']])),
            ['our_name' => Mailroom::ourName(), 'message' => new HtmlString($rows.($n > 40 ? '<p style="margin:0 0 16px">And '.($n - 40).' more.</p>' : '').'<p style="margin:24px 0 0;font-size:13px">You can choose which of these emails you get: <a href="'.e(route('admin.notices.index').'#settings').'" style="color:#6756e8">notification settings</a></p>')] + Mailroom::footer(null));
        // The subject stays general, because subjects show on locked phones and in the sending log
        DB::transaction(function () use ($send, $user, $account, $html, $n) {
            $ids = $send->modelKeys();
            $m = Mailroom::queue(['kind' => 'team', 'event_key' => 'team:'.$ids[0].':'.$send->first()->attempts, 'account_id' => $account->id, 'to_email' => $user->email, 'to_name' => $user->name, 'title' => Mailroom::ourName().': '.($n === 1 ? 'one thing needs' : "$n things need").' your attention', 'html' => $html]);
            NoticeSend::whereKey($ids)->update(['status' => 'sent', 'message_id' => $m?->id, 'sent_at' => now(), 'error' => null, 'updated_at' => now()]);
        });
    }

    private static function push(Collection $send): void
    {
        [$state, $why] = Push::wake($send->first()->user, $send->contains(fn ($s) => $s->notice->tone === 'bad'));
        foreach ($send as $s) {
            $wait = $state === 'retry' ? (config('notify.push_retry')[$s->attempts] ?? null) : null;
            $s->update(['attempts' => $s->attempts + 1, 'error' => $why] + match (true) {
                $state === 'sent' => ['status' => 'sent', 'sent_at' => now()], (bool) $wait => ['next_at' => now()->addMinutes($wait)], default => ['status' => 'failed'],
            });
        }
    }

    /** Finished notifications go after a while; open ones always stay. */
    public static function cleanUp(): void
    {
        $old = now()->subDays(config('notify.keep_days'));
        Notice::where('closed_at', '<', $old)->delete();
        DB::table('job_failures')->where('created_at', '<', $old)->delete();
    }
}
