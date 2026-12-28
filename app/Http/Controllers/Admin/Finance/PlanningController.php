<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Models\FixedAsset;
use App\Models\LedgerAccount;
use App\Models\Project;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Finance;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Budgets and fixed assets. */
class PlanningController extends Controller
{
    private function month(Request $request): Carbon
    {
        return Carbon::parse(($request->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? today()->format('Y-m')).'-01');
    }

    public function budgets(Request $request)
    {
        $month = $this->month($request);

        return view('admin.finance.budgets', [
            'month' => $month, 'monthly' => Budget::with(['account.parent', 'project'])->whereDate('month', $month)->get(), 'whole' => Budget::with(['account.parent', 'project'])->whereNull('month')->get(),
            'categories' => LedgerAccount::with('parent')->where('group', 'expense')->where('is_active', true)->orderBy('id')->get(), 'projects' => Project::orderBy('name')->get(['id', 'name']),
            'earlier' => Budget::whereDate('month', $month->copy()->subMonthNoOverflow())->exists(),
        ]);
    }

    public function saveBudget(Request $request, ?Budget $budget = null)
    {
        $data = $request->validate(['month' => 'nullable|required_without:project_id|date_format:Y-m', 'account_id' => ['nullable', Rule::exists('ledger_accounts', 'id')->where('group', 'expense')], 'project_id' => 'nullable|exists:projects,id', 'currency' => ['required', Rule::in(config('documents.currencies'))], 'amount' => 'required|numeric|min:0.01|max:9999999999'], ['month.required_without' => 'Choose a month, or a project for its whole budget.']);
        $data = ['month' => ! empty($data['month']) ? $data['month'].'-01' : null, 'account_id' => $data['account_id'] ?? null, 'project_id' => $data['project_id'] ?? null] + $data;
        $same = Budget::where(array_intersect_key($data, array_flip(['account_id', 'project_id', 'currency'])))->when($data['month'], fn ($q, $m) => $q->whereDate('month', $m), fn ($q) => $q->whereNull('month'))->when($budget?->exists, fn ($q) => $q->whereKeyNot($budget->id))->exists();
        if ($same) {
            throw ValidationException::withMessages(['amount' => 'There is already a budget for this. Change that one instead.']);
        }
        $budget?->exists ? $budget->update($data) : Budget::create($data);

        return back()->with('success', 'Budget saved.');
    }

    public function deleteBudget(Budget $budget)
    {
        $budget->delete();

        return back()->with('success', 'Budget deleted.');
    }

    public function copyBudgets(Request $request)
    {
        $month = $this->month($request);
        $made = 0;
        foreach (Budget::whereDate('month', $month->copy()->subMonthNoOverflow())->get() as $b) {
            $keys = $b->only(['account_id', 'project_id', 'currency']);
            if (! Budget::where($keys)->whereDate('month', $month)->exists()) {
                Budget::create($keys + ['month' => $month, 'amount' => $b->amount]);
                $made++;
            }
        }

        return back()->with('success', $made ? $made.' copied from the month before.' : 'Everything from the month before is already here.');
    }

    /* ── Fixed assets ── */

    public function assets(Request $request)
    {
        Finance::catchUp();
        $f = $request->validate(['q' => 'nullable|string|max:100', 'show' => 'nullable|in:gone']);
        $assets = FixedAsset::with('holder')->when($f['q'] ?? null, function ($q, $v) {
            $like = '%'.addcslashes($v, '%_\\').'%';
            $q->where(fn ($w) => collect(['name', 'category', 'serial'])->each(fn ($c) => $w->orWhere($c, 'like', $like)));
        })->when(($f['show'] ?? '') === 'gone', fn ($q) => $q->whereNotNull('disposed_on'), fn ($q) => $q->whereNull('disposed_on'))->orderBy('name')->paginate(30)->withQueryString();

        return view('admin.finance.assets', ['assets' => $assets, 'filters' => $f]);
    }

    public function assetForm()
    {
        return view('admin.finance.asset-form', ['people' => $this->people(), 'vendors' => Vendor::where('status', 'active')->orderBy('name')->get(['id', 'name'])]);
    }

    private function people()
    {
        return User::where('status', 'active')->orderBy('name')->get(['id', 'name']);
    }

    private function details(): array
    {
        return ['name' => 'required|string|max:255', 'category' => 'nullable|string|max:60', 'serial' => 'nullable|string|max:120', 'assigned_to' => 'nullable|exists:users,id', 'condition' => ['required', Rule::in(array_keys(config('finance.conditions')))], 'warranty_until' => 'nullable|date', 'notes' => 'nullable|string|max:5000'];
    }

    public function storeAsset(Request $request)
    {
        $data = $request->validate($this->details() + ['how' => 'required|in:purchase,owned', 'vendor_id' => 'nullable|exists:vendors,id', 'currency' => ['required', Rule::in(config('documents.currencies'))], 'price' => 'required|numeric|min:0.01|max:9999999999', 'purchased_on' => 'required|date|before_or_equal:today', 'life_months' => 'nullable|integer|min:1|max:600', 'salvage' => 'nullable|numeric|min:0|lt:price'], ['salvage.lt' => 'The value at the end must be lower than the price.']);
        $data['salvage'] ??= 0;
        $asset = Finance::addAsset($data);

        return redirect()->route('admin.finance.assets.show', $asset)->with('success', $asset->name.' was added.'.($data['how'] === 'purchase' ? ' Its price is now waiting under Payables until you record the payment.' : ''));
    }

    public function asset(FixedAsset $asset)
    {
        return view('admin.finance.asset', ['asset' => $asset->load(['holder', 'logs.expense', 'expense']), 'people' => $this->people(), 'accounts' => IncomeController::accounts()->where('currency', $asset->currency)]);
    }

    public function updateAsset(Request $request, FixedAsset $asset)
    {
        $asset->update($request->validate($this->details()));

        return back()->with('success', 'Asset saved.');
    }

    public function logAsset(Request $request, FixedAsset $asset)
    {
        $asset->logs()->create($request->validate(['date' => 'required|date', 'note' => 'required|string|max:500']) + ['created_by' => $request->user()->id]);

        return back()->with('success', 'Added to the history.');
    }

    public function disposeAsset(Request $request, FixedAsset $asset)
    {
        Finance::disposeAsset($asset, $request->validate(['date' => 'required|date|before_or_equal:today|after_or_equal:'.$asset->purchased_on->toDateString(), 'amount' => 'nullable|numeric|min:0', 'account_id' => ['nullable', Rule::requiredIf($request->input('amount') > 0), Rule::exists('ledger_accounts', 'id')->whereNotNull('kind')], 'notes' => 'nullable|string|max:2000'], ['account_id.required' => 'Choose where the money went.']));

        return back()->with('success', $asset->name.' was taken off the books.');
    }

    public function removeAsset(Request $request, FixedAsset $asset)
    {
        Finance::removeAsset($asset, $request->validate(['reason' => 'required|string|max:255'])['reason']);

        return redirect()->route('admin.finance.assets.index')->with('success', $asset->name.' was removed and its entries were reversed.');
    }
}
