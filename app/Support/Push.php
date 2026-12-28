<?php

namespace App\Support;

use App\Models\PushDevice;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Notifications on phones and browsers. The message that goes through Google, Apple or Mozilla is empty:
 * it only wakes the browser, which then asks this dashboard for the text. So no business data leaves.
 */
class Push
{
    /** @return array{public: string, private: string} our own key pair, made on first use */
    private static function keys(): array
    {
        $read = fn () => ($v = Setting::get('push_keys')) ? json_decode(Crypt::decryptString($v), true) : null;

        return $read() ?? Cache::lock('push-keys', 10)->block(5, function () use ($read) {
            if ($have = $read()) {
                return $have;
            }
            $conf = ['config' => resource_path('openssl.cnf'), 'curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC, 'private_key_bits' => 2048];
            $key = openssl_pkey_new($conf);
            if (! $key || ! openssl_pkey_export($key, $pem, null, $conf)) {
                throw new \DomainException('This server cannot make the key for phone notifications.');
            }
            $ec = openssl_pkey_get_details($key)['ec'];
            $made = ['public' => self::b64("\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)), 'private' => $pem];
            Setting::withoutEvents(fn () => Setting::set('push_keys', Crypt::encryptString(json_encode($made))));

            return $made;
        });
    }

    public static function publicKey(): string
    {
        return self::keys()['public'];
    }

    private static function b64(string $v): string
    {
        return rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
    }

    /** The signed note that proves a message comes from us. */
    public static function token(string $endpoint): string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';
        $body = self::b64('{"typ":"JWT","alg":"ES256"}').'.'.self::b64(json_encode(['aud' => 'https://'.parse_url($endpoint, PHP_URL_HOST), 'exp' => now()->addHours(12)->timestamp, 'sub' => 'https://'.$host], JSON_UNESCAPED_SLASHES));
        openssl_sign($body, $der, self::keys()['private'], OPENSSL_ALGO_SHA256);
        // OpenSSL wraps the two numbers; the web standard wants them bare, 32 bytes each
        $n = ord($der[3]);
        $r = substr($der, 4, $n);
        $s = substr($der, 6 + $n);

        return $body.'.'.self::b64(collect([$r, $s])->map(fn ($v) => str_pad(ltrim($v, "\0"), 32, "\0", STR_PAD_LEFT))->implode(''));
    }

    public static function allowed(string $endpoint): bool
    {
        $u = parse_url($endpoint);

        return ($u['scheme'] ?? '') === 'https' && ! isset($u['port']) && ! isset($u['user']) && Str::is(config('notify.push_hosts'), strtolower($u['host'] ?? ''));
    }

    /** @return array{0: string, 1: ?string} sent, retry or failed, with the reason */
    public static function wake(User $user, bool $urgent = false): array
    {
        $devices = PushDevice::where('user_id', $user->id)->get();
        if ($devices->isEmpty()) {
            return ['failed', 'No phone or browser is connected.'];
        }
        $ok = $again = false;
        $why = null;
        foreach ($devices as $d) {
            try {
                $r = Http::withHeaders(['Authorization' => 'vapid t='.self::token($d->endpoint).', k='.self::publicKey(), 'TTL' => '86400', 'Urgency' => $urgent ? 'high' : 'normal'])
                    ->withOptions(['allow_redirects' => false])->timeout(12)->withBody('', 'application/octet-stream')->post($d->endpoint);
            } catch (\Illuminate\Http\Client\ConnectionException) {
                $again = true;
                $why = 'The delivery service did not answer.';

                continue;
            }
            if ($r->successful()) {
                $ok = true;
                $d->forceFill(['last_ok_at' => now()])->saveQuietly();
            } elseif (in_array($r->status(), [404, 410])) {
                $d->delete(); // switched off on the device
                $why ??= 'The device no longer accepts notifications.';
            } else {
                $again = $again || $r->status() === 429 || $r->serverError();
                $why = 'The delivery service refused it ('.$r->status().').';
            }
        }

        return $ok ? ['sent', null] : [$again ? 'retry' : 'failed', $why];
    }
}
