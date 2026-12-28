<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Audit;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    private function filtered(Request $request)
    {
        $f = $request->validate(['q' => 'nullable|string|max:100', 'user' => 'nullable|integer', 'action' => 'nullable|string|max:40', 'type' => 'nullable|string|max:60', 'from' => 'nullable|date', 'to' => 'nullable|date']);

        return [$f, AuditLog::query()
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where('subject_label', 'like', '%'.addcslashes($v, '%_\\').'%'))
            ->when($f['user'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($f['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('subject_type', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', now()->parse($v)->startOfDay()))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', now()->parse($v)->endOfDay()))
            ->latest('id')];
    }

    public function index(Request $request)
    {
        [$filters, $query] = $this->filtered($request);

        return view('admin.access.audit', [
            'logs'    => $query->simplePaginate(40)->withQueryString(),
            'filters' => $filters,
            'people'  => AuditLog::whereNotNull('user_id')->selectRaw('user_id, max(user_name) as name')->groupBy('user_id')->pluck('name', 'user_id'),
            'actions' => AuditLog::distinct()->orderBy('action')->pluck('action'),
            'types'   => AuditLog::whereNotNull('subject_type')->distinct()->orderBy('subject_type')->pluck('subject_type'),
        ]);
    }

    public function export(Request $request)
    {
        [, $query] = $this->filtered($request);
        $sensitive = $request->user()->allowed('audit.sensitive');
        Audit::record('exported', null, 'Audit log');

        return response()->streamDownload(function () use ($query, $sensitive) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_merge(['Date', 'Person', 'Action', 'Record type', 'Record', 'IP address', 'Unchanged since written'], $sensitive ? ['Before', 'After'] : []));
            // A cell that starts like a formula would run in Excel
            $safe = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : $v;
            foreach ($query->reorder()->lazyByIdDesc(500) as $log) {
                fputcsv($out, array_map($safe, array_merge([$log->created_at, $log->user_name, $log->action, $log->subject_type, $log->subject_label, $log->ip, $log->is_intact ? 'yes' : 'NO'],
                    $sensitive ? [json_encode($log->old_values), json_encode($log->new_values)] : [])));
            }
            fclose($out);
        }, 'audit-log-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }
}
