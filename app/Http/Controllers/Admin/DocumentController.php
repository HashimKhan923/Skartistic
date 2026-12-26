<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Document;
use App\Models\Setting;
use App\Support\Uploads;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DocumentController extends Controller
{
    private const DEFAULT_MARGINS = ['top' => 48, 'right' => 18, 'bottom' => 32, 'left' => 18];

    private function type(string $type): array
    {
        abort_unless($meta = config("documents.types.$type"), 404);

        return $meta + ['key' => $type];
    }

    public function index(Request $request, string $type)
    {
        $meta = $this->type($type);
        $filters = $request->validate([
            'q' => 'nullable|string|max:100', 'status' => 'nullable|string|max:20', 'currency' => 'nullable|string|size:3',
            'from' => 'nullable|date', 'to' => 'nullable|date',
        ]);

        $documents = Document::where('type', $type)
            ->when($filters['q'] ?? null, function ($query, $q) {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $query->where(fn ($w) => $w->where('number', 'like', $like)->orWhere('client_name', 'like', $like)->orWhere('title', 'like', $like));
            })
            ->when($filters['status'] ?? null, fn ($query, $status) => $status === 'overdue'
                ? $query->whereIn('status', ['pending', 'unpaid'])->whereDate('due_date', '<', today())
                : $query->where('status', $status))
            ->when($filters['currency'] ?? null, fn ($query, $currency) => $query->where('currency', $currency))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('issue_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('issue_date', '<=', $to))
            ->latest('issue_date')->latest('id')->paginate(20)->withQueryString();

        // One row per status and currency: amounts in different currencies are never added together
        $summary = Document::where('type', $type)->selectRaw('status, currency, count(*) as n, sum(total) as amount')->groupBy('status', 'currency')->get();
        $months = collect(range(5, 0))->map(fn ($i) => now()->startOfMonth()->subMonths($i));
        $perMonth = Document::where('type', $type)->where('issue_date', '>=', $months->first())->get(['issue_date'])->countBy(fn ($d) => $d->issue_date->format('Y-m'));

        return view('admin.documents.index', [
            'meta'      => $meta,
            'documents' => $documents,
            'filters'   => $filters,
            'summary'   => $summary,
            'months'    => $months->map(fn ($m) => ['label' => $m->format('M'), 'n' => $perMonth[$m->format('Y-m')] ?? 0]),
            'open'      => Document::where('type', $type)->whereIn('status', $meta['open'])->orderByRaw('due_date is null')->orderBy('due_date')->latest('id')->take(6)->get(),
        ]);
    }

    public function create(Request $request, string $type)
    {
        $meta = $this->type($type);
        $client = $request->integer('client') ? Client::find($request->integer('client')) : null;
        $document = new Document([
            'type' => $type, 'number' => Document::nextNumber($type), 'status' => 'draft', 'issue_date' => today(),
            'due_date' => $meta['due_label'] ? today()->addDays(14) : null,
            'currency' => Document::where('type', $type)->latest('id')->value('currency') ?? 'PKR',
            'client_id' => $client?->id, 'client_name' => $client?->name,
            'data' => array_filter([
                'client_company' => $client?->company, 'client_email' => $client?->email, 'client_phone' => $client?->phone, 'client_address' => $client?->address,
                // Bank details rarely change, so carry them over from the last invoice
                'payment' => $type === 'invoice' ? (Document::where('type', 'invoice')->latest('id')->first()?->data['payment'] ?? null) : null,
            ]),
        ]);

        return $this->editor($meta, $document);
    }

    public function edit(string $type, Document $document)
    {
        $meta = $this->type($type);
        abort_unless($document->type === $type, 404);

        return $this->editor($meta, $document);
    }

    public function store(Request $request, string $type)
    {
        $document = new Document(['type' => $type]);

        return $this->save($request, $this->type($type), $document);
    }

    public function update(Request $request, string $type, Document $document)
    {
        abort_unless($document->type === $type, 404);

        return $this->save($request, $this->type($type), $document);
    }

    public function status(Request $request, string $type, Document $document)
    {
        $meta = $this->type($type);
        abort_unless($document->type === $type, 404);
        $document->update($request->validate(['status' => ['required', Rule::in(array_keys($meta['statuses']))]]));

        return back()->with('success', $document->number.' marked '.strtolower($meta['statuses'][$document->status]).'.');
    }

    public function duplicate(string $type, Document $document)
    {
        abort_unless($document->type === $type, 404);
        $copy = $document->replicate(['paid_at']);
        $copy->number = Document::nextNumber($type);
        $copy->status = 'draft';
        $copy->issue_date = today();
        if ($document->due_date && $document->issue_date) {
            $copy->due_date = today()->addDays((int) $document->issue_date->diffInDays($document->due_date));
        }
        $copy->save();

        return redirect()->route('admin.documents.edit', [$type, $copy])->with('success', 'Copied to '.$copy->number.'. Change what you need and save.');
    }

    public function destroy(string $type, Document $document)
    {
        abort_unless($document->type === $type, 404);
        $document->delete();

        return redirect()->route('admin.documents.index', $type)->with('success', $document->number.' deleted.');
    }

    /* ── Page designs: the client's own A4 artwork behind each document ── */

    public static function design(string $type): array
    {
        $all = json_decode((string) Setting::get('document_designs', ''), true) ?: [];
        $own = $all[$type] ?? [];
        $shared = $all['default'] ?? [];
        $use = ! empty($own['image']) ? $own : $shared;

        return [
            'image'        => ! empty($use['image']) ? asset('storage/'.$use['image']) : null,
            'margins'      => array_map('floatval', array_replace(self::DEFAULT_MARGINS, $use['margins'] ?? [])),
            'show_heading' => $use['show_heading'] ?? true,
        ];
    }

    public function designs()
    {
        return view('admin.documents.designs', [
            'designs'  => json_decode((string) Setting::get('document_designs', ''), true) ?: [],
            'slots'    => ['default' => 'All documents'] + array_map(fn ($t) => $t['plural'], config('documents.types')),
            'margins'  => self::DEFAULT_MARGINS,
        ]);
    }

    public function saveDesign(Request $request, string $slot)
    {
        abort_unless($slot === 'default' || config("documents.types.$slot"), 404);
        $request->validate([
            'image'     => 'nullable|image|mimes:png,jpg,jpeg,webp|max:15360',
            'margins.*' => 'required|numeric|min:0|max:150',
        ], ['image.mimes' => 'Upload the A4 page as a PNG or JPG. If you have a PDF, export the page as an image first.']);

        $designs = json_decode((string) Setting::get('document_designs', ''), true) ?: [];
        $design = $designs[$slot] ?? [];
        if ($request->hasFile('image') || $request->boolean('remove_image')) {
            Uploads::delete($design['image'] ?? null);
            unset($design['image']);
        }
        if ($request->hasFile('image')) {
            $design['image'] = Uploads::store($request->file('image'), 'document-designs', 'image');
        }
        $design['margins'] = array_map('floatval', $request->only('margins')['margins'] ?? self::DEFAULT_MARGINS);
        $design['show_heading'] = $request->boolean('show_heading');
        $designs[$slot] = $design;
        Setting::set('document_designs', json_encode($designs));

        return back()->with('success', 'Design saved.');
    }

    private function editor(array $meta, Document $document)
    {
        $settings = Setting::pluck('value', 'key');

        return view('admin.documents.editor', [
            'meta'      => $meta,
            'document'  => $document,
            'clients'   => Client::orderBy('name')->get(),
            'design'    => self::design($meta['key']),
            'company'   => [
                'name'    => $settings['site_name'] ?? 'SK Artistic',
                'logo'    => ! empty($settings['site_logo']) ? asset($settings['site_logo']) : null,
                'email'   => $settings['site_email'] ?? '', 'phone' => $settings['site_phone'] ?? '', 'address' => $settings['site_address'] ?? '',
                'site'    => preg_replace('~^https?://~', '', rtrim(config('app.url'), '/')) ?: '',
            ],
        ]);
    }

    private function save(Request $request, array $meta, Document $document)
    {
        $data = $request->validate([
            'number'      => ['required', 'string', 'max:60', Rule::unique('documents')->where('type', $meta['key'])->ignore($document->id)],
            'title'       => 'nullable|string|max:255',
            'client_id'   => 'nullable|exists:clients,id',
            'client_name' => 'required|string|max:255',
            'status'      => ['required', Rule::in(array_keys($meta['statuses']))],
            'issue_date'  => 'required|date',
            'due_date'    => 'nullable|date|after_or_equal:issue_date',
            'currency'    => ['required', Rule::in(config('documents.currencies'))],
            'data'        => 'required|array',
            'data.items'            => 'nullable|array|max:200',
            'data.items.*.name'     => 'nullable|string|max:255',
            'data.items.*.details'  => 'nullable|string|max:2000',
            'data.items.*.qty'      => 'nullable|numeric|min:0|max:1000000',
            'data.items.*.price'    => 'nullable|numeric|min:0|max:1000000000',
            'data.sections'         => 'nullable|array|max:60',
            'data.discount'         => 'nullable|numeric|min:0',
            'data.discount_type'    => 'nullable|in:percent,amount',
            'data.tax'              => 'nullable|numeric|min:0|max:100',
        ], ['client_name.required' => 'Enter who this document is for.', 'number.unique' => 'Another '.strtolower($meta['label']).' already uses this number.']);

        $data['data'] = $request->input('data');
        // Keep rows in the order shown and drop the empty ones
        foreach (['items' => ['name', 'details', 'price'], 'sections' => ['heading', 'body']] as $list => $keys) {
            $data['data'][$list] = array_values(array_filter($data['data'][$list] ?? [], fn ($row) => is_array($row) && array_filter($row === [] ? [] : array_intersect_key($row, array_flip($keys)))));
        }
        $document->fill($data)->save();

        return response()->json([
            'ok'      => true,
            'message' => $document->number.' saved.',
            'url'     => route('admin.documents.edit', [$meta['key'], $document]),
            'action'  => route('admin.documents.update', [$meta['key'], $document]),
        ]);
    }
}
