<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PricingPlan;
use App\Models\Setting;
use App\Support\PlanComparison;
use App\Support\Quote;
use Illuminate\Http\Request;

/** Compare Plans table and the homepage quote builder. */
class PlanToolsController extends Controller
{
    private function plans()
    {
        return PricingPlan::where('is_published', true)->orderBy('sort_order')->get();
    }

    public function compare()
    {
        $plans = $this->plans();

        return view('admin.pricing.compare', ['plans' => $plans, 'rows' => PlanComparison::rows($plans), 'custom' => (bool) Setting::get('plan_comparison')]);
    }

    public function saveCompare(Request $request)
    {
        $request->validate(['rows' => 'nullable|array|max:80', 'rows.*.label' => 'nullable|string|max:120', 'rows.*.values' => 'nullable|array', 'rows.*.values.*' => 'nullable|string|max:120']);

        $rows = [];
        foreach ($request->input('rows', []) as $row) {
            if (trim((string) ($row['label'] ?? '')) === '') continue;
            $values = [];
            foreach ($row['values'] ?? [] as $plan => $value) {
                $value = trim((string) $value);
                $values[(int) $plan] = match (strtolower($value)) { '', 'no' => 'no', 'yes' => 'yes', default => $value };
            }
            $rows[] = ['label' => trim($row['label']), 'highlight' => ! empty($row['highlight']), 'values' => $values];
        }
        Setting::set('plan_comparison', $rows ? json_encode($rows, JSON_UNESCAPED_UNICODE) : '');

        return back()->with('success', 'Comparison table published.');
    }

    public function resetCompare()
    {
        Setting::set('plan_comparison', '');

        return back()->with('success', 'The table is built from your plan features again.');
    }

    public function quote()
    {
        return view('admin.pricing.quote', ['quote' => Quote::config()]);
    }

    public function saveQuote(Request $request)
    {
        $data = $request->validate([
            'currency'       => 'required|in:'.implode(',', config('documents.currencies')),
            'intro'          => 'required|string|max:300',
            'page_price'     => 'nullable|numeric|min:0',
            'pages'          => 'required|integer|min:1|max:200',
            'types'          => 'required|array|min:1|max:12',
            'levels'         => 'required|array|min:1|max:6',
            'options'        => 'nullable|array|max:30',
            '*.*.name'       => 'nullable|string|max:80',
            '*.*.price'      => 'nullable|numeric|min:0',
        ]);
        $clean = fn ($rows, $withOn = false) => collect($rows)->filter(fn ($row) => trim((string) ($row['name'] ?? '')) !== '')
            ->map(fn ($row) => ['name' => trim($row['name']), 'price' => isset($row['price']) && $row['price'] !== '' ? (float) $row['price'] : null] + ($withOn ? ['on' => ! empty($row['on'])] : []))
            ->values()->all();

        $types = $clean($request->input('types'));
        $levels = $clean($request->input('levels'));
        if (! $types || ! $levels) {
            return back()->withInput()->with('error', 'Keep at least one website type and one design level.');
        }

        Setting::set('quote_builder', json_encode([
            'enabled'    => $request->boolean('enabled'),
            'currency'   => $data['currency'],
            'intro'      => $data['intro'],
            'types'      => $types,
            'levels'     => $levels,
            'page_price' => isset($data['page_price']) ? (float) $data['page_price'] : null,
            'pages'      => (int) $data['pages'],
            'options'    => $clean($request->input('options', []), true),
        ], JSON_UNESCAPED_UNICODE));

        return back()->with('success', 'Quote builder published.');
    }
}
