<?php

namespace App\Support;

use App\Models\Bug;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The rules of the bug tracker: which step follows which, and what each one leaves in the history. */
class Tracker
{
    private const NEXT = [
        'open' => ['progress', 'resolved', 'closed'], 'assigned' => ['progress', 'resolved', 'closed'], 'progress' => ['testing', 'resolved', 'closed'], 'testing' => ['resolved', 'progress'],
        'resolved' => ['closed', 'reopened'], 'reopened' => ['progress', 'testing', 'resolved', 'closed'], 'closed' => ['reopened'],
    ];

    /** @return array<int, string> */
    public static function next(Bug $bug): array
    {
        return self::NEXT[$bug->status];
    }

    public static function move(Bug $bug, string $to, ?string $note = null, ?int $release = null): void
    {
        DB::transaction(function () use ($bug, $to, $note, $release) {
            $b = Bug::lockForUpdate()->findOrFail($bug->id);
            if (! in_array($to, self::NEXT[$b->status])) {
                throw new \DomainException('This bug is '.strtolower(config('ops.bug_statuses')[$b->status]).', so that step is not possible.');
            }
            $before = $b->status;
            $b->status = $to;
            if ($to === 'resolved') {
                $b->forceFill(['resolution' => $note, 'resolved_at' => now(), 'resolved_by' => auth()->id()]);
                if ($release) {
                    $b->release_id = $release;
                    $b->load('release');
                    $b->fixed_version = $b->release->version;
                }
            } elseif ($to === 'reopened') {
                $b->forceFill(['resolved_at' => null, 'resolved_by' => null, 'reopened' => $b->reopened + 1]);
            }
            $b->save();
            self::note($b, config('ops.bug_statuses')[$before].' to '.config('ops.bug_statuses')[$to].($note ? ': '.$note : ''));
            $bug->refresh();
        });
    }

    public static function assign(Bug $bug, ?int $person): void
    {
        DB::transaction(function () use ($bug, $person) {
            $b = Bug::lockForUpdate()->findOrFail($bug->id);
            if ((int) $b->assigned_to === (int) $person) {
                return;
            }
            $b->forceFill(['assigned_to' => $person, 'assigned_by' => auth()->id(), 'assigned_at' => $person ? now() : null]);
            if ($person && $b->status === 'open') {
                $b->status = 'assigned';
            } elseif (! $person && $b->status === 'assigned') {
                $b->status = 'open';
            }
            $b->save();
            self::note($b, $person ? 'Assigned to '.User::find($person)->name : 'Taken off its developer');
            $bug->refresh();
        });
    }

    /** Edits leave a short line, so the history says when a priority or date moved. */
    public static function change(Bug $bug, array $data): void
    {
        DB::transaction(function () use ($bug, $data) {
            $bug->fill($data);
            $words = [];
            foreach (['priority' => 'levels', 'severity' => 'levels', 'type' => 'bug_types'] as $key => $list) {
                if ($bug->isDirty($key)) {
                    $words[] = ucfirst($key).' '.config("ops.$list")[$bug->getOriginal($key)].' to '.config("ops.$list")[$bug->$key];
                }
            }
            if ($bug->isDirty('target_date')) {
                $words[] = 'Target date '.($bug->target_date?->format('j M Y') ?? 'removed');
            }
            if (! $words && $bug->isDirty(['title', 'description', 'steps', 'affected_version', 'fixed_version', 'project_id', 'release_id', 'repeat_of'])) {
                $words[] = 'Details changed';
            }
            $bug->save();
            $words && self::note($bug, implode('. ', $words));
        });
    }

    public static function note(Bug $bug, string $body, string $kind = 'change'): void
    {
        $bug->updates()->create(['user_id' => auth()->id(), 'kind' => $kind, 'body' => $body]);
    }

    /** Bugs in the same project that share most of the words of this title: it may have happened before. */
    public static function similar(Bug $bug, User $user)
    {
        $words = fn ($t) => array_unique(array_filter(preg_split('/[^\p{L}\p{N}]+/u', Str::lower($t)), fn ($w) => mb_strlen($w) > 3));
        $mine = $words($bug->title);
        if (count($mine) < 2) {
            return collect();
        }

        return Bug::visibleTo($user)->whereKeyNot($bug->id)->where('project_id', $bug->project_id)->where(fn ($q) => $q->whereNull('repeat_of')->orWhere('repeat_of', '!=', $bug->id))->latest('id')->limit(300)->get(['id', 'title', 'status', 'created_at', 'project_id'])
            ->filter(fn ($b) => count(array_intersect($mine, $words($b->title))) >= max(2, (int) ceil(count($mine) * 0.6)))->take(4)->values();
    }
}
