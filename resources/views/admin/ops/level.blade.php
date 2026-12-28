@if(in_array($level, ['high', 'critical']))<span class="badge {{ $level === 'critical' ? 'badge-red' : 'badge-warn' }}">{{ config('ops.levels')[$level] }}</span>@endif
