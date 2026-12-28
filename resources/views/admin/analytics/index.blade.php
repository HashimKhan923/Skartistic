@extends('admin.layouts.app')
@section('title','Analytics')

@section('styles')
<style>
.chart-bar-wrap{display:flex;align-items:flex-end;gap:6px;height:120px;padding:0 4px}
.chart-bar{flex:1;border-radius:6px 6px 0 0;background:linear-gradient(to top,var(--p),var(--s));min-width:20px;transition:opacity .2s;position:relative}
.chart-bar:hover{opacity:.8}
.chart-bar-tip{position:absolute;bottom:calc(100% + 6px);left:50%;transform:translateX(-50%);background:var(--a-text);color:var(--a-panel);font-size:11px;font-weight:700;padding:4px 8px;border-radius:6px;white-space:nowrap;opacity:0;pointer-events:none;transition:opacity .2s}
.chart-bar:hover .chart-bar-tip{opacity:1}
.chart-labels{display:flex;gap:6px;padding:6px 4px 0;font-size:10px;color:var(--a-dim);font-weight:600}
.chart-labels span{flex:1;text-align:center}
.metric-big{font-family:var(--font-ui);font-size:2.8rem;font-weight:800;letter-spacing:-1.5px;line-height:1}
.device-bar{height:8px;border-radius:999px;overflow:hidden;background:var(--a-soft);margin-top:8px;display:flex}
.device-seg{height:100%;transition:width .8s}
.top-page{display:flex;align-items:center;justify-content:space-between;padding:12px 0;border-bottom:1px solid var(--a-soft)}
.top-page:last-child{border-bottom:none}
.top-page-bar{height:4px;border-radius:999px;margin-top:6px;background:linear-gradient(90deg,var(--p),var(--s))}
</style>
@endsection

@section('content')

{{-- Date filter --}}
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;flex-wrap:wrap;gap:12px">
    <div>
        <p style="font-size:13px;color:var(--a-muted);margin-top:2px">Track your website traffic and visitor behaviour</p>
    </div>
    <div style="display:flex;gap:8px">
        @foreach([7=>'7 days',30=>'30 days',90=>'90 days'] as $d=>$l)
        <a href="?days={{ $d }}" style="padding:8px 16px;border-radius:10px;font-size:13px;font-weight:600;border:1.5px solid {{ ($days??30)==$d?'var(--p)':'var(--a-line)' }};background:{{ ($days??30)==$d?'rgba(var(--p-rgb),.08)':'var(--a-panel)' }};color:{{ ($days??30)==$d?'var(--p-text)':'var(--a-muted)' }};transition:all .2s">{{ $l }}</a>
        @endforeach
    </div>
</div>

