@extends('admin.layouts.app')
@section('title', 'Careers')
@section('content')

<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:22px">
    <div>
        <p style="font-size:13px;color:var(--a-muted);margin:2px 0 0">{{ $careers->count() }} job posting{{ $careers->count() !== 1 ? 's' : '' }}</p>
    </div>
    <a href="{{ route('admin.careers.create') }}" class="btn btn-primary">+ Post Job</a>
</div>


<div class="card">
    <div class="card-body" style="padding:0">
        @if($careers->isEmpty())
        <div style="text-align:center;padding:60px 20px;color:var(--a-dim)">
            <div style="color:var(--p-text);margin-bottom:12px"><x-icon name="briefcase" :size="34" :stroke="1.5"/></div>
            <p style="font-weight:600;margin:0">No job postings yet</p>
            <p style="font-size:13px;margin:6px 0 20px">Post your first job opening</p>
            <a href="{{ route('admin.careers.create') }}" class="btn btn-primary">+ Post Job</a>
        </div>
        @else
        <table style="width:100%;border-collapse:collapse">
            <thead>
                <tr style="border-bottom:2px solid var(--a-soft)">
                    <th style="padding:12px 20px;text-align:left;font-size:11px;font-weight:700;color:var(--a-dim);text-transform:uppercase;letter-spacing:.5px">Position</th>
                    <th style="padding:12px 20px;text-align:left;font-size:11px;font-weight:700;color:var(--a-dim);text-transform:uppercase;letter-spacing:.5px;width:120px">Department</th>
                    <th style="padding:12px 20px;text-align:left;font-size:11px;font-weight:700;color:var(--a-dim);text-transform:uppercase;letter-spacing:.5px;width:100px">Type</th>
                    <th style="padding:12px 20px;text-align:left;font-size:11px;font-weight:700;color:var(--a-dim);text-transform:uppercase;letter-spacing:.5px;width:100px">Deadline</th>
                    <th style="padding:12px 20px;text-align:left;font-size:11px;font-weight:700;color:var(--a-dim);text-transform:uppercase;letter-spacing:.5px">Status</th>
                    <th style="padding:12px 20px;text-align:right;font-size:11px;font-weight:700;color:var(--a-dim);text-transform:uppercase;letter-spacing:.5px;width:120px">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($careers as $career)
                <tr style="border-bottom:1px solid var(--a-soft);transition:background .15s" onmouseenter="this.style.background='var(--a-soft)'" onmouseleave="this.style.background=''">
                    <td style="padding:14px 20px">
                        <div style="font-size:14px;font-weight:700;color:var(--a-text)">{{ $career->title }}</div>
                        <div style="display:flex;gap:8px;margin-top:4px;flex-wrap:wrap">
                            @if($career->location)
                            <span style="font-size:12px;color:var(--a-muted)"><x-icon name="pin" :size="16"/> {{ $career->location }}</span>
                            @endif
                            @if($career->experience)
                            <span style="font-size:12px;color:var(--a-muted)"><x-icon name="clock" :size="16"/> {{ $career->experience }}</span>
                            @endif
                        </div>
                    </td>
                    <td style="padding:14px 20px">
                        @if($career->department)
                        <span style="display:inline-block;padding:3px 10px;background:var(--a-soft);color:var(--a-muted);border-radius:6px;font-size:12px;font-weight:600">{{ $career->department }}</span>
                        @else
                        <span style="color:var(--a-line);font-size:13px">—</span>
                        @endif
                    </td>
                    <td style="padding:14px 20px">
                        <span style="display:inline-block;padding:3px 10px;background:var(--a-tint);color:var(--p-text);border-radius:6px;font-size:12px;font-weight:600">{{ $career->type }}</span>
                    </td>
                    <td style="padding:14px 20px;font-size:13px;color:var(--a-muted)">
                        @if($career->deadline)
                            @if($career->deadline->isPast())
                            <span style="color:var(--bad);font-weight:600">{{ $career->deadline->format('M d, Y') }}</span>
                            @else
                            {{ $career->deadline->format('M d, Y') }}
                            @endif
                        @else
                        <span style="color:var(--a-muted)">Open</span>
                        @endif
                    </td>
                    <td style="padding:14px 20px">
                        <div class="job-toggles">
                        @foreach(['status' => ['Open', $career->isOpen()], 'show_dot' => ['Green dot', $career->show_dot], 'is_published' => ['On site', $career->is_published]] as $field => [$label, $on])
                        <form method="POST" action="{{ route('admin.careers.toggle', [$career, $field]) }}">@csrf<button class="toggle {{ $on ? 'on' : '' }}" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" aria-label="{{ $label }}: {{ $career->title }}"><i></i> {{ $label }}</button></form>
                        @endforeach
                        </div>
                    </td>
                    <td style="padding:14px 20px;text-align:right">
                        <div style="display:flex;gap:6px;justify-content:flex-end">
                            <a href="{{ route('admin.careers.edit', $career) }}" class="btn btn-ghost btn-sm">Edit</a>
                            <form method="POST" action="{{ route('admin.careers.destroy', $career) }}" onsubmit="return confirm('Delete this job posting?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </div>
</div>
@endsection