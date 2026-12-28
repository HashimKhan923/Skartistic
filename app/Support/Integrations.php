<?php

namespace App\Support;

use App\Models\EmailAccount;
use App\Models\Integration;
use App\Models\NoticeSend;
use App\Models\PushDevice;
use App\Models\Setting;
use App\Services\InstagramFeed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The outside services: what is connected, whether it works, and what has to be done by hand. */
class Integrations
{
    public const STATES = ['on' => ['Working', 'badge-ok'], 'set' => ['Switched on', 'badge-purple'], 'wait' => ['Not used yet', 'badge-yellow'], 'bad' => ['Not working', 'badge-red'], 'off' => ['Not connected', 'badge-yellow'], 'hand' => ['By hand', 'badge-warn']];

    /** Writes down what really happened. Routine successes only move the time, so the log shows changes and not noise. */
    public static function note(string $service, bool $ok, string $note, bool $log = false): void
    {
        $i = Integration::for($service);
        $was = $i->exists ? ! $i->failing : null;
        $i->forceFill($ok ? ['last_ok_at' => now()] : ['last_error_at' => now(), 'last_error' => Str::limit($note, 290)])->saveQuietly();
        // Both can fall in the same second; the later one counts
        if ($ok && $i->last_error_at && ! $i->last_error_at->lt($i->last_ok_at)) {
            $i->forceFill(['last_error_at' => $i->last_ok_at->copy()->subSecond()])->saveQuietly();
        }
        if ($log || ! $ok || $was !== true) {
            $same = ! $log && ! $ok && ($last = DB::table('integration_logs')->where('service', $service)->latest('id')->first()) && ! $last->ok && $last->note === Str::limit($note, 290) && $last->created_at > now()->subHours(6);
            $same || DB::table('integration_logs')->insert(['service' => $service, 'ok' => $ok, 'note' => Str::limit($note, 290), 'user_id' => auth()->id(), 'created_at' => now()]);
        }
    }

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        $own = fn (string $key) => Integration::for($key);
        $box = EmailAccount::main();
        $sent = NoticeSend::where('channel', 'push')->where('status', 'sent')->latest('sent_at')->first();
        $fail = NoticeSend::where('channel', 'push')->where('status', 'failed')->latest('updated_at')->first();
        $devices = PushDevice::count();
        $tags = array_keys(array_filter(['Google Analytics' => Setting::get('google_analytics_id'), 'Google Tag Manager' => Setting::get('google_tag_manager_id'), 'Meta Pixel' => Setting::get('facebook_pixel_id')]));
        $state = fn (Integration $i) => ! $i->active ? 'off' : ($i->failing ? 'bad' : ($i->last_ok_at ? 'on' : 'wait'));
        $row = fn (Integration $i) => ['state' => $state($i), 'ok' => $i->last_ok_at, 'error' => $i->last_error, 'error_at' => $i->last_error_at];
        $insta = $own('instagram');
        $handle = Setting::get('social_instagram');

