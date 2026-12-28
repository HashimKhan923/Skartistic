<?php

namespace App\Http\Controllers;

use App\Models\EmailBlock;
use App\Models\EmailClick;
use App\Models\EmailMessage;
use App\Support\Mailroom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The addresses inside campaign emails. Each one works only with the secret number of that email. */
class EmailLinkController extends Controller
{
    private function find(string $token): ?EmailMessage
    {
        return EmailMessage::where('token', $token)->where('kind', 'campaign')->first();
    }

    public function open(string $token)
    {
        EmailMessage::where('token', $token)->where('kind', 'campaign')->toBase()->update(['opens' => DB::raw('opens + 1'), 'opened_at' => DB::raw("coalesce(opened_at, '".now()->format('Y-m-d H:i:s')."')")]);

        return response(base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'))->header('Content-Type', 'image/gif')->header('Cache-Control', 'no-store, private')->header('X-Robots-Tag', 'noindex');
    }

    public function click(Request $request, string $token)
    {
        $url = $request->query('u');
        $sign = $request->query('s');
        abort_unless(is_string($url) && is_string($sign) && preg_match('~^https?://~i', $url) && Mailroom::clickValid($token, $url, $sign), 404);
        if ($m = $this->find($token)) {
            EmailClick::create(['message_id' => $m->id, 'url' => mb_substr($url, 0, 700)]);
            // Someone who clicks has seen the email, even when pictures were blocked
            $m->forceFill(['clicked_at' => $m->clicked_at ?? now(), 'opened_at' => $m->opened_at ?? now()])->save();
        }

        return redirect()->away($url)->header('X-Robots-Tag', 'noindex')->header('Referrer-Policy', 'no-referrer');
    }

    public function view(string $token)
    {
        $m = $this->find($token);
        abort_unless($m && $m->campaign?->html, 404);

        return response(Mailroom::campaignHtml($m, false))->withHeaders(self::SAFE + ['X-Robots-Tag' => 'noindex', 'Cache-Control' => 'no-store, private']);
    }

    /** Nothing in a shown email may run or send a form. */
    public const SAFE = ['Content-Type' => 'text/html; charset=UTF-8', 'Content-Security-Policy' => "default-src 'none'; img-src http: https: data:; style-src 'unsafe-inline'; sandbox allow-popups allow-popups-to-escape-sandbox", 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer'];

    /** Only shows a button: mail filters open every link, and that must not unsubscribe anyone. */
    public function ask(string $token)
    {
        $m = $this->find($token);

        return response()->view('emailing.unsubscribe', ['m' => $m, 'done' => (bool) $m?->unsubscribed_at, 'name' => Mailroom::ourName()], $m ? 200 : 404)->header('X-Robots-Tag', 'noindex')->header('Cache-Control', 'no-store, private');
    }

    /** The button, and the "Unsubscribe" that Gmail and others show themselves. */
    public function leave(string $token)
    {
        $m = $this->find($token);
        abort_unless($m, 404);
        DB::transaction(function () use ($m) {
            $m->forceFill(['unsubscribed_at' => $m->unsubscribed_at ?? now()])->save();
            $m->contact?->forceFill(['status' => 'unsubscribed'])->save();
            // Kept by address too, so it still counts when the contact was deleted
            EmailBlock::put($m->contact?->email ?? $m->to_email, 'unsubscribed', 'From the campaign '.$m->campaign->name);
        });

        return redirect()->route('email.unsubscribe', $token);
    }
}
