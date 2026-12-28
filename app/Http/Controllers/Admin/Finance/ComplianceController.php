<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ComplianceItem;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Company records, taxes, agreements and their deadlines. Nothing is assumed to apply: the company adds what it has. */
class ComplianceController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['q' => 'nullable|string|max:100', 'category' => ['nullable', Rule::in(array_keys(config('finance.compliance.categories')))], 'status' => ['nullable', Rule::in([...array_keys(config('finance.compliance.statuses')), 'overdue'])], 'month' => 'nullable|date_format:Y-m']);
        $month = Carbon::parse(($f['month'] ?? today()->format('Y-m')).'-01');
        $items = ComplianceItem::with(['responsible', 'client', 'vendor'])->withCount('files')->when($f['q'] ?? null, function ($q, $v) {
            $like = '%'.addcslashes($v, '%_\\').'%';
            $q->where(fn ($w) => collect(['title', 'authority', 'reference', 'period'])->each(fn ($c) => $w->orWhere($c, 'like', $like)));
        })->when($f['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => $v === 'overdue' ? $q->where('status', '!=', 'completed')->whereDate('due_date', '<', today()) : $q->where('status', $v))
            ->orderByRaw("status = 'completed'")->orderByRaw('due_date is null')->orderBy('due_date')->paginate(30)->withQueryString();

        return view('admin.finance.compliance', [
            'items' => $items, 'filters' => $f, 'month' => $month,
            'days' => ComplianceItem::whereBetween('due_date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString().' 23:59:59'])->orderBy('due_date')->get()->groupBy(fn ($i) => $i->due_date->day),
        ]);
    }

    public function create()
    {
        return $this->form(new ComplianceItem);
    }

    public function edit(ComplianceItem $item)
    {
        return $this->form($item);
    }

    private function form(ComplianceItem $item)
    {
        return view('admin.finance.compliance-form', ['item' => $item, 'people' => User::where('status', 'active')->orderBy('name')->get(['id', 'name']), 'clients' => auth()->user()->allowed('clients.view') ? Client::visibleTo(auth()->user())->orderBy('name')->get(['id', 'name']) : collect(), 'vendors' => Vendor::orderBy('name')->get(['id', 'name'])]);
    }

    public function show(ComplianceItem $item)
    {
        return view('admin.finance.compliance-item', ['item' => $item->load(['responsible', 'client', 'vendor', 'files.uploader', 'expenses'])]);
    }

    private function data(Request $request): array
    {
        return $request->validate([
            'title' => 'required|string|max:255', 'category' => ['required', Rule::in(array_keys(config('finance.compliance.categories')))], 'authority' => 'nullable|string|max:120', 'reference' => 'nullable|string|max:120', 'period' => 'nullable|string|max:60',
            'due_date' => 'nullable|required_with:repeat_every|date', 'status' => ['required', Rule::in(array_keys(config('finance.compliance.statuses')))], 'repeat_every' => ['nullable', Rule::in(array_keys(config('finance.repeat')))], 'currency' => ['required', Rule::in(config('documents.currencies'))], 'amount' => 'nullable|numeric|min:0|max:9999999999',
            'responsible_id' => 'nullable|exists:users,id', 'client_id' => 'nullable|exists:clients,id', 'vendor_id' => 'nullable|exists:vendors,id', 'notes' => 'nullable|string|max:5000',
        ], ['due_date.required_with' => 'A repeating item needs a date.']);
    }

    public function store(Request $request)
    {
        $item = ComplianceItem::create($this->data($request));

        return redirect()->route('admin.finance.compliance.show', $item)->with('success', $item->title.' was added.');
    }

    public function update(Request $request, ComplianceItem $item)
    {
        // The detail page changes only the status
        $item->update($request->has('title') ? $this->data($request) : $request->validate(['status' => ['required', Rule::in(array_keys(config('finance.compliance.statuses')))]]));

        return redirect()->route('admin.finance.compliance.show', $item)->with('success', 'Saved.'.($item->wasChanged('status') && $item->status === 'completed' && $item->repeat_every ? ' The next one was added to the calendar.' : ''));
    }

    public function destroy(ComplianceItem $item)
    {
        $item->delete();

        return redirect()->route('admin.finance.compliance.index')->with('success', 'Record deleted.');
    }
}
