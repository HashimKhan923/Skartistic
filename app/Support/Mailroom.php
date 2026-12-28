<?php

namespace App\Support;

use App\Models\EmailAccount;
use App\Models\EmailBlock;
use App\Models\EmailCampaign;
use App\Models\EmailMessage;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** The queue: takes emails in once, sends them within the limits, and records what the mail server said. */
class Mailroom
{
    /** Tests put their own mail server here. */
    public static ?\Closure $transport = null;

    public static ?\Closure $dns = null;

    /** Puts one email in the queue. The same event_key never gives a second email: then the answer is null. */
    public static function queue(array $row): ?EmailMessage
    {
        $row += ['token' => EmailMessage::token(), 'status' => 'queued', 'created_by' => Audit::$system ? null : auth()->id()];
        $row['to_email'] = mb_strtolower(trim($row['to_email']));
        $model = new EmailMessage($row);
        $new = EmailMessage::query()->toBase()->insertOrIgnore($model->getAttributes() + ['created_at' => now(), 'updated_at' => now()]);

        return $new ? EmailMessage::where('token', $row['token'])->first() : null;
    }

    /** Sends right after the page was delivered, so nobody waits for the mail server and no scheduled job is needed. */
    public static function soon(): void
    {
        defer(fn () => self::tick(20), 'mailroom');
    }

    /** What runs every minute, and also while an email page is open. */
    public static function tick(int $seconds = 45): void
    {
        if (Cache::add('client-mail:'.now()->format('YmdH'), 1, 7200)) {
            rescue(fn () => ClientMail::reminders());
        }
        if (Cache::add('mail-bounces', 1, 600)) {
            foreach (EmailAccount::where('active', true)->whereNotNull('imap_host')->get() as $account) {
                rescue(fn () => Bounces::read($account));
            }
        }
        self::work($seconds);
    }

    public static function work(int $seconds = 45): int
    {
        $lock = Cache::lock('mailroom', $seconds + 90);
        if (! $lock->get()) {
            return 0;
        }
        $sent = 0;
        try {
            $end = microtime(true) + $seconds;
            // A server that stopped in the middle leaves the answer open. Sending again could mean two copies.
            EmailMessage::where('status', 'sending')->where('claimed_at', '<', now()->subMinutes(15))->update(['status' => 'failed', 'error' => 'The sending was interrupted, so it is not known whether it arrived. It is not repeated by itself, to avoid a second copy.']);
            Campaigns::startDue();
            $main = EmailAccount::main()?->id;
            foreach (EmailAccount::where('active', true)->where(fn ($q) => $q->whereNull('wait_until')->orWhere('wait_until', '<=', now()))->orderByDesc('is_default')->get() as $account) {
                $sent += self::empty($account, $account->id === $main, $end);
            }
            Campaigns::finish();
        } finally {
            $lock->release();
        }

        return $sent;
    }

    private static function empty(EmailAccount $account, bool $main, float $end): int
    {
        $server = null;
        $sent = 0;
        // Campaigns leave a tenth of the day free, so an invoice never waits behind a newsletter
        $keep = (int) ceil($account->daily_limit * .1);
        while (microtime(true) < $end && ($room = $account->room()) > 0) {
            $next = EmailMessage::where('status', 'queued')->where(fn ($q) => $q->whereNull('next_at')->orWhere('next_at', '<=', now()))
                ->where(fn ($q) => $q->where('account_id', $account->id)->when($main, fn ($w) => $w->orWhereNull('account_id')))
                ->where(fn ($q) => $q->where('kind', '!=', 'campaign')->when($account->daily_limit - $account->sentSince(now()->subDay()) > $keep, fn ($w) => $w->orWhereIn('campaign_id', EmailCampaign::where('status', 'sending')->select('id'))))
                ->orderByRaw("case kind when 'campaign' then 2 when 'team' then 1 else 0 end")->orderBy('id')->first();
            // The claim is one statement, so two workers can never take the same email
            if (! $next) {
                break;
            }
            if (! EmailMessage::whereKey($next->id)->where('status', 'queued')->update(['status' => 'sending', 'claimed_at' => now(), 'account_id' => $account->id])) {
                continue;
            }
            $next->refresh();
            try {
                $mail = self::build($next, $account);
            } catch (\Throwable $e) {
                $e instanceof \DomainException || report($e);
                $next->update(['status' => $e instanceof \DomainException ? 'skipped' : 'failed', 'error' => $e instanceof \DomainException ? $e->getMessage() : 'The email could not be put together.']);

                continue;
            }
            if (! $server) {
                try {
                    $server = self::connect($account);
                } catch (\Throwable $e) {
                    EmailMessage::whereKey($next->id)->update(['status' => 'queued', 'claimed_at' => null]);
                    self::trouble($account, $e->getMessage());

                    return $sent;
                }
            }
            if (! self::deliver($next, $mail, $server, $account)) {
                $server = null; // the connection may be broken, so the next email gets a new one
                if ($account->refresh()->wait_until?->isFuture()) {
                    break;
                }

                continue;
            }
            $sent++;
        }
        $server && rescue(fn () => $server->stop(), null, false);

        return $sent;
    }

