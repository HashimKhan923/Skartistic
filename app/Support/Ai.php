<?php

namespace App\Support;

use App\Models\AiUsage;
use App\Models\Integration;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** The connection to the AI service (Anthropic), and the monthly limit nobody can go past. */
class Ai
{

    public static function ready(): bool
    {
        $i = Integration::for('assistant');

        return $i->active && (string) $i->get('token') !== '';
    }

    public static function model(): string
    {
        $m = (string) Setting::get('assistant_model', '');

        return isset(config('assistant.models')[$m]) ? $m : config('assistant.default_model');
    }

    public static function budget(): float
    {
        return (float) Setting::get('assistant_budget', config('assistant.default_budget'));
    }

    public static function daily(): int
    {
        return (int) Setting::get('assistant_daily', config('assistant.default_daily'));
    }

    /** Dollars this month. A call whose answer never arrived counts with the most it can have cost. */
    public static function spent(): float
    {
        return (float) AiUsage::where('created_at', '>=', now()->startOfMonth())->sum('cost');
    }

    public static function asked(User $user): int
    {
        return AiUsage::where('user_id', $user->id)->where('question', true)->where('state', '!=', 'failed')->where('created_at', '>=', today())->count();
    }

    private static function http(string $key): PendingRequest
    {
        return Http::withHeaders(['x-api-key' => $key, 'anthropic-version' => '2026-10-21'])->acceptJson()->withOptions(['allow_redirects' => false])->connectTimeout(15);
    }

    /** Asks for the description of the model, which costs nothing. Throws the reason when the key does not work. */
    public static function check(string $key, string $model): void
    {
        try {
            $r = self::http($key)->timeout(20)->get(config('assistant.url').'/models/'.$model);
        } catch (ConnectionException) {
            throw new \DomainException('The AI service does not answer. Try again in a few minutes.');
        }
        if (! $r->successful()) {
            throw new \DomainException(self::reason($r->status(), $r->json('error.type')));
        }
    }

    /**
     * One paid call. The most it can cost is set aside first, so several people asking at once stay inside the limit.
     *
     * @param  array<int, array{role: string, content: mixed}>  $messages
     * @return array{0: object, 1: AiUsage}
     */
    public static function send(User $user, int $chat, string $model, string $system, array $tools, array $messages, bool $first, bool $last): array
    {
        $price = config("assistant.models.$model") ?? throw new \DomainException('This conversation used a model that is no longer offered. Start a new one.');
        $body = ['model' => $model, 'max_tokens' => config('assistant.max_tokens'), 'cache_control' => ['type' => 'ephemeral'], 'output_config' => ['effort' => 'medium'],
            'system' => [['type' => 'text', 'text' => $system, 'cache_control' => ['type' => 'ephemeral']]], 'tools' => $tools, 'messages' => $messages];
        if ($last) {
            $body['tool_choice'] = ['type' => 'none'];
        }
        if ($price['fallback']) {
            $body['fallbacks'] = 'default';
        }
        $json = json_encode($body, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $most = self::price($price, 0, (int) (strlen($json) / 2.5), 0, config('assistant.max_tokens'));

        $use = Cache::lock('assistant-budget', 10)->block(8, function () use ($user, $chat, $model, $first, $most) {
            if (self::spent() + $most > self::budget()) {
                throw new \DomainException('The monthly limit for the assistant is reached. It works again next month, or when an administrator raises the limit.');
            }

            return AiUsage::create(['user_id' => $user->id, 'user_name' => $user->name, 'chat_id' => $chat, 'model' => $model, 'question' => $first, 'cost' => $most]);
        });

        $fail = function (string $say, string $detail, bool $free = true) use ($use) {
            $use->update(['state' => 'failed'] + ($free ? ['cost' => 0] : []));
            Integrations::note('assistant', false, $detail);
            throw new \DomainException($say);
        };
        $http = self::http((string) Integration::for('assistant')->get('token'))->timeout(170);
        if ($price['fallback']) {
            $http = $http->withHeaders(['anthropic-beta' => 'server-side-fallback-2026-07-01']);
        }
        for ($try = 1; ; $try++) {
            try {
                $r = $http->withBody($json, 'application/json')->post(config('assistant.url').'/messages');
            } catch (ConnectionException $e) {
                // Could not even connect: nothing was charged. Cut off while waiting: it may have been.
                $free = (bool) preg_match('/cURL error (5|6|7|35)\b|Connection timed? ?out|Failed to connect/i', $e->getMessage());
                $fail('The AI service does not answer. Try again in a few minutes.', $free ? 'Could not connect' : 'The answer took too long', $free);
            }
            if ($try === 1 && in_array($r->status(), [429, 500, 502, 503, 529]) && (int) $r->header('retry-after') <= 5) {
                usleep(app()->runningUnitTests() ? 0 : 2000000);

                continue;
            }
            break;
        }
        if (! $r->successful()) {
            $detail = self::reason($r->status(), $r->json('error.type')).' '.Str::limit((string) $r->json('error.message'), 160);
            $fail(in_array($r->status(), [429, 500, 502, 503, 504, 529]) ? 'The AI service is busy. Try again in a minute.' : 'The assistant could not answer. An administrator can see the reason in its settings.', trim($detail));
        }
        // Read as objects: an empty {} must go back as {} and not as []
        $answer = json_decode($r->body());
        if (! isset($answer->content, $answer->stop_reason)) {
            $fail('The AI service sent an answer that cannot be read. Try again.', 'Unreadable answer', false);
        }
        [$cost, $in, $out] = self::cost($answer, $model);
        $use->update(['state' => 'done', 'cost' => $cost, 'tokens_in' => $in, 'tokens_out' => $out]);
        Integrations::note('assistant', true, 'Answering questions');

        return [$answer, $use];
    }

    /** From the numbers in the answer. When another model stepped in, each attempt has its own price. @return array{0: float, 1: int, 2: int} */
    private static function cost(object $answer, string $model): array
    {
        $cost = $in = $out = 0;
        foreach (($answer->usage->iterations ?? null) ?: [$answer->usage ?? (object) []] as $u) {
            $by = $u->model ?? (($u->type ?? '') === 'fallback_message' ? $answer->model ?? '' : $model);
            [$i, $w, $r, $o] = [$u->input_tokens ?? 0, $u->cache_creation_input_tokens ?? 0, $u->cache_read_input_tokens ?? 0, $u->output_tokens ?? 0];
            $cost += self::price(config("assistant.models.$by") ?? config('assistant.unknown'), $i, $w, $r, $o);
            $in += $i + $w + $r;
            $out += $o;
        }

        return [round($cost, 6), $in, $out];
    }

    private static function price(array $p, int $in, int $written, int $read, int $out): float
    {
        // One model costs more once the question is very long
        $more = isset($p['long']) && $in + $written + $read > 100000 ? $p['long'] : 1;

        return $more * (($in + $written * 1.25) * $p['in'] + $read * $p['read'] + $out * $p['out']) / 1000000;
    }

    private static function reason(int $status, ?string $type): string
    {
        return match (true) {
            $status === 401                               => 'The AI service does not accept the key.',
            $status === 402 || $type === 'billing_error'  => 'The account at the AI service has no credit left.',
            $status === 403                               => 'The key may not use this model.',
            $status === 404                               => 'This account may not use the chosen model.',
            $status === 429                               => 'Too many questions at once, or the spending limit at the AI service is reached.',
            $status >= 500                                => 'The AI service has a problem.',
            default                                       => 'The AI service refused the question (error '.$status.').',
        };
    }
}
