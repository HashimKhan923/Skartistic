<?php

namespace App\Http\Controllers\Admin\Team;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Presence;
use App\Models\User;
use App\Support\Presences;
use Illuminate\Http\Request;

/** Who has the dashboard open. It knows nothing about other websites or the person's computer. */
class MonitorController extends Controller
{
    /** Sent by every open dashboard page about every 25 seconds. */
    public function pulse(Request $request)
    {
        $data = $request->validate(['path' => 'required|string|max:200', 'active' => 'required|boolean']);
        Presences::touch($request, false, $data['path'], (bool) $data['active']);

        return response()->json(['ok' => true]);
    }

    public function index(Request $request)
    {
        return view('admin.ops.live', ['initial' => $this->payload($request), 'people' => User::orderBy('name')->get(['id', 'name']), 'who' => $request->integer('person') ?: null]);
    }

    public function data(Request $request)
    {
        return response()->json($this->payload($request));
    }

    private function payload(Request $request): array
    {
        $who = $request->validate(['person' => 'nullable|integer'])['person'] ?? null;
        $rows = Presence::live()->get()->groupBy('user_id');
        $last = Presence::selectRaw('user_id, max(seen_at) as seen')->groupBy('user_id')->pluck('seen', 'user_id');
        $rank = ['online' => 0, 'away' => 1, 'offline' => 2];
        $people = User::with('accessRole:id,name')->where('status', 'active')->orderBy('name')->get()->map(function (User $u) use ($rows, $last) {
            $sessions = $rows[$u->id] ?? collect();
            // The browser used most recently speaks for the person
            $now = $sessions->sortByDesc(fn ($s) => $s->active_at?->timestamp)->first();
            $seen = $now?->active_at ?? (isset($last[$u->id]) ? now()->parse($last[$u->id]) : $u->last_login_at);

            return [
                'id' => $u->id, 'name' => $u->name, 'role' => $u->designation ?: ($u->accessRole?->name ?? 'No role'), 'avatar' => $u->avatar ? asset('storage/'.$u->avatar) : null,
                'state' => $now?->state ?? 'offline', 'section' => $now?->section, 'since' => $now?->signed_in_at?->toIso8601String(), 'last' => $seen?->toIso8601String(),
                'sessions' => $sessions->sortByDesc('seen_at')->map(fn ($s) => ['on' => $s->browser.' on '.$s->device, 'state' => $s->state, 'section' => $s->section, 'since' => $s->signed_in_at?->toIso8601String()])->values(),
            ];
        })->sortBy(fn ($p) => $rank[$p['state']])->values();

        return ['people' => $people, 'counts' => array_merge(['online' => 0, 'away' => 0, 'offline' => 0], $people->countBy('state')->all()), 'sessions' => $rows->flatten(1)->count(), 'activity' => $this->activity($who), 'at' => now()->toIso8601String()];
    }

    /** From the audit log. The names of records are shown to people who may read that log. */
    private function activity(?int $who)
    {
        $names = auth()->user()->allowed('audit.view');

        return AuditLog::whereNotNull('user_id')->when($who, fn ($q) => $q->where('user_id', $who))->latest('id')->limit(120)->get(['id', 'user_name', 'action', 'subject_type', 'subject_id', 'subject_label', 'created_at'])
            // One save can leave several entries, so the same change to the same record is listed once
            ->unique(fn ($l) => $l->subject_id ? "$l->user_name|$l->action|$l->subject_type|$l->subject_id|".$l->created_at->format('YmdH') : $l->id)->take(20)->values()
            ->map(fn ($l) => ['who' => $l->user_name, 'what' => $this->words($l->action, $l->subject_type), 'label' => $names && $l->subject_label !== $l->user_name ? $l->subject_label : null, 'at' => $l->created_at->toIso8601String()]);
    }

    private function words(string $action, ?string $type): string
    {
        $thing = str_replace('_', ' ', (string) $type);

        return match ($action) {
            'login' => 'Signed in', 'logout' => 'Signed out', 'login_failed' => 'Wrong password', 'login_blocked' => 'Sign-in refused', 'password_changed' => 'Password changed', 'access_ended' => 'Access ended',
            'sessions_ended' => 'Signed someone out', 'setup_link' => 'Created a password link', 'denied' => 'Was refused a page', 'exported' => 'Exported data', 'downloaded' => trim('Downloaded a '.$thing), 'assigned' => 'Changed a project team',
            'restored' => 'Restored a backup', 'restore_failed' => 'Restoration failed',
            default => ucfirst(str_replace('_', ' ', $action)).($thing ? ' '.$thing : ''),
        };
    }
}
