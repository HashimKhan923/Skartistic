<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VendorController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['q' => 'nullable|string|max:100', 'type' => ['nullable', Rule::in(array_keys(config('finance.vendors')))]]);
        $vendors = Vendor::withCount('engagements')->when($f['q'] ?? null, function ($q, $v) {
            $like = '%'.addcslashes($v, '%_\\').'%';
            $q->where(fn ($w) => collect(['name', 'business_name', 'email', 'phone', 'services'])->each(fn ($c) => $w->orWhere($c, 'like', $like)));
        })->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))->orderBy('status')->orderBy('name')->paginate(30)->withQueryString();

        return view('admin.finance.vendors', ['vendors' => $vendors, 'filters' => $f]);
    }

    public function create()
    {
        return view('admin.finance.vendor', ['vendor' => new Vendor, 'expenses' => collect(), 'totals' => collect(), 'engagements' => collect(), 'renewals' => collect()]);
    }

    public function edit(Vendor $vendor)
    {
        $user = auth()->user();
        $costs = $user->allowed('expenses.view');

        return view('admin.finance.vendor', [
            'vendor' => $vendor->load('files.uploader'), 'expenses' => $costs ? $vendor->expenses()->with(['project', 'asset'])->latest('date')->limit(15)->get() : collect(),
            'engagements' => $vendor->engagements()->visibleTo($user)->with('project:id,name')->latest('id')->limit(15)->get(), 'renewals' => $vendor->renewals()->visibleTo($user)->orderBy('expires_on')->limit(15)->get(),
            'totals' => ! $costs ? collect() : $vendor->expenses()->where('state', 'confirmed')->groupBy('currency')->selectRaw('currency, sum(amount - deduction) as agreed, sum(paid) as paid')->toBase()->get(),
        ]);
    }

    private function data(Request $request): array
    {
        return $request->validate(['name' => 'required|string|max:255', 'business_name' => 'nullable|string|max:255', 'type' => ['required', Rule::in(array_keys(config('finance.vendors')))], 'contact_person' => 'nullable|string|max:255', 'email' => 'nullable|email|max:255', 'phone' => 'nullable|string|max:50', 'address' => 'nullable|string|max:1000', 'services' => 'nullable|string|max:2000', 'agreement' => 'nullable|string|max:5000', 'status' => 'required|in:active,inactive', 'notes' => 'nullable|string|max:5000']);
    }

    public function store(Request $request)
    {
        $data = $this->data($request);
        $same = Vendor::where('name', $data['name'])->when($data['email'] ?? null, fn ($q, $v) => $q->orWhere('email', $v))->first();
        if ($same && ! $request->boolean('keep_both')) {
            return back()->withInput()->withErrors(['name' => 'A third party with this name or email already exists: '.$same->name.'.'])->with('duplicate', true);
        }
        $vendor = Vendor::create($data);

        return redirect()->route('admin.finance.vendors.edit', $vendor)->with('success', $vendor->name.' was added.');
    }

    public function update(Request $request, Vendor $vendor)
    {
        $vendor->update($this->data($request));

        return back()->with('success', 'Saved.');
    }

    public function destroy(Vendor $vendor)
    {
        $vendor->delete();

        return redirect()->route('admin.finance.vendors.index')->with('success', $vendor->name.' was deleted.');
    }
}
