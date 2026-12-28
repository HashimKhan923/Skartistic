<?php

namespace App\Http\Controllers\Admin\Team;

use App\Http\Controllers\Controller;
use App\Models\Backup;
use App\Models\BackupPlan;
use App\Models\BackupRestore;
use App\Models\Setting;
use App\Support\Approvals;
use App\Support\Audit;
use App\Support\Vault;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class BackupController extends Controller
{
    public function index(Request $request)
    {
        Vault::closeStuck();
        $f = $request->validate(['kind' => ['nullable', Rule::in(array_keys(config('ops.backup_kinds')))], 'status' => 'nullable|in:success,failed,running']);
        $plans = BackupPlan::with(['last', 'lastGood'])->orderBy('id')->get();

        return view('admin.ops.backups', [
            'plans' => $plans, 'filters' => $f, 'used' => Vault::used(), 'limit' => Vault::limit(), 'problems' => Vault::problems(),
            'last' => Backup::where('kind', 'database')->where('status', 'success')->latest('started_at')->first(), 'next' => $plans->map->next->filter()->sort()->first(),
            'cron' => ($seen = Cache::get('scheduler-seen')) && $seen > now()->subHour()->timestamp,
            'backups' => Backup::with(['plan:id,name', 'creator:id,name'])->when($f['kind'] ?? null, fn ($q, $v) => $q->where('kind', $v))->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->latest('started_at')->latest('id')->paginate(20)->withQueryString(),
            'restores' => BackupRestore::with(['backup', 'requester:id,name'])->latest('id')->limit(10)->get(),
        ]);
    }

    public function plan(Request $request, ?int $plan = null)
    {
        $plan = $plan ? BackupPlan::findOrFail($plan) : new BackupPlan(['kind' => 'external']);
        $data = $request->validate([
            'name' => [$plan->isExternal() ? 'required' : 'exclude', 'string', 'max:255'], 'location' => [$plan->isExternal() ? 'required' : 'exclude', 'string', 'max:255'],
            'frequency' => ['required', Rule::in(array_keys(config('ops.frequencies')))], 'time' => [$plan->isExternal() ? 'exclude' : 'required', 'date_format:H:i'],
            'keep' => [$plan->isExternal() ? 'exclude' : 'required', 'integer', 'min:1', 'max:60'], 'alert_days' => 'required|integer|min:1|max:120', 'active' => 'nullable|boolean',
        ]);
        $plan->fill($data + ['time' => '00:00', 'keep' => 1]);
        $plan->active = $request->boolean('active', ! $plan->exists);
        $plan->save();

        return back()->with('success', $plan->name.' was saved.');
    }

    public function limit(Request $request)
    {
        Setting::set('backup_limit_gb', $request->validate(['limit' => 'required|numeric|min:0.1|max:1000'])['limit']);

        return back()->with('success', 'Storage limit saved.');
    }

    /** The page answers at once; the work goes on after it. */
    public function run(int $plan)
    {
        $backup = Vault::start(BackupPlan::findOrFail($plan), 'manual');
        dispatch(fn () => Vault::make($backup))->afterResponse();

        return redirect()->route('admin.backups.show', $backup)->with('success', $backup->number.' has started. This page updates by itself.');
    }

    /** A backup made by another system, reported by someone who looked. */
    public function record(Request $request, int $plan)
    {
        $plan = BackupPlan::where('kind', 'external')->findOrFail($plan);
        $data = $request->validate(['status' => 'required|in:success,failed', 'made_at' => 'required|date|before_or_equal:now', 'size_mb' => 'nullable|numeric|min:0|max:10000000', 'note' => 'required|string|max:500'], ['note.required' => 'Say where you saw it.']);
        $backup = new Backup(['plan_id' => $plan->id, 'kind' => 'external', 'source' => 'record', 'started_at' => $data['made_at'], 'location' => $plan->location, 'created_by' => $request->user()->id]);
        $good = $data['status'] === 'success';
        $backup->forceFill(['status' => $data['status'], 'finished_at' => $data['made_at'], 'size' => isset($data['size_mb']) ? (int) ($data['size_mb'] * 1048576) : null, 'verified' => $good ?: null, 'verified_at' => $good ? now() : null, 'check_note' => $good ? 'Checked by hand: '.$data['note'] : null, 'error' => $good ? null : $data['note']])->save();

        return back()->with('success', $backup->number.' was recorded.');
    }

    public function show(int $backup)
    {
        $backup = Backup::with(['plan', 'creator:id,name', 'restores' => fn ($q) => $q->with(['requester:id,name', 'approver:id,name', 'runner:id,name', 'safety'])])->findOrFail($backup);

        return view('admin.ops.backup', ['backup' => $backup, 'by' => \App\Models\User::find($backup->downloaded_by)]);
    }

    public function check(Request $request, int $backup)
    {
        $backup = Backup::findOrFail($backup);
        if ($backup->status !== 'success' || ! $backup->isHere()) {
            throw new \DomainException('This copy is not on the server, so it cannot be checked here.');
        }
        $ok = $request->validate(['what' => 'required|in:check,test'])['what'] === 'check' ? Vault::recheck($backup) : Vault::test($backup);

        return back()->with($ok ? 'success' : 'error', $ok ? ($request->input('what') === 'check' ? $backup->check_note : $backup->test_note).'.' : ($request->input('what') === 'check' ? $backup->check_note : $backup->test_note));
    }

    public function download(int $backup)
    {
        $backup = Backup::findOrFail($backup);
        abort_unless($backup->status === 'success' && $backup->isHere(), 404);
        $backup->forceFill(['downloaded_at' => now(), 'downloaded_by' => auth()->id()])->saveQuietly();
        Audit::record('downloaded', $backup, $backup->number.' '.config('ops.backup_kinds')[$backup->kind]);

        return response()->download($backup->path(), $backup->number.'-'.$backup->kind.'-'.$backup->started_at->format('Y-m-d').($backup->kind === 'database' ? '.sql.gz' : '.zip'), ['X-Content-Type-Options' => 'nosniff', 'Content-Type' => 'application/octet-stream']);
    }

    /** Asks for a restoration. Nothing is changed here. */
    public function restore(Request $request, int $backup)
    {
        $backup = Backup::findOrFail($backup);
        $data = $request->validate(['reason' => 'required|string|max:500'], ['reason.required' => 'Say why it has to be restored.']);
        if (! $backup->canRestore()) {
            throw new \DomainException('This backup cannot be restored from here.');
        }
        if (BackupRestore::where('status', 'running')->exists() || $backup->restores()->get()->contains(fn ($r) => $r->status === 'waiting' || $r->isUsable())) {
            throw new \DomainException('A restoration is already open.');
        }
        $restore = BackupRestore::create(['backup_id' => $backup->id, 'reason' => $data['reason'], 'requested_by' => $request->user()->id]);

        return back()->with('success', Approvals::run('restore', $restore, 'Restore '.$backup->number.' ('.strtolower(config('ops.backup_kinds')[$backup->kind]).' of '.$backup->started_at->format('j M Y, H:i').')', [], $data['reason'], ! $request->user()->allowed('backups.approve')));
    }

    /** The authorised restoration itself. It asks for the password again, because it replaces live data. */
    public function execute(Request $request, int $restore)
    {
        $restore = BackupRestore::with('backup')->findOrFail($restore);
        $request->validate(['confirm' => 'required|in:RESTORE', 'password' => 'required|current_password'], ['confirm.in' => 'Type RESTORE in capital letters.', 'password.current_password' => 'The password is not right.']);
        $restore = Vault::restore($restore);

        return redirect()->route('admin.backups.show', $restore->backup_id)->with($restore->status === 'done' ? 'success' : 'error', $restore->status === 'done' ? 'Restored. '.$restore->result : 'The restoration failed. '.$restore->result);
    }
}