    private static function deliver(EmailMessage $m, Email $mail, object $server, EmailAccount $account): bool
    {
        try {
            $server->send($mail, new Envelope(new Address($account->email), [new Address($m->to_email)]));
        } catch (TransportExceptionInterface $e) {
            $said = Str::limit(trim(preg_replace('/\s+/', ' ', $e->getMessage())), 450);
            $code = (int) $e->getCode();
            $deep = preg_match('/\b([245])\.(\d{1,3})\.\d{1,3}\b/', $said, $x) ? $x[1].'.'.$x[2] : '';
            if ($code >= 400 && $code < 500) {
                $wait = config('email.attempts')[$m->attempts] ?? null;
                $m->update($wait ? ['status' => 'queued', 'attempts' => $m->attempts + 1, 'next_at' => now()->addMinutes($wait), 'error' => $said] : ['status' => 'failed', 'attempts' => $m->attempts + 1, 'error' => $said]);
                if (preg_match('/rate|limit|quota|too many/i', $said)) {
                    self::trouble($account, $said, 30);
                }
            } elseif ($code >= 500) {
                $gone = in_array($code, [550, 551, 553]) && $deep !== '5.7' && ($deep === '5.1' || preg_match('/no such|unknown|not exist|does ?n.t exist|invalid (mailbox|recipient)|user not found|mailbox (unavailable|not found)/i', $said));
                $m->update(['status' => $gone ? 'bounced' : 'failed', 'bounced_at' => $gone ? now() : null, 'attempts' => $m->attempts + 1, 'error' => $said]);
                $gone && EmailBlock::put($m->to_email, 'bounced', $said);
            } else {
                $m->update(['status' => 'failed', 'attempts' => $m->attempts + 1, 'error' => 'The connection broke while sending, so it is not known whether it arrived. '.$said]);
            }

            return false;
        } catch (\Throwable $e) {
            report($e);
            $m->update(['status' => 'failed', 'attempts' => $m->attempts + 1, 'error' => Str::limit($e->getMessage(), 450)]);

            return false;
        }
        $m->update(['status' => 'sent', 'sent_at' => now(), 'attempts' => $m->attempts + 1, 'error' => null]);
        EmailAccount::whereKey($account->id)->toBase()->update(['last_ok_at' => now(), 'wait_until' => null]);

        return true;
    }

    private static function trouble(EmailAccount $account, string $said, int $minutes = 10): void
    {
        EmailAccount::whereKey($account->id)->toBase()->update(['last_error' => Str::limit(trim(preg_replace('/\s+/', ' ', $said)), 450), 'last_error_at' => now(), 'wait_until' => now()->addMinutes($minutes)]);
    }