{{-- Top stats --}}
<div class="stats-row" style="margin-bottom:24px">
    <div class="stat-box">
        <div class="stat-box-icon"><x-icon name="eye" :size="26"/></div>
        <div class="metric-big" style="color:var(--p-text)">{{ number_format($totalViews) }}</div>
        <div class="stat-box-lbl">Total Page Views</div>
        <div style="font-size:12px;color:var(--p-text);font-weight:600;margin-top:8px">Last {{ $days??30 }} days</div>
    </div>
    <div class="stat-box">
        <div class="stat-box-icon"><x-icon name="calendar" :size="26"/></div>
        <div class="metric-big" style="color:var(--p-text)">{{ number_format($avgPerDay) }}</div>
        <div class="stat-box-lbl">Avg. Views / Day</div>
    </div>
    <div class="stat-box">
        <div class="stat-box-icon"><x-icon name="smartphone" :size="26"/></div>
        <div class="metric-big" style="color:var(--warn)">{{ $deviceStats['mobile']??0 }}%</div>
        <div class="stat-box-lbl">Mobile Traffic</div>
    </div>
    <div class="stat-box">
        <div class="stat-box-icon"><x-icon name="mail" :size="26"/></div>
        <div class="metric-big" style="color:var(--success)">{{ $totalLeads }}</div>
        <div class="stat-box-lbl">Total Leads</div>
        <div style="font-size:12px;color:var(--a-muted);margin-top:8px">Contacts + Audits</div>
    </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr 300px;gap:22px;align-items:start">

    {{-- Daily chart --}}
    <div class="card" style="grid-column:1/3">
        <div class="card-head"><div class="card-title"><x-icon name="trending"/> Daily Page Views</div></div>
        <div class="card-body">
            @if($dailyViews->count())
            @php $max = $dailyViews->max('count') ?: 1; @endphp
            <div class="chart-bar-wrap">
                @foreach($dailyViews as $day)
                <div class="chart-bar" style="height:{{ max(4, ($day->count/$max)*100) }}%">
                    <div class="chart-bar-tip">{{ $day->count }} views</div>
                </div>
                @endforeach
            </div>
            <div class="chart-labels">
                @foreach($dailyViews as $day)
                <span>{{ \Carbon\Carbon::parse($day->date)->format('d') }}</span>
                @endforeach
            </div>
            @else
            <div style="text-align:center;padding:40px;color:var(--a-dim)">
                <div style="color:var(--p-text);margin-bottom:10px"><x-icon name="bars" :size="34" :stroke="1.5"/></div>
                <p>No analytics data yet. Views will appear here as visitors browse your site.</p>
            </div>
            @endif
        </div>
    </div>

    {{-- Device breakdown --}}
    <div class="card">
        <div class="card-head"><div class="card-title"><x-icon name="smartphone"/> Device Types</div></div>
        <div class="card-body">
            @php
                $desktop = $deviceStats['desktop']??0;
                $mobile  = $deviceStats['mobile']??0;
                $tablet  = $deviceStats['tablet']??0;
            @endphp
            <div class="device-bar">
                <div class="device-seg" style="width:{{ $desktop }}%;background:var(--p)"></div>
                <div class="device-seg" style="width:{{ $mobile }}%;background:var(--s)"></div>
                <div class="device-seg" style="width:{{ $tablet }}%;background:var(--warn)"></div>
            </div>
            <div style="display:flex;flex-direction:column;gap:10px;margin-top:18px">
                @foreach([['Desktop',$desktop,'var(--p)','code'],['Mobile',$mobile,'var(--s)','smartphone'],['Tablet',$tablet,'var(--warn)','smartphone']] as $d)
                <div style="display:flex;align-items:center;justify-content:space-between">
                    <span style="font-size:14px;color:var(--a-text);display:flex;align-items:center;gap:8px">
                        <span style="width:10px;height:10px;border-radius:50%;background:{{ $d[2] }};flex-shrink:0"></span>
                        <x-icon :name="$d[3]" :size="16"/> {{ $d[0] }}
                    </span>
                    <span style="font-family:var(--font-ui);font-weight:700;color:var(--a-text)">{{ $d[1] }}%</span>
                </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Top pages --}}
    <div class="card">
        <div class="card-head"><div class="card-title"><x-icon name="trending"/> Top Pages</div></div>
        <div class="card-body">
            @if($topPages->count())
            @php $maxPage = $topPages->max('count') ?: 1; @endphp
            @foreach($topPages->take(8) as $page)
            <div class="top-page">
                <div style="flex:1;min-width:0">
                    <div style="font-size:13px;font-weight:600;color:var(--a-text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{{ $page->page_url }}</div>
                    <div class="top-page-bar" style="width:{{ ($page->count/$maxPage)*100 }}%"></div>
                </div>
                <span style="font-family:var(--font-ui);font-weight:700;color:var(--p-text);font-size:14px;margin-left:12px;flex-shrink:0">{{ $page->count }}</span>
            </div>
            @endforeach
            @else
            <div style="text-align:center;padding:30px;color:var(--a-dim);font-size:14px">No page view data yet.</div>
            @endif
        </div>
    </div>

    {{-- Recent leads --}}
    <div class="card" style="grid-column:1/-1">
        <div class="card-head">
            <div class="card-title"><x-icon name="trending"/> Recent Audit Leads</div>
            <a href="{{ route('admin.audit-leads.index') }}" class="btn btn-ghost btn-sm">View All</a>
        </div>
        @if($recentLeads->count())
        <div class="table-wrap">
            <table>
                <thead><tr><th>Name</th><th>Email</th><th>Business Type</th><th>Budget</th><th>Services</th><th>Date</th><th>Status</th></tr></thead>
                <tbody>
                @foreach($recentLeads as $lead)
                <tr>
                    <td style="font-weight:600;color:var(--a-text)">{{ $lead->name }}</td>
                    <td><a href="mailto:{{ $lead->email }}" style="color:var(--p-text);font-size:13px">{{ $lead->email }}</a></td>
                    <td style="color:var(--a-muted);font-size:13px">{{ $lead->business_type??'—' }}</td>
                    <td><span class="badge badge-blue">{{ $lead->budget_range??'—' }}</span></td>
                    <td style="font-size:12px;color:var(--a-muted);max-width:200px">{{ implode(', ', $lead->services_needed??[]) ?: '—' }}</td>
                    <td style="font-size:12px;color:var(--a-dim);white-space:nowrap">{{ $lead->created_at->diffForHumans() }}</td>
                    <td>
                        <span class="badge {{ $lead->is_read?'badge-green':'badge-yellow' }}">{{ $lead->is_read?'Reviewed':'New' }}</span>
                    </td>
                </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @else
        <div class="empty-state"><span class="empty-state-icon"><x-icon name="search" :size="42" :stroke="1.5"/></span><p>No audit leads yet. Share the <a href="{{ route('free-audit') }}" style="color:var(--p-text);font-weight:600">Free Audit page</a> to start collecting leads.</p></div>
        @endif
    </div>
</div>
@endsection