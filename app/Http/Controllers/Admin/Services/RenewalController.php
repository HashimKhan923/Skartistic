<?php

namespace App\Http\Controllers\Admin\Services;

use App\Models\Renewal;
use App\Models\RenewalRecord;
use App\Models\Setting;
use App\Support\Maintenance;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RenewalController extends DeskController
{
    private function find(int $id): Renewal
    {
        return Renewal::visibleTo(auth()->user())->findOrFail($id);
    }

    public function index(Request $request)
    {
        $f = $request->validate(['q' => 'nullable|string|max:100', 'type' => ['nullable', Rule::in(array_keys(config('work.renewal_types')))], 'show' => 'nullable|in:soon,expired,cancelled']);
        $user = $request->user();
        $seen = fn () => Renewal::visibleTo($user);
        $active = fn () => $seen()->where('status', 'active');
        $list = $seen()->with(['client:id,name', 'vendor:id,name', 'latest.expense.asset'])
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('name', 'like', $this->like($v))->orWhereHas('client', fn ($c) => $c->where('name', 'like', $this->like($v)))->orWhereHas('vendor', fn ($c) => $c->where('name', 'like', $this->like($v)))))
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v));
        match ($f['show'] ?? '') {
            'soon'      => $list->where('status', 'active')->whereDate('expires_on', '>=', today())->whereDate('expires_on', '<=', today()->addDays(30)),
            'expired'   => $list->where('status', 'active')->whereDate('expires_on', '<', today()),
            'cancelled' => $list->where('status', 'cancelled'),
            default     => $list->where('status', 'active'),
        };
        $bills = RenewalRecord::with('expense')->whereIn('renewal_id', $seen()->select('renewals.id'))->whereNotNull('expense_id')->get()->pluck('expense')->filter();

        return view('admin.desk.renewals', [
            'renewals' => $list->orderBy('expires_on')->paginate(25)->withQueryString(), 'filters' => $f, 'sensitive' => $user->allowed('renewals.sensitive'),
            'soon' => $active()->whereDate('expires_on', '>=', today())->whereDate('expires_on', '<=', today()->addDays(30))->count(), 'expired' => $active()->whereDate('expires_on', '<', today())->count(),
            'ahead' => $active()->where('paid_by', 'company')->whereDate('expires_on', '<=', today()->addDays(90))->groupBy('currency')->selectRaw('currency, sum(cost) as amount')->toBase()->pluck('amount', 'currency')->filter(),
            'unpaid' => $bills->groupBy('currency')->map(fn ($g) => $g->sum('balance'))->filter(), 'reminders' => Maintenance::reminderDays(),
        ]);
    }

    public function create(Request $request)
    {
        return $this->form(new Renewal(['client_id' => $request->integer('client') ?: null, 'project_id' => $request->integer('project') ?: null]));
    }

    public function edit(int $renewal)
    {
        return $this->form($this->find($renewal));
    }

    private function form(Renewal $renewal)
    {
        return view('admin.desk.renewal-form', ['renewal' => $renewal, 'sensitive' => auth()->user()->allowed('renewals.sensitive')] + $this->lists($renewal));
    }

    private static function days(array $chosen): array
    {
        $days = array_map('intval', $chosen);
        rsort($days);

        return array_values(array_unique($days));
    }

    private function data(Request $request, Renewal $renewal): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255', 'type' => ['required', Rule::in(array_keys(config('work.renewal_types')))], 'client_id' => 'nullable|integer', 'project_id' => 'nullable|integer',
            'expires_on' => 'required|date|after:2000-01-01|before:2100-01-01', 'currency' => ['required', Rule::in(config('documents.currencies'))], 'cost' => 'nullable|numeric|min:0|max:9999999999', 'paid_by' => 'required|in:company,client', 'status' => 'required|in:active,cancelled',
            'own_reminders' => 'nullable|boolean', 'reminders' => 'nullable|array', 'reminders.*' => [Rule::in(array_keys(config('work.reminders')))], 'notes' => 'nullable|string|max:5000',
        ] + $this->cycleRules() + $this->vendorRules());
        $data['auto_renew'] = $request->boolean('auto_renew');
        $data['reminders'] = $request->boolean('own_reminders') ? self::days($data['reminders'] ?? []) : null;
        unset($data['own_reminders']);
        if (! $request->user()->allowed('renewals.sensitive')) {
            unset($data['cost'], $data['currency']);
        }

        return $this->link($request, $this->vendor($request, $this->cycle($data), $renewal, 'provider'), $renewal);
    }

    public function store(Request $request)
    {
        $renewal = Renewal::create($this->data($request, new Renewal));

        return redirect()->route('admin.renewals.show', $renewal)->with('success', $renewal->name.' was added.');
    }

    public function show(int $renewal)
    {
        $renewal = $this->find($renewal)->load(['client', 'project', 'vendor', 'files.uploader', 'records.expense.asset', 'records.confirmer', 'latest.expense.asset']);

        return view('admin.desk.renewal', ['renewal' => $renewal, 'sensitive' => auth()->user()->allowed('renewals.sensitive'), 'next' => Maintenance::step($renewal->expires_on, $renewal->every, $renewal->unit)]);
    }

    public function update(Request $request, int $renewal)
    {
        $renewal = $this->find($renewal);
        $renewal->update($this->data($request, $renewal));

        return redirect()->route('admin.renewals.show', $renewal)->with('success', 'Saved.');
    }

    public function confirm(Request $request, int $renewal)
    {
        $renewal = $this->find($renewal);
        $data = $request->validate([
            'from_date' => 'required|date_format:Y-m-d', 'to_date' => 'required|date|before:2100-01-01', 'renewed_on' => 'required|date|before_or_equal:today', 'cost' => 'nullable|numeric|min:0|max:9999999999',
            'confirmation' => 'required|in:provider,manual', 'reference' => 'required_if:confirmation,provider|nullable|string|max:120', 'sure' => 'accepted',
        ], ['reference.required_if' => 'Enter the number or email reference that the provider gave you.', 'sure.accepted' => 'Confirm that the provider really renewed it.']);
        if (! $request->user()->allowed('renewals.sensitive')) {
            $data['cost'] = $renewal->cost;
        }
        $record = Maintenance::renew($renewal, $data);

        return back()->with('success', $renewal->name.' is renewed until '.$record->to_date->format('j M Y').'.'.($record->expense ? ' '.$record->expense->number.' was added to Expenses as unpaid.' : ''));
    }

    public function undo(int $renewal)
    {
        Maintenance::undo($renewal = $this->find($renewal));

        return back()->with('success', 'The last renewal was undone.');
    }

    /** General reminder days, used by every item without its own. */
    public function reminders(Request $request)
    {
        $data = $request->validate(['reminders' => 'nullable|array', 'reminders.*' => [Rule::in(array_keys(config('work.reminders')))]]);
        Setting::set('renewal_reminders', json_encode(self::days($data['reminders'] ?? [])));

        return back()->with('success', 'Reminder days saved.');
    }

    public function destroy(int $renewal)
    {
        $renewal = $this->find($renewal);
        $renewal->delete();

        return redirect()->route('admin.renewals.index')->with('success', $renewal->name.' was deleted.');
    }
}