    /** Opens the connection and signs in, or throws what the server said. */
    public static function connect(EmailAccount $account): object
    {
        if (self::$transport) {
            $server = (self::$transport)($account);
            $server->start();

            return $server;
        }
        $server = new EsmtpTransport($account->host, $account->port, $account->port === 465 ? true : null);
        // Only a mail server on this very computer may be reached without encryption
        $server->setRequireTls($account->port !== 465 && ! in_array($account->host, ['127.0.0.1', 'localhost']));
        $server->setUsername($account->username)->setPassword($account->password);
        $server->getStream()->setTimeout(15);
        $server->setLocalDomain(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost');
        $server->start();

        return $server;
    }

    /** Signs in without sending anything. Returns what went wrong, or null. */
    public static function check(EmailAccount $account): ?string
    {
        try {
            self::connect($account)->stop();
        } catch (\Throwable $e) {
            self::trouble($account, $e->getMessage(), 0);

            return Str::limit(preg_replace('/\s+/', ' ', $e->getMessage()), 300);
        }
        EmailAccount::whereKey($account->id)->toBase()->update(['last_ok_at' => now(), 'wait_until' => null]);

        return null;
    }

    /* ── One email ── */

    private static function build(EmailMessage $m, EmailAccount $account): Email
    {
        if ($why = EmailBlock::reasonFor($m->to_email, $m->kind === 'campaign')) {
            throw new \DomainException('Not sent: '.lcfirst($why).'.');
        }
        $headers = [];
        $name = $account->name;
        if ($m->kind === 'campaign') {
            if (! $m->contact || $m->contact->status !== 'subscribed') {
                throw new \DomainException('Not sent: this person is no longer subscribed.');
            }
            $name = $m->campaign->from_name ?: $name;
            [$title, $html] = [self::title($m), self::campaignHtml($m)];
            $headers = ['List-Unsubscribe' => '<'.route('email.unsubscribe', $m->token).'>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'];
        } elseif ($m->html === null) {
            [$title, $html] = ClientMail::build($m); // written now, so it shows today's amounts
            $m->update(['title' => Str::limit($title, 240), 'html' => $html]);
        } else {
            [$title, $html] = [$m->title, $m->html];
        }
        $mail = (new Email)->from(new Address($account->email, $name))->to(new Address($m->to_email, (string) $m->to_name))->subject($title)->html($html)->text(EmailDesign::text($html));
        if ($reply = $m->data['reply_to'] ?? $account->reply_to) {
            $mail->replyTo($reply);
        }
        foreach ($headers as $key => $value) {
            $mail->getHeaders()->addTextHeader($key, $value);
        }
        // Mail servers repeat this number in their failure notice, which is how a bounce finds its email
        $mail->getHeaders()->addIdHeader('Message-ID', 'sk.'.$m->token.'@'.$account->domain);
        foreach ($m->attachments ?? [] as $file) {
            Storage::disk('local')->exists($file['path']) || throw new \DomainException('Not sent: the attached file no longer exists.');
            $mail->attachFromPath(Storage::disk('local')->path($file['path']), $file['name'], $file['mime']);
        }

        return $mail;
    }

    public static function title(EmailMessage $m): string
    {
        return EmailDesign::fill((string) $m->campaign->subject, self::person($m), false);
    }

    /** A campaign email as this person gets it. $live adds the counting of opens and clicks. */
    public static function campaignHtml(EmailMessage $m, bool $live = true): string
    {
        $leave = route('email.unsubscribe', $m->token);
        $html = EmailDesign::fill((string) $m->campaign->html, self::person($m) + self::footer($leave, route('email.view', $m->token)));
        if (! $live) {
            return $html;
        }
        $html = preg_replace_callback('~(<a\b[^>]*?href=")(https?://[^"]+)"~i', function ($x) use ($m) {
            $url = html_entity_decode($x[2], ENT_QUOTES);

            return str_contains($url, '/e/u/') || str_contains($url, '/e/v/') ? $x[0] : $x[1].e(self::clickUrl($m->token, $url)).'"';
        }, $html);
        $dot = '<img src="'.route('email.open', $m->token).'" alt="" width="1" height="1" style="display:block;width:1px;height:1px;border:0">';

        return preg_match('~</body>~i', $html) ? preg_replace('~</body>~i', $dot.'</body>', $html, 1) : $html.$dot;
    }

    /** @return array<string, string|HtmlString|null> */
    public static function footer(?string $leave, ?string $view = null): array
    {
        if (! $leave) {
            return ['unsubscribe' => new HtmlString('')];
        }
        $a = fn ($url, $t) => '<a href="'.e($url).'" style="color:inherit;text-decoration:underline">'.$t.'</a>';
        $address = trim((string) preg_replace('/\s+/', ' ', (string) Setting::get('site_address')));

        return ['unsubscribe' => new HtmlString('You get this email because you agreed to hear from '.e(self::ourName()).'.<br>'.($address ? e($address).'<br>' : '').$a($leave, 'Unsubscribe').($view ? ' &nbsp;|&nbsp; '.$a($view, 'View in browser') : ''))];
    }

    public static function ourName(): string
    {
        return Setting::get('site_name') ?: 'SK Artistic';
    }

    /** @return array<string, ?string> */
    public static function person(EmailMessage $m): array
    {
        $c = $m->contact;

        return self::names($c?->name ?? $m->to_name, $c?->company, $m->to_email);
    }

    public static function names(?string $name, ?string $company, string $email): array
    {
        return ['first_name' => Str::before(trim((string) $name), ' '), 'name' => $name, 'company' => $company, 'email' => $email, 'our_name' => self::ourName()];
    }

    /* ── Counted links: signed, so the address cannot be used to send people elsewhere ── */

    private static function sign(string $token, string $url): string
    {
        return substr(hash_hmac('sha256', $token.'|'.$url, (string) config('app.key')), 0, 24);
    }

    public static function clickUrl(string $token, string $url): string
    {
        return route('email.click', $token).'?'.http_build_query(['u' => $url, 's' => self::sign($token, $url)]);
    }

    public static function clickValid(string $token, string $url, string $sign): bool
    {
        return hash_equals(self::sign($token, $url), $sign);
    }

    /* ── Test emails ── */

    /** Sent at once and written to the log. Returns the finished message. */
    public static function test(EmailAccount $account, string $to, string $title, string $html, ?string $fromName = null): EmailMessage
    {
        $m = self::queue(['kind' => 'test', 'account_id' => $account->id, 'to_email' => $to, 'title' => Str::limit('[Test] '.$title, 240), 'html' => $html, 'status' => 'sending', 'claimed_at' => now()]);
        try {
            $mail = self::build($m, $account);
            $fromName && $mail->from(new Address($account->email, $fromName));
            $server = self::connect($account);
            self::deliver($m, $mail, $server, $account) && $server->stop();
        } catch (\Throwable $e) {
            $e instanceof \DomainException || self::trouble($account, $e->getMessage(), 0);
            $m->update(['status' => 'failed', 'error' => Str::limit(preg_replace('/\s+/', ' ', $e->getMessage()), 450)]);
        }
        $m->status === 'queued' && $m->update(['status' => 'failed']); // a test is not repeated later

        return $m->refresh();
    }

    /** A page may show fields without a real person behind them. */
    public static function sample(string $html, bool $campaign = true): string
    {
        return EmailDesign::fill($html, ['first_name' => 'Sara', 'name' => 'Sara Ahmed', 'company' => 'Example Company', 'email' => 'sara@example.com', 'number' => 'INV-0000', 'amount' => 'PKR 50,000.00', 'date' => now()->addWeek()->format('j M Y'), 'item' => 'Example website', 'status' => 'active',
            'our_name' => self::ourName(), 'message' => new HtmlString('<p style="margin:0">The message you write appears here.</p>'),
            'details' => new HtmlString(ClientMail::rows([['Number', 'INV-0000'], ['Due on', now()->addWeek()->format('j M Y')], ['Amount', 'PKR 50,000.00']]))] + ($campaign ? self::footer('#', '#') : self::footer(null)));
    }

    /* ── Sender records ── */

    /** @return array<string, array{0: bool|null, 1: string}> what the public records of a domain say */
    public static function records(string $domain): array
    {
        return Cache::remember('mail-dns:'.$domain, 3600, function () use ($domain) {
            $txt = function (string $host): array {
                $found = self::$dns ? (self::$dns)($host) : @dns_get_record($host, DNS_TXT);

                return is_array($found) ? array_map(fn ($r) => is_array($r) ? ($r['txt'] ?? '') : $r, $found) : [];
            };
            $spf = collect($txt($domain))->first(fn ($t) => str_starts_with(strtolower($t), 'v=spf1'));
            $dmarc = collect($txt('_dmarc.'.$domain))->first(fn ($t) => str_starts_with(strtoupper($t), 'V=DMARC1'));
            $dkim = collect(config('email.dkim_selectors'))->first(fn ($s) => collect($txt("$s._domainkey.$domain"))->contains(fn ($t) => preg_match('/p=\S{20,}/', $t)));

            return [
                'SPF' => [(bool) $spf, $spf ?: 'Not found. It says which servers may send for this domain.'],
                'DKIM' => [$dkim ? true : null, $dkim ? 'Found ('.$dkim.')' : 'Not found under the usual names. Your email provider shows whether it is switched on.'],
                'DMARC' => [(bool) $dmarc, $dmarc ? $dmarc.(preg_match('/p=none/i', $dmarc) ? '. It only watches. "p=quarantine" also protects against people who fake your address.' : '') : 'Not found. It protects against people who fake your address.'],
            ];
        });
    }
}
