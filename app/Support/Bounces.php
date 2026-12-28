<?php

namespace App\Support;

use App\Models\EmailAccount;
use App\Models\EmailBlock;
use App\Models\EmailMessage;
use Illuminate\Support\Str;

/** Reads failure notices from the mailbox. It looks only at notices from mail servers and changes nothing there. */
class Bounces
{
    /** Tests put their own mailbox here. */
    public static ?\Closure $mailbox = null;

    public static function read(EmailAccount $account): int
    {
        $found = 0;
        try {
            $box = self::$mailbox ? (self::$mailbox)($account) : new Mailbox($account);
            [$validity, $next] = $box->open();
            // The first visit, or a rebuilt mailbox: start with what arrives from now on
            if ((int) $account->bounce_validity !== $validity || $account->bounce_uid === null) {
                EmailAccount::whereKey($account->id)->toBase()->update(['bounce_validity' => $validity, 'bounce_uid' => $next - 1, 'bounces_at' => now(), 'bounce_error' => null]);

                return 0;
            }
            $last = (int) $account->bounce_uid;
            foreach (array_slice($box->notices($last), 0, 200) as $uid) {
                $found += self::note($box->message($uid)) ? 1 : 0;
                $last = max($last, $uid);
            }
            EmailAccount::whereKey($account->id)->toBase()->update(['bounce_uid' => $last, 'bounces_at' => now(), 'bounce_error' => null]);
        } catch (\Throwable $e) {
            EmailAccount::whereKey($account->id)->toBase()->update(['bounce_error' => Str::limit($e->getMessage(), 450), 'bounces_at' => now()]);
        } finally {
            isset($box) && $box->close();
        }

        return $found;
    }

    /** One notice. Only a real failure of an email that we sent counts; its secret number has to be in the notice. */
    public static function note(string $raw): bool
    {
        if (! preg_match('/sk\.([a-z0-9]{40})@/', $raw, $t) || ! preg_match('/^Action:\s*failed/mi', $raw)) {
            return false;
        }
        $m = EmailMessage::where('token', $t[1])->whereIn('status', ['sent', 'failed'])->first();
        if (! $m) {
            return false;
        }
        $status = preg_match('/^Status:\s*(\d\.\d{1,3}\.\d{1,3})/mi', $raw, $s) ? $s[1] : '';
        $said = preg_match('/^Diagnostic-Code:\s*(.+(?:\r?\n[ \t].+)*)/mi', $raw, $d) ? preg_replace('/\s+/', ' ', $d[1]) : '';
        $m->update(['status' => 'bounced', 'bounced_at' => now(), 'error' => Str::limit(trim($status.' '.$said) ?: 'Returned by the mail server.', 450)]);
        // A full mailbox or a spam filter can change; an address that does not exist will not
        if (preg_match('/^5\.1\.|^5\.2\.1$/', $status)) {
            EmailBlock::put($m->to_email, 'bounced', $m->error);
        }

        return true;
    }
}
