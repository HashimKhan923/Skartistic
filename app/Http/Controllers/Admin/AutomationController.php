<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailAccount;
use App\Models\NoticeSend;
use App\Models\NotifyRule;
use App\Models\PushDevice;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit;
use App\Support\Health;
use App\Support\Jobs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The rules behind the notifications, and the state of everything that runs by itself. */
class AutomationController extends Controller
{
    public function index()
    {
        return view('admin.notices.rules', ['rules' => NotifyRule::orderByDesc('builtin')->orderBy('id')->get()->groupBy('type'), 'people' => User::pluck('name', 'id'), 'roles' => Role::pluck('name', 'id')]);
    }

    public function create(Request $request)
    {
        $type = $request->validate(['type' => ['nullable', Rule::in(array_keys(config('notify.types')))]])['type'] ?? 'invoice.late';

        return $this->form(new NotifyRule(['type' => $type, 'name' => '', 'channels' => ['bell']]));
    }

    public function edit(int $rule)
    {
        return $this->form(NotifyRule::findOrFail($rule));
    }

    private function form(NotifyRule $r)
    {
        return view('admin.notices.rule', ['r' => $r, 'people' => User::where('status', 'active')->orderBy('name')->get(['id', 'name']), 'roles' => Role::orderBy('name')->get(['id', 'name']), 'mailbox' => (bool) EmailAccount::main(), 'devices' => PushDevice::distinct()->count('user_id')]);
    }

    public function store(Request $request)
    {
        return $this->save($request, new NotifyRule);
    }

    public function update(Request $request, int $rule)
    {
        return $this->save($request, NotifyRule::findOrFail($rule));
    }

    private function save(Request $request, NotifyRule $r)
    {
        $data = $request->validate([
            'type' => [$r->exists ? 'exclude' : 'required', Rule::in(array_keys(config('notify.types')))], 'name' => ['nullable', 'string', 'max:150'], 'active' => 'nullable|boolean', 'urgent' => 'nullable|boolean',
            'audience' => 'required|in:all,mine,roles,people', 'role_ids' => 'nullable|array', 'role_ids.*' => Rule::exists('roles', 'id'), 'user_ids' => 'nullable|array', 'user_ids.*' => Rule::exists('users', 'id'),
            'days' => 'nullable|string|max:60', 'min_amount' => 'nullable|numeric|min:0|max:99999999999', 'channels' => 'required|array', 'channels.*' => Rule::in(array_keys(config('notify.channels'))), 'timing' => ['required', Rule::in(array_keys(config('notify.timing')))],
            'repeat_days' => 'nullable|integer|min:1|max:90', 'repeat_max' => 'nullable|integer|min:1|max:50', 'up_hours' => 'nullable|required_with:up_audience|integer|min:1|max:720', 'up_audience' => 'nullable|in:roles,people', 'up_role_ids' => 'nullable|array', 'up_role_ids.*' => Rule::exists('roles', 'id'), 'up_user_ids' => 'nullable|array', 'up_user_ids.*' => Rule::exists('users', 'id'),
        ], ['channels.required' => 'Choose at least one way to tell people. To stop these notifications, switch the rule off.']);
        $meta = config('notify.types')[$r->type ?? $data['type']];
        $list = function (string $who, string $key) use ($data) {
            $ids = match ($who) {
                'roles' => $data[$key.'role_ids'] ?? [], 'people' => $data[$key.'user_ids'] ?? [], default => null,
            };
            if ($ids === []) {
                throw ValidationException::withMessages([$key.'audience' => $who === 'roles' ? 'Tick at least one role.' : 'Tick at least one person.']);
            }

            return $ids === null ? null : array_values(array_map('intval', $ids));
        };
        if ($data['audience'] === 'mine' && empty($meta['mine'])) {
            throw ValidationException::withMessages(['audience' => 'This kind of event has no single responsible person.']);
        }
        $days = null;
        if (isset($meta['days'])) {
            $days = array_values(array_unique(array_filter(array_map('intval', preg_split('/\D+/', $data['days'] ?? '', -1, PREG_SPLIT_NO_EMPTY)), fn ($d) => $d <= 60)));
            rsort($days);
            $days ?: throw ValidationException::withMessages(['days' => 'Write how many days before, up to 60. For example 7, 1.']);
        }
        if (in_array('email', $data['channels']) && ! in_array('email', $r->channels) && ! EmailAccount::main()) {
            throw ValidationException::withMessages(['channels' => 'Connect a mailbox first. Without one no email can leave.']);
        }
        $up = ! empty($data['up_audience']) && ! empty($meta['up']);
        $r->fill(['name' => ($data['name'] ?? '') ?: $meta[0], 'audience' => $data['audience'], 'audience_ids' => $list($data['audience'], ''), 'days' => $days, 'urgent' => $request->boolean('urgent'), 'min_amount' => ! empty($meta['amount']) ? ($data['min_amount'] ?? null) : null,
            'channels' => array_values(array_unique($data['channels'])), 'timing' => $data['timing'], 'repeat_days' => $data['repeat_days'] ?? null, 'repeat_max' => $data['repeat_max'] ?? 3, 'active' => $request->boolean('active'),
            'up_hours' => $up ? $data['up_hours'] : null, 'up_audience' => $up ? $data['up_audience'] : null, 'up_ids' => $up ? $list($data['up_audience'], 'up_') : null] + ($r->exists ? [] : ['type' => $data['type']]));
        $r->exists || $r->forceFill(['created_by' => $request->user()->id]);
        $r->save();

        return redirect()->to(route('admin.automation.rules.index').'#'.str_replace('.', '-', $r->type))->with('success', 'Rule saved.');
    }