        return [
            'mailbox' => ['group' => 'Email', 'icon' => 'mail', 'name' => 'Mailbox', 'text' => $box ? 'Emails leave from '.$box->email.'.' : 'Sends invoices, reminders, campaigns and notifications by email.', 'route' => 'admin.email.mailboxes.index',
                'state' => ! $box ? 'off' : ($box->badge[0] === 'Not working' ? 'bad' : ($box->last_ok_at ? 'on' : 'wait')), 'ok' => $box?->last_ok_at, 'error' => $box?->last_error, 'error_at' => $box?->last_error_at],
            'offsite' => ['group' => 'Backups', 'icon' => 'cloud', 'name' => 'Cloud storage for backups', 'text' => 'Keeps a copy of the newest backups outside this server.'] + $row($own('offsite')),
            'leads' => ['group' => 'Website', 'icon' => 'link', 'name' => 'Leads from other tools', 'text' => 'Another website or a tool like Zapier or Make can send enquiries into Messages.'] + $row($own('leads')),
            'instagram' => ['group' => 'Website', 'icon' => 'instagram', 'name' => 'Instagram on the homepage', 'text' => 'Shows your latest posts. Works with your public profile, or with an access token.']
                + ['state' => ! $handle && ! $insta->get('token') ? 'off' : ($insta->last_error_at && (! $insta->last_ok_at || $insta->last_error_at->gt($insta->last_ok_at)) ? 'bad' : ($insta->last_ok_at ? 'on' : 'wait'))] + $row($insta),
            'tags' => ['group' => 'Website', 'icon' => 'activity', 'name' => 'Google and Meta tracking', 'text' => $tags ? implode(', ', $tags).' on the website. These services do not tell us whether they count, so look there now and then.' : 'Google Analytics, Tag Manager and Meta Pixel.', 'route' => 'admin.seo.index', 'state' => $tags ? 'set' : 'off'],
            'assistant' => ['group' => 'AI', 'icon' => 'sparkle', 'name' => 'AI assistant', 'text' => 'Answers questions from your records and prepares drafts. Runs on Claude by Anthropic, paid by use.', 'route' => 'admin.assistant.settings'] + $row($own('assistant')),
            'push' => ['group' => 'Notifications', 'icon' => 'smartphone', 'name' => 'Phones and browsers', 'text' => $devices ? $devices.' connected '.Str::plural('device', $devices).'.' : 'Everyone connects their own device under Notifications.', 'route' => 'admin.notices.index',
                'state' => ! $devices ? 'off' : ($fail && (! $sent || $fail->updated_at->gt($sent->sent_at)) ? 'bad' : ($sent ? 'on' : 'wait')), 'ok' => $sent?->sent_at, 'error' => $fail?->error, 'error_at' => $fail?->updated_at],
            'whatsapp' => ['group' => 'By hand for now', 'icon' => 'message', 'name' => 'WhatsApp Business', 'text' => 'Write here, send in WhatsApp yourself. Automatic messages need a WhatsApp Business account.', 'state' => 'hand'],
            'payments' => ['group' => 'By hand for now', 'icon' => 'dollar', 'name' => 'Online payments', 'text' => 'No payment company is connected. Record each payment after you have seen it in your account.', 'state' => 'hand'],
            'hosting' => ['group' => 'By hand for now', 'icon' => 'server', 'name' => 'Hosting and domains', 'text' => 'Dates and costs are tracked here. You renew at the provider and confirm it here.', 'state' => 'hand'],
        ];
    }

    /** Really tries the service. @return array{0: bool, 1: string} */
    public static function check(string $key): array
    {
        if ($key === 'offsite') {
            try {
                (CloudStore::connected() ?? throw new \DomainException('Not connected.'))->check();
            } catch (\DomainException $e) {
                self::note('offsite', false, 'Check: '.$e->getMessage(), true);

                return [false, $e->getMessage()];
            }
            self::note('offsite', true, 'Check: writing, reading and deleting work', true);

            return [true, 'Writing, reading and deleting work.'];
        }
        $r = app(InstagramFeed::class)->diagnose(Setting::pluck('value', 'key')->all());
        self::note('instagram', $r['ok'], 'Check: '.$r['message'], true);

        return [$r['ok'], $r['message']];
    }

    /** For the health page: only what is connected. */
    public static function checks(): array
    {
        return collect(self::all())->only(['offsite', 'leads', 'instagram', 'assistant'])->filter(fn ($s) => $s['state'] !== 'off')
            ->map(fn ($s) => [$s['name'], ['on' => true, 'bad' => false][$s['state']] ?? null, $s['state'] === 'bad' ? (string) $s['error'] : ($s['ok'] ? 'Last worked '.$s['ok']->format('j M, H:i') : 'Not used yet')])->values()->all();
    }

    /** A new secret address for incoming leads. */
    public static function newAddress(): string
    {
        $i = Integration::for('leads');
        $i->forceFill(['active' => true, 'config' => ['token' => $token = Str::random(48)]])->save();

        return $token;
    }

    /** The same delivery twice, for example because the other side tried again. */
    public static function firstTime(string $id): bool
    {
        return Cache::add('lead-in:'.hash('sha256', $id), 1, now()->addDays(2));
    }
}
