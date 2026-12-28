<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Contact;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/** Tells advertising and robots from customers. It only sorts: every message is kept, and a person can always decide otherwise. */
class Spam
{
    /** Sorts a new or old message. $form is the website form it came with, null when there is none to look at. */
    public static function sort(Model $m, ?Request $form = null): bool
    {
        [$points, $why] = self::weigh($m, $form);
        $m->forceFill(['is_spam' => $spam = $points >= config('spam.limit'), 'spam_why' => $spam ? Str::limit(implode('. ', $why), 240) : null]);

        return $spam;
    }

    /** @return array{0: int, 1: array<int, string>} */
    public static function weigh(Model $m, ?Request $form = null): array
    {
        $points = 0;
        $why = [];
        $add = function (int $n, string $reason) use (&$points, &$why) {
            $points += $n;
            $why[] = $reason;
        };
        $text = trim((string) ($m->message ?? $m->goals));
        $all = Str::lower(str_replace('’', "'", $text.' '.$m->subject.' '.$m->business_type));
        $email = Str::lower((string) $m->email);

        // People who are known already
        if ($email !== '' && (Client::where('email', $email)->exists() || $m::where('email', $email)->whereKeyNot($m->getKey())->where('is_spam', false)->whereNotNull('spam_checked_at')->exists())) {
            return [0, []];
        }
        if ($email !== '' && $m::where('email', $email)->whereKeyNot($m->getKey())->where('is_spam', true)->whereNotNull('spam_checked_at')->exists()) {
            $add(5, 'You marked this sender as spam before');
        }
        $form && self::form($form, $add);

        self::random($text) && $add(5, 'Random letters instead of a message');
        if ($text === '' && self::random((string) $m->name)) {
            $add(5, 'Random letters instead of a name');
        }
        if (preg_match('~<a\s|\[url|\[link|</a>~i', $text)) {
            $add(5, 'Hidden links in the text');
        }
        preg_match_all('~(?:https?://|www\.)([^\s/"\'<>)]+)|\b([a-z0-9-]+(?:\.[a-z0-9-]+)*\.(?:'.implode('|', config('spam.link_ends')).'))\b~iu', $text, $links);
        $own = preg_replace('/^www\./', '', (string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $hosts = collect($links[1])->concat($links[2])->filter()->map(fn ($h) => Str::lower(rtrim($h, '.,:;')))->unique();
        if ($own && preg_match('~(hi|hello|hey|dear)\b[^.\n]{0,12}https?://(www\.)?'.preg_quote($own, '~').'~i', $text)) {
            $add(5, 'Greets a web address instead of a person');
        }
        $hosts = $hosts->reject(fn ($h) => $own && Str::endsWith($h, $own));
        if ($hosts->contains(fn ($h) => in_array(Str::afterLast($h, '.'), config('spam.link_ends')))) {
            $add(4, 'Link to a kind of address that spam often uses');
        }
        if ($hosts->intersect(config('spam.short_links'))->isNotEmpty()) {
            $add(2, 'Short link that hides where it leads');
        }
        $hosts->count() >= 3 && $add(2, 'Many links');
        $letters = preg_match_all('/\p{L}/u', $text);
        if ($letters > 10 && preg_match_all('/[\p{Cyrillic}\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $text) > $letters * 0.4) {
            $add(5, 'Written in a language your customers do not use');
        }
        if ($found = array_values(array_filter(config('spam.strong'), fn ($w) => str_contains($all, $w)))) {
            $add(min(8, 4 * count($found)), 'Typical advertising: '.implode(', ', array_map(fn ($w) => '"'.$w.'"', array_slice($found, 0, 2))));
        }
        if ($found = array_values(array_filter(config('spam.weak'), fn ($w) => str_contains($all, $w)))) {
            $add(min(4, 2 * count($found)), 'Sounds like advertising: '.implode(', ', array_map(fn ($w) => '"'.$w.'"', array_slice($found, 0, 2))));
        }
        // A customer may press the button twice; the same text from different people is a mailing
        if (mb_strlen($text) >= 40 && isset($m->message)) {
            $same = $m::where('message', $m->message)->whereKeyNot($m->getKey());
            if ((clone $same)->where('email', '!=', $email)->exists() || $same->count() >= 3) {
                $add(4, 'The same text arrived before');
            }
        }

        return [$points, $why];
    }

    private static function form(Request $r, callable $add): void
    {
        $r->filled('company_site') && $add(5, 'Filled in a field that people cannot see');
        try {
            $took = now()->timestamp - (int) Crypt::decryptString((string) $r->input('form_time'));
            $took < config('spam.fastest') && $add(4, "Sent after $took seconds");
        } catch (\Throwable) {
            $add(3, 'Not sent through the form on the page');
        }
        $r->input('form_hand') === '1' || $add(2, 'No typing, touch or mouse was noticed');
    }

    /** One long "word" without sense, such as fqddifvizziy or METRYTRE1614990MAYTRYR. */
    private static function random(string $v): bool
    {
        if (! preg_match('/^[a-z0-9]{12,}$/i', $v)) {
            return false;
        }

        return preg_match('/[bcdfghjklmnpqrstvwxyz]{5}/i', $v) || preg_match_all('/[a-z][A-Z]/', $v) >= 3 || preg_match('/[a-z]{4}\d{4,}[a-z]{4}/i', $v);
    }

    /** Robots send the same text again and again; one copy a day is enough to see it. */
    public static function known(Contact $m): bool
    {
        return $m->is_spam && Contact::where('is_spam', true)->where('message', $m->message)->where('created_at', '>', now()->subDay())->exists();
    }
}
