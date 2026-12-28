<?php

namespace App\Support;

use App\Models\Bug;
use App\Models\Deployment;
use App\Models\Release;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The path of a release from development to production. */
class Shipping
{
    /** Steps the team sets by hand. Deploying, released, failed and rolled back come only from a deployment. */
    private const NEXT = [
        'development' => ['ready_testing'], 'ready_testing' => ['testing', 'development'], 'testing' => ['passed', 'development'], 'passed' => ['ready', 'development'], 'ready' => ['development'],
        'deploying' => [], 'released' => [], 'failed' => ['ready', 'development'], 'rolled_back' => ['development'],
    ];

    /** @return array<int, string> */
    public static function next(Release $release): array
    {
        return self::NEXT[$release->status];
    }

    public static function move(Release $release, string $to): void
    {
        DB::transaction(function () use ($release, $to) {
            $r = Release::lockForUpdate()->findOrFail($release->id);
            if (! in_array($to, self::NEXT[$r->status])) {
                throw new \DomainException('This cannot follow "'.config('ops.release_statuses')[$r->status].'".');
            }
            if ($r->deployments()->where('environment', 'production')->whereIn('status', Deployment::OPEN)->exists()) {
                throw new \DomainException('A production deployment is open. Finish or cancel it first.');
            }
            if (in_array($to, ['passed', 'ready']) && $open = $r->bugs()->whereIn('status', Bug::UNRESOLVED)->count()) {
                throw new \DomainException($open === 1 ? 'One linked bug is not resolved yet. Resolve it or take it out of this release.' : "$open linked bugs are not resolved yet. Resolve them or take them out of this release.");
            }
            $r->forceFill(['status' => $to])->save();
            $release->refresh();
        });
    }

    /** Returns the message for the person who asked. Production always waits for someone who may approve it. */
    public static function plan(Release $release, string $environment, ?int $person, ?string $note): string
    {
        return DB::transaction(function () use ($release, $environment, $person, $note) {
            $r = Release::lockForUpdate()->findOrFail($release->id);
            if ($environment === 'production' && $r->status !== 'ready') {
                throw new \DomainException('Set the release to "Ready for deployment" first.');
            }
            if ($r->deployments()->where('environment', $environment)->whereIn('status', Deployment::OPEN)->exists()) {
                throw new \DomainException('A deployment to '.strtolower(config('ops.environments')[$environment]).' is already open.');
            }
            $deployment = $r->deployments()->create(['environment' => $environment, 'version' => $r->version, 'person_id' => $person ?? auth()->id(), 'created_by' => auth()->id(), 'log' => $note]);
            if ($environment !== 'production') {
                $deployment->forceFill(['status' => 'approved'])->save();

                return 'Deployment to staging added. Start it when you begin.';
            }

            return Approvals::run('deploy', $deployment, 'Deploy '.$r->project->name.' '.$r->version.' to production', [], $note, ! auth()->user()->allowed('releases.approve'));
        });
    }

    /** Called by Approvals. */
    public static function approve(Deployment $deployment, User $by): void
    {
        if ($deployment->status !== 'waiting') {
            throw new \DomainException('This deployment is no longer waiting for approval.');
        }
        if ($deployment->release->status !== 'ready') {
            throw new \DomainException('The release is no longer ready for deployment.');
        }
        $deployment->forceFill(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now()])->save();
    }

    /** An approval lets the named person carry it out. Others need the right to approve. */
    public static function mayRun(User $user, Deployment $deployment): bool
    {
        return $user->allowed('releases.approve') || ($user->allowed('releases.edit') && ($deployment->environment !== 'production' || $deployment->person_id === $user->id));
    }

    public static function mayConfirm(User $user, Deployment $deployment): bool
    {
        return $user->allowed('releases.approve') || ($user->allowed('releases.edit') && $deployment->environment !== 'production');
    }

    public static function start(Deployment $deployment): void
    {
        self::step($deployment, ['approved'], function (Deployment $d, Release $r) {
            $d->forceFill(['status' => 'running', 'started_at' => now()]);
            $d->environment === 'production' && $r->forceFill(['status' => 'deploying']);
        });
    }

    /** A success is what someone saw on the live version, not the end of a job. */
    public static function confirm(Deployment $deployment, string $checked): void
    {
        self::step($deployment, ['running'], function (Deployment $d, Release $r) use ($checked) {
            $d->forceFill(['status' => 'succeeded', 'finished_at' => now(), 'confirmed_by' => auth()->id(), 'checked' => $checked]);
            if ($d->environment === 'production') {
                $r->forceFill(['status' => 'released', 'released_at' => now()]);
                $r->bugs()->whereNull('fixed_version')->get()->each->update(['fixed_version' => $r->version]);
            }
        });
    }

    public static function fail(Deployment $deployment, string $log): void
    {
        self::step($deployment, ['running'], function (Deployment $d, Release $r) use ($log) {
            $d->forceFill(['status' => 'failed', 'finished_at' => now(), 'log' => trim($d->log."\n".$log)]);
            $d->environment === 'production' && $r->forceFill(['status' => 'failed']);
        });
    }

    public static function rollBack(Deployment $deployment, string $reason): void
    {
        self::step($deployment, ['succeeded', 'failed'], function (Deployment $d, Release $r) use ($reason) {
            if ($r->deployments()->where('environment', $d->environment)->where('id', '>', $d->id)->exists()) {
                throw new \DomainException('Only the latest deployment can be rolled back.');
            }
            $d->forceFill(['status' => 'rolled_back', 'rolled_back_at' => now(), 'rolled_back_by' => auth()->id(), 'rollback_reason' => $reason]);
            $d->environment === 'production' && $r->forceFill(['status' => 'rolled_back']);
        });
    }

    /** Stops a deployment before it begins. */
    public static function cancel(Deployment $deployment): void
    {
        self::step($deployment, ['waiting', 'approved'], function (Deployment $d) {
            $d->forceFill(['status' => 'cancelled', 'finished_at' => now()]);
            \App\Models\Approval::where(['action' => 'deploy', 'subject_type' => 'deployment', 'subject_id' => $d->id, 'status' => 'pending'])->get()->each->update(['status' => 'cancelled', 'decided_at' => now()]);
        });
    }

    private static function step(Deployment $deployment, array $from, callable $change): void
    {
        DB::transaction(function () use ($deployment, $from, $change) {
            $release = Release::lockForUpdate()->findOrFail($deployment->release_id);
            $d = Deployment::lockForUpdate()->findOrFail($deployment->id);
            if (! in_array($d->status, $from)) {
                throw new \DomainException('This cannot be done while the deployment is '.strtolower(config('ops.deployment_statuses')[$d->status]).'.');
            }
            $change($d, $release);
            $d->save();
            $release->save();
            $deployment->refresh();
        });
    }
}
