<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\Setting;
use App\Support\Approvals;
use Illuminate\Http\Request;

/** Approvers see every request; everyone else sees their own. */
class ApprovalController extends Controller
{
    private function visible()
    {
        $user = auth()->user();

        return Approval::with(['requester', 'decider'])->when(! $user->allowed('approvals.approve'), fn ($q) => $q->where('requested_by', $user->id));
    }

    public function index(Request $request)
    {
        $status = $request->query('status', 'pending');
        $status = array_key_exists($status, Approval::STATUSES) ? $status : 'all';

        return view('admin.access.approvals', [
            'approvals' => $this->visible()->when($status !== 'all', fn ($q) => $q->where('status', $status))->latest('id')->paginate(20)->withQueryString(),
            'status'    => $status,
            'counts'    => $this->visible()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'rules'     => Approvals::rules(),
        ]);
    }

    public function show(int $approval)
    {
        $approval = $this->visible()->with(['comments.user', 'subject'])->findOrFail($approval);

        return view('admin.access.approval', ['approval' => $approval, 'canDecide' => $approval->status === 'pending' && Approvals::canDecide(auth()->user(), $approval)]);
    }

    public function decide(Request $request, int $approval)
    {
        $data = $request->validate(['decision' => 'required|in:approve,reject', 'comment' => 'nullable|required_if:decision,reject|string|max:2000'], ['comment.required_if' => 'Say why you are rejecting it.']);
        $done = Approvals::decide($this->visible()->findOrFail($approval), $request->user(), $data['decision'] === 'approve', $data['comment'] ?? null);

        return redirect()->route('admin.approvals.show', $done)->with($done->status === 'failed' ? 'error' : 'success', $done->status === 'failed' ? $done->outcome : $done->label.': '.strtolower(Approval::STATUSES[$done->status]).'.');
    }

    public function comment(Request $request, int $approval)
    {
        $data = $request->validate(['body' => 'required|string|max:2000']);
        $this->visible()->findOrFail($approval)->comments()->create($data + ['user_id' => $request->user()->id]);

        return back()->with('success', 'Comment added.');
    }

    public function cancel(Request $request, int $approval)
    {
        $changed = Approval::where('requested_by', $request->user()->id)->where('status', 'pending')->whereKey($approval)->first();
        abort_unless($changed, 404);
        $changed->update(['status' => 'cancelled', 'decided_at' => now()]);

        return redirect()->route('admin.approvals.index')->with('success', 'Request cancelled.');
    }

    public function rules(Request $request)
    {
        $rules = array_map(fn ($key) => $request->boolean("rules.$key"), array_combine($keys = array_keys(config('access.approvals')), $keys));
        Setting::set('approval_rules', json_encode($rules));

        return back()->with('success', 'Approval rules saved.');
    }
}