    public function toggle(int $rule)
    {
        $r = NotifyRule::findOrFail($rule);
        $r->update(['active' => ! $r->active]);

        return back()->with('success', $r->name.': '.($r->active ? 'on' : 'off').'.');
    }

    public function destroy(int $rule)
    {
        $r = NotifyRule::findOrFail($rule);
        if ($r->builtin) {
            throw new \DomainException('This is the basic rule for its kind of event. Switch it off instead.');
        }
        $r->delete();

        return redirect()->route('admin.automation.rules.index')->with('success', 'Rule deleted.');
    }

    /* ── System health ── */

    public function health(Request $request)
    {
        $f = $request->validate(['status' => 'nullable|in:queued,sent,failed,skipped', 'channel' => 'nullable|in:email,push']);

        return view('admin.notices.health', [
            'checks' => Health::checks(), 'jobs' => Jobs::states(), 'queues' => Health::queues(), 'alive' => Jobs::alive(), 'failures' => DB::table('job_failures')->latest('id')->limit(10)->get(), 'labels' => array_map(fn ($j) => $j[0], Jobs::all()), 'filters' => $f,
            'sends' => NoticeSend::with(['notice:id,type,category', 'user:id,name', 'message:id,status,error,sent_at'])->when($f['channel'] ?? null, fn ($q, $v) => $q->where('channel', $v))
                ->when($f['status'] ?? null, fn ($q, $v) => $v === 'failed' ? $q->where(fn ($w) => $w->where('status', 'failed')->orWhereHas('message', fn ($m) => $m->whereIn('status', ['failed', 'bounced']))) : $q->where('status', $v))->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function runJob(Request $request, string $job)
    {
        abort_unless(isset(Jobs::all()[$job]), 404);
        set_time_limit(300);
        $ok = Jobs::run($job);
        Audit::record('job_run', null, Jobs::all()[$job][0]);

        return back()->with($ok ? 'success' : 'error', $ok ? 'The job ran without a problem.' : 'The job failed. The reason is in the list below.');
    }

    /** Sends once more what failed. A new attempt is a new email, so the log keeps both. */
    public function retry(int $send)
    {
        $s = NoticeSend::with('message')->findOrFail($send);
        if ($s->status !== 'failed' && ! in_array($s->message?->status, ['failed', 'bounced'])) {
            throw new \DomainException('This one did not fail.');
        }
        $s->update(['status' => 'queued', 'attempts' => $s->attempts + 1, 'next_at' => now(), 'error' => null, 'message_id' => null]);
        defer(fn () => \App\Support\Notices::deliver());

        return back()->with('success', 'It is tried again now. Reload in a moment.');
    }
}
