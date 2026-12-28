<?php

namespace App\Support;

use App\Models\AccessGrant;
use App\Models\Approval;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

/** Sensitive actions either happen now or wait for a second person. */
class Approvals
{
    private const FINANCE = ['payout', 'refund', 'note', 'journal', 'void'];

    /** @return array<string, bool> */
    public static function rules(): array
    {
        $saved = json_decode((string) Setting::get('approval_rules', ''), true) ?: [];

        return array_map(fn ($key) => (bool) ($saved[$key] ?? true), array_combine($keys = array_keys(config('access.approvals')), $keys));
    }

    /** Returns the message for the person who asked. $must: this person may not act alone, whatever the rules say. */
    public static function run(string $action, Model $subject, string $label, array $payload = [], ?string $reason = null, bool $must = false): string
    {
        $user = auth()->user();
        if ($user->isSuper() || (! $must && ! self::rules()[$action])) {
            DB::transaction(fn () => self::execute($action, $subject, $payload, $user));

            return $label.': done.';
        }
        $where = ['action' => $action, 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(), 'status' => 'pending'];
        if (Approval::where($where)->get()->contains(fn ($a) => $a->payload == $payload)) {
            return $label.' is already waiting for approval.';
        }
        Approval::create($where + ['label' => $label, 'payload' => $payload, 'reason' => $reason, 'requested_by' => $user->id]);

        return $label.' was sent for approval. Nothing changes until it is approved.';
    }

    public static function canDecide(User $user, Approval $approval): bool
    {
        if (! $user->allowed('approvals.approve') || $approval->requested_by === $user->id) {
            return $user->isSuper();
        }
        if ($user->isSuper()) {
            return true;
        }
        if ($approval->action === 'delete') {
            return $approval->subject && $user->allowed($approval->subject->accessSection().'.delete') && $approval->subject->isVisibleTo($user);
        }

        if (in_array($approval->action, self::FINANCE)) {
            return $approval->subject && $user->allowed('finance.approve');
        }

        if (in_array($approval->action, ['deploy', 'restore'])) {
            return $approval->subject && ($approval->action === 'deploy' ? $user->allowed('releases.approve') && $approval->subject->release->isVisibleTo($user) : $user->allowed('backups.approve'));
        }

        if ($approval->action === 'campaign') {
            return $approval->subject && $user->allowed('email.approve');
        }

        return $user->allowed($approval->action === 'role' ? 'access.settings' : 'access.edit')
            && $approval->subject && ($approval->action === 'role' ? $approval->subject->isNot($user->accessRole) : $user->canManage($approval->subject))
            && $user->covers(self::abilitiesIn($approval->action, $approval->payload), $approval->payload['scopes'] ?? Role::find($approval->payload['role_id'] ?? null)?->scopes ?? array_fill_keys(array_keys(config('access.sections')), 'assigned'))
            && self::sharedRecordVisible($user, $approval->payload);
    }

    /** A request that shares one record can only be approved by someone who sees that record. */
    private static function sharedRecordVisible(User $user, array $payload): bool
    {
        if (empty($payload['subject_type'])) {
            return true;
        }
        $record = Relation::getMorphedModel($payload['subject_type'])::find($payload['subject_id']);

        return (bool) $record?->isVisibleTo($user);
    }

    public static function decide(Approval $approval, User $user, bool $approve, ?string $comment): Approval
    {
        return DB::transaction(function () use ($approval, $user, $approve, $comment) {
            $approval = Approval::lockForUpdate()->findOrFail($approval->id);
            abort_unless($approval->status === 'pending', 409, 'This request was already decided.');
            abort_unless(self::canDecide($user, $approval) || (! $approve && $user->allowed('approvals.approve') && $approval->requested_by !== $user->id), 403);

            $status = $approve ? 'approved' : 'rejected';
            $outcome = null;
            if ($approve) {
                try {
                    BusinessEvent::once('approval:'.$approval->id, function () use ($approval, $user) {
                        $approval->subject ?? throw new \DomainException('The record no longer exists.');
                        self::execute($approval->action, $approval->subject, $approval->payload, $user);
                    });
                } catch (\DomainException $e) {
                    [$status, $outcome] = ['failed', $e->getMessage()];
                }
            }
            if ($comment) {
                $approval->comments()->create(['user_id' => $user->id, 'body' => $comment]);
            }
            $approval->update(['status' => $status, 'outcome' => $outcome, 'decided_by' => $user->id, 'decided_at' => now()]);

            return $approval;
        });
    }

    /** Abilities a request would hand out. */
    public static function abilitiesIn(string $action, array $payload): array
    {
        return match ($action) {
            'role'  => $payload['permissions'] ?? [],
            'user'  => ($role = Role::find($payload['role_id'] ?? null)) ? ($role->is_super ? ['super'] : $role->permissions) : [],
            'grant' => array_filter([$payload['ability'] ?? null]),
            default => [],
        };
    }

    private static function execute(string $action, Model $subject, array $payload, User $by): void
    {
        switch ($action) {
            case 'delete':
                $subject->delete();
                break;
            case 'role':
                $subject->update($payload);
                break;
            case 'user':
                $role = Role::find($payload['role_id']) ?? throw new \DomainException('That role no longer exists.');
                if ($subject->isSuper() && ! $role->is_super && self::otherSupers($subject) === 0) {
                    throw new \DomainException('At least one active Super Admin is needed.');
                }
                $subject->forceFill(['role_id' => $role->id, 'role' => $role->is_super ? 'admin' : 'staff'])->save();
                break;
            case 'grant':
                if (! empty($payload['expires_at']) && now()->gte($payload['expires_at'])) {
                    throw new \DomainException('The end date has already passed.');
                }
                AccessGrant::create($payload + ['user_id' => $subject->getKey(), 'granted_by' => $by->id]);
                break;
            case 'deploy':
                Shipping::approve($subject, $by);
                break;
            case 'campaign':
                Campaigns::launch($subject, $payload);
                break;
            case 'restore':
                if ($subject->status !== 'waiting') {
                    throw new \DomainException('This restoration is no longer waiting for approval.');
                }
                $subject->forceFill(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now()])->save();
                break;
            default:
                Finance::perform($action, $subject, $payload);
        }
    }

    public static function otherSupers(User $user): int
    {
        return User::whereKeyNot($user->id)->where('status', 'active')->where(fn ($q) => $q->whereNull('access_expires_at')->orWhere('access_expires_at', '>', now()))
            ->whereHas('accessRole', fn ($q) => $q->where('is_super', true))->count();
    }
}
