<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Audit
{
    private const IGNORE = [\App\Models\AuditLog::class, \App\Models\Activity::class, \App\Models\PageView::class, \App\Models\ApprovalComment::class, \App\Models\JournalLine::class, \App\Models\PaymentAllocation::class, \App\Models\ContractPeriod::class, \App\Models\EngagementUpdate::class, \App\Models\Presence::class, \App\Models\BugUpdate::class, \App\Models\KnowledgeVersion::class, \App\Models\EmailMessage::class, \App\Models\EmailClick::class, \App\Models\Notice::class, \App\Models\NoticeSend::class, \App\Models\PushDevice::class, \App\Models\AiChat::class, \App\Models\AiMessage::class, \App\Models\AiUsage::class, \App\Models\AiDraft::class];

    private const HIDE = '~password|token|secret|api_key|private_key|^config$~i';

    /** True while the daily job runs, so its changes are not put on whoever happened to open a page. */
    public static bool $system = false;

    public static function record(string $action, ?Model $subject = null, ?string $label = null, array $old = [], array $new = []): AuditLog
    {
        $user = self::$system ? null : auth()->user();
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
        $row = [
            'user_id'       => $user?->id,
            'user_name'     => $user?->name ?? ($request && ! self::$system ? null : 'System'),
            'action'        => $action,
            'subject_type'  => $subject ? Str::snake(class_basename($subject)) : null,
            'subject_id'    => $subject?->getKey() === null ? null : (string) $subject->getKey(),
            'subject_label' => Str::limit($label ?? self::label($subject), 240) ?: null,
            'old_values'    => $old ? json_encode($old, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null,
            'new_values'    => $new ? json_encode($new, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null,
            'ip'            => $request?->ip(),
            'user_agent'    => $request ? Str::limit((string) $request->userAgent(), 240) : null,
            'session'       => $request?->hasSession() ? substr(hash('sha256', $request->session()->getId()), 0, 16) : null,
            'created_at'    => now()->format('Y-m-d H:i:s'),
        ];

        $log = (new AuditLog)->setRawAttributes($row + ['signature' => self::sign($row)]);
        $log->save();

        return $log;
    }

    /** Listens to every model, so a new module is covered from its first day. */
    public static function model(string $event, Model $model): void
    {
        if ((! auth()->check() && ! self::$system) || in_array($model::class, self::IGNORE) || ! str_starts_with($model::class, 'App\\Models\\')) {
            return;
        }
        $old = $new = [];
        if ($event === 'updated') {
            foreach (array_diff_key($model->getChanges(), array_flip(['updated_at', 'remember_token', 'last_login_at', 'is_read'])) as $key => $value) {
                [$old[$key], $new[$key]] = self::difference($model->getRawOriginal($key), $value);
            }
            if (! $new) {
                return;
            }
        } elseif ($event === 'created') {
            $new = $model->getAttributes();
        } else {
            $old = $model->getRawOriginal();
        }
        self::record($event, $model, null, self::clean($old, $model), self::clean($new, $model));
    }

    public static function sign(array $row): string
    {
        $fields = ['user_id', 'user_name', 'action', 'subject_type', 'subject_id', 'subject_label', 'old_values', 'new_values', 'ip', 'user_agent', 'session', 'created_at'];

        return hash_hmac('sha256', json_encode(array_map(fn ($f) => ($row[$f] ?? null) === null ? null : (string) $row[$f], $fields), JSON_INVALID_UTF8_SUBSTITUTE), (string) config('app.key'));
    }

    /** For JSON columns only the parts that changed are kept. */
    private static function difference(mixed $before, mixed $after): array
    {
        $a = is_string($before) ? json_decode($before, true) : null;
        $b = is_string($after) ? json_decode($after, true) : null;
        if (! is_array($a) || ! is_array($b) || array_is_list($a) || array_is_list($b)) {
            return [$before, $after];
        }
        $keys = array_filter(array_keys($a + $b), fn ($k) => ($a[$k] ?? null) !== ($b[$k] ?? null));

        return [array_intersect_key($a, array_flip($keys)), array_intersect_key($b, array_flip($keys))];
    }

    private static function clean(array $values, Model $model): array
    {
        $secret = $model instanceof \App\Models\Setting && preg_match(self::HIDE, (string) $model->key);
        foreach ($values as $key => $value) {
            if ($value === null || $value === '') {
                $values[$key] = null;
            } elseif (($key !== 'must_change_password' && preg_match(self::HIDE, (string) $key)) || ($secret && $key === 'value')) {
                $values[$key] = '[hidden]';
            } elseif (is_string($value)) {
                $values[$key] = Str::limit($value, 2000);
            }
        }

        return array_diff_key($values, ['created_at' => 1, 'updated_at' => 1]);
    }

    private static function label(?Model $model): string
    {
        foreach (['number', 'name', 'title', 'key', 'label', 'question', 'email', 'message'] as $key) {
            if ($model && ($value = $model->getAttribute($key)) && is_string($value)) {
                return $value;
            }
        }

        return $model ? '#'.$model->getKey() : '';
    }
}
