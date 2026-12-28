<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Audit;
use App\Support\Export;
use App\Support\Finance;
use App\Support\Period;
use App\Support\Reports;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    /** Reports made of records with their own permission need that one as well. */
    private const ALSO = ['team' => 'teampay.view', 'expenses' => 'expenses.view', 'outsourcing' => 'expenses.view', 'payable' => 'expenses.view', 'income' => 'income.view', 'receivable' => 'income.view'];

    public static function allowed(string $key, ?\App\Models\User $user = null): bool
    {
        return ! isset(self::ALSO[$key]) || ($user ?? auth()->user())->allowed(self::ALSO[$key]);
    }

    public function index()
    {
        return view('admin.finance.reports', ['reports' => array_filter(Reports::LIST, fn ($key) => self::allowed($key), ARRAY_FILTER_USE_KEY)]);
    }

    private function build(Request $request, string $report): array
    {
        abort_unless(isset(Reports::LIST[$report]), 404);
        abort_unless(self::allowed($report), 403);
        Finance::catchUp();
        $period = Period::from($request);

        return [Reports::build($report, $period, OverviewController::currency($request), $request->user()), $period];
    }

    public function show(Request $request, string $report)
    {
        [$data, $period] = $this->build($request, $report);

        return view('admin.finance.report', ['report' => $data, 'period' => $period, 'currencies' => OverviewController::currencies()]);
    }

    public function export(Request $request, string $report, string $format)
    {
        [$data] = $this->build($request, $report);
        $data['company'] = Setting::get('site_name') ?: 'SK Artistic';
        Audit::record('exported', null, $data['title'].' report', [], ['format' => $format, 'period' => $data['when'], 'currency' => $data['currency']]);
        $name = $data['key'].'-'.$data['currency'].'-'.now()->format('Y-m-d').'.'.$format;

        return response(Export::$format($data), 200, ['Content-Type' => $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => 'attachment; filename="'.$name.'"', 'X-Content-Type-Options' => 'nosniff']);
    }
}
