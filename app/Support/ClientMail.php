<?php

namespace App\Support;

use App\Models\Client;
use App\Models\ContractPeriod;
use App\Models\Document;
use App\Models\EmailMessage;
use App\Models\EmailTemplate;
use App\Models\EmailWorkflow;
use App\Models\Payment;
use App\Models\Project;
use App\Models\Renewal;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** Emails about a client's own business. They are not marketing, so they need no subscription, and nothing in them is counted. */
class ClientMail
{
    /** Minutes before an automatic email leaves, so a slip of the hand can still be corrected. */
    public const PAUSE = 10;

    public static function workflow(string $key): ?EmailWorkflow
    {
        $w = EmailWorkflow::where('key', $key)->first();

        return $w && $w->mode !== 'off' ? $w : null;
    }

    /* ── What happened ── */

    public static function listen(): void
    {
        // An email must never stop a client, invoice or payment from being saved
        $safe = fn (callable $do) => function ($model) use ($do): void {
            rescue(fn () => DB::transaction(fn () => $do($model)));
        };
        Client::created($safe(fn (Client $c) => self::happened('onboarding', $c, 'client:'.$c->id, $c)));
        Document::saved($safe(function (Document $d) {
            if ($d->type === 'invoice' && $d->status !== 'draft' && $d->status !== 'paid' && ($d->wasRecentlyCreated || $d->wasChanged('status')) && ($d->getPrevious()['status'] ?? 'draft') === 'draft' && $d->issue_date?->gte(today()->subDays(7))) {
                self::happened('invoice', $d, 'invoice:'.$d->id, $d->client);
            }
        }));
        Payment::created($safe(function (Payment $p) {
            if ($p->kind === 'receipt' && $p->client_id && $p->date->gte(today()->subDays(7))) {
                self::happened('receipt', $p, 'receipt:'.$p->id, $p->client);
            }
        }));
        Project::updated($safe(function (Project $p) {
            if ($p->wasChanged('status') && $p->client_id && in_array($p->status, ['active', 'on_hold', 'completed'])) {
                self::happened('project', $p, 'project:'.$p->id.':'.$p->status.':'.today()->toDateString(), $p->client, ['status' => $p->status]);
            }
        }));
    }

    private static function happened(string $key, Model $subject, string $event, ?Client $client, array $data = []): ?EmailMessage
    {
        $w = self::workflow($key);
        $to = $client?->email ?: ($subject instanceof Document ? $subject->data['client_email'] ?? null : null);
        if (! $w || ! $w->template_id || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $m = Mailroom::queue([
            'kind' => 'client', 'workflow' => $key, 'event_key' => $event, 'client_id' => $client?->id, 'account_id' => $w->account_id, 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(),
            'money' => config("email.workflows.$key.money"), 'to_email' => $to, 'to_name' => $client?->name ?? $subject->client_name ?? null, 'data' => $data ?: null,
            'status' => $w->mode === 'auto' ? 'queued' : 'review', 'next_at' => now()->addMinutes(self::PAUSE),
        ]);
        // The subject as it looks now, for the list; it is written again when the email leaves
        $m && rescue(fn () => $m->update(['title' => Str::limit(self::build($m)[0], 240)]), null, false);

        return $m;
    }

    /** Reminders before a date. Each date and step gives one email; a new date starts again and the old ones stop. */
    public static function reminders(): int
    {
        if (now()->hour < 9 || now()->hour >= 19) {
            return 0;
        }
        $made = 0;
        $step = fn (array $days, $date) => ($left = (int) today()->diffInDays($date, false)) < 0 ? null : (($hit = array_filter($days, fn ($d) => $d >= $left)) ? min($hit) : null);
        if (($w = self::workflow('maintenance')) && $days = $w->days) {
            $due = ContractPeriod::with(['contract.client', 'document'])->whereNull('skipped')->whereHas('contract', fn ($q) => $q->where('status', 'active'))
                ->whereHas('document', fn ($q) => $q->whereIn('status', Document::OPEN)->whereBetween('due_date', [today()->toDateString(), today()->addDays(max($days))->endOfDay()]))->get();
            foreach ($due as $p) {
                $d = $step($days, $p->document->due_date);
                $made += $d !== null && self::happened('maintenance', $p, "maintenance:$p->id:".$p->document->due_date->toDateString().":$d", $p->contract->client, ['date' => $p->document->due_date->toDateString()]) ? 1 : 0;
            }
        }
        if (($w = self::workflow('renewal')) && $days = $w->days) {
            foreach (Renewal::with('client')->where('status', 'active')->whereNotNull('client_id')->whereBetween('expires_on', [today()->toDateString(), today()->addDays(max($days))->endOfDay()])->get() as $r) {
                $d = $step($days, $r->expires_on);
                $made += $d !== null && self::happened('renewal', $r, "renewal:$r->id:".$r->expires_on->toDateString().":$d", $r->client, ['date' => $r->expires_on->toDateString()]) ? 1 : 0;
            }
        }

        return $made;
    }

    /** A website form was sent: tells the office. */
    public static function enquiry(Model $from, string $what, array $rows): void
    {
        rescue(function () use ($from, $what, $rows) {
            $w = self::workflow('enquiry');
            $to = Setting::get('site_email');
            if (! $w || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
                return;
            }
            $design = EmailDesign::starter(['head' => $what, 'blocks' => ['details']]);
            Mailroom::queue([
                'kind' => 'inside', 'workflow' => 'enquiry', 'event_key' => 'enquiry:'.$from->getTable().':'.$from->getKey(), 'account_id' => $w->account_id, 'to_email' => $to, 'to_name' => Mailroom::ourName(),
                'title' => Str::limit($what.' from '.$from->name, 200), 'html' => EmailDesign::fill(EmailDesign::html($design), ['our_name' => Mailroom::ourName(), 'details' => new HtmlString(self::rows($rows)), 'unsubscribe' => new HtmlString('')]),
                'data' => filter_var($from->email, FILTER_VALIDATE_EMAIL) ? ['reply_to' => $from->email] : null,
            ]);
            Mailroom::soon();
        });
    }

    /* ── Writing ── */

    /** Subject and HTML of an automatic email, from today's records. Throws the reason when it is no longer right. */
    public static function build(EmailMessage $m): array
    {
        $template = $m->workflow ? EmailWorkflow::with('template')->where('key', $m->workflow)->first()?->template : null;
        $template ?? throw new \DomainException('Not sent: its template no longer exists.');
        if ($m->client_id && $m->client) {
            filter_var($m->client->email, FILTER_VALIDATE_EMAIL) || throw new \DomainException('Not sent: the client has no email address.');
            $m->fill(['to_email' => mb_strtolower($m->client->email), 'to_name' => $m->client->name])->save();
        }
        $vars = self::context($m) + Mailroom::names($m->to_name, $m->client?->company, $m->to_email) + ['message' => '', 'details' => ''] + Mailroom::footer(null);

        return [EmailDesign::fill((string) $template->subject, $vars, false), EmailDesign::fill($template->render(), $vars)];
    }

    private static function context(EmailMessage $m): array
    {
        $s = $m->subject ?? throw new \DomainException('Not sent: the record no longer exists.');
        $date = fn ($d) => $d?->format('j M Y');

        return match ($m->workflow) {
            'onboarding' => [],
            'invoice' => match ($s->status) {
                'draft' => throw new \DomainException('Not sent: the invoice went back to draft.'),
                'paid' => throw new \DomainException('Not sent: the invoice is already paid.'),
                default => self::invoice($s),
            },
            'receipt' => $s->voided_at ? throw new \DomainException('Not sent: the payment was cancelled.') : self::receipt($s),
            'project' => $s->status !== ($m->data['status'] ?? null) ? throw new \DomainException('Not sent: the project status changed again.') : ['item' => $s->name, 'status' => strtolower(Project::STATUSES[$s->status])],
            'maintenance' => ! $s->document || ! in_array($s->document->status, Document::OPEN) ? throw new \DomainException('Not sent: the invoice is no longer open.')
                : ($s->document->due_date?->toDateString() !== ($m->data['date'] ?? null) ? throw new \DomainException('Not sent: the due date changed.') : ['item' => $s->contract->title] + self::invoice($s->document)),
            'renewal' => $s->status !== 'active' || $s->expires_on->toDateString() !== ($m->data['date'] ?? null) ? throw new \DomainException('Not sent: it was renewed or cancelled.')
                : ['item' => $s->name, 'date' => $date($s->expires_on)],
            default => throw new \DomainException('Not sent: this kind of email no longer exists.'),
        };
    }

    /** @return array<string, string|HtmlString|null> */
    public static function invoice(Document $d): array
    {
        $data = $d->data ?? [];
        $t = Document::totals($data);
        $show = fn ($v) => Finance::show($d->currency, $v);
        $rows = [['Invoice', $d->number], ['Date', $d->issue_date?->format('j M Y')], ['Due on', $d->due_date?->format('j M Y')]];
        foreach ($data['items'] ?? [] as $i) {
            if (trim((string) ($i['name'] ?? '')) !== '' || (float) ($i['price'] ?? 0)) {
                $qty = (float) ($i['qty'] ?? 1);
                $rows[] = [($i['name'] ?? '' ?: 'Item').($qty != 1 ? ' ('.rtrim(rtrim(number_format($qty, 2), '0'), '.').' x '.number_format((float) ($i['price'] ?? 0), 2).')' : ''), $show($qty * (float) ($i['price'] ?? 0))];
            }
        }
        $rows[] = $t['discount'] ? ['Discount', '- '.$show($t['discount'])] : null;
        $rows[] = $t['tax'] ? ['Tax', $show($t['tax'])] : null;
        $rows[] = ['Total', $show($d->total), true];
        if ((float) $d->received || (float) $d->adjusted) {
            $rows[] = ['Already settled', $show($d->total - $d->balance)];
            $rows[] = ['Still to pay', $show($d->balance), true];
        }
        $pay = trim((string) ($data['payment'] ?? ''));

        return ['number' => $d->number, 'amount' => $show($d->balance), 'date' => $d->due_date?->format('j M Y'), 'item' => $d->title ?: $d->number,
            'details' => new HtmlString(self::rows($rows).($pay !== '' ? '<p style="margin:18px 0 4px"><b>Payment details</b></p><p style="margin:0">'.nl2br(e($pay)).'</p>' : ''))];
    }

    private static function receipt(Payment $p): array
    {
        $for = $p->allocations()->whereNull('removed_at')->with('document:id,number')->get()->pluck('document.number')->filter()->unique()->implode(', ');
        $amount = Finance::show($p->currency, $p->amount);

        return ['number' => $p->number, 'amount' => $amount, 'date' => $p->date->format('j M Y'), 'item' => $for ?: $p->number,
            'details' => new HtmlString(self::rows([['Receipt', $p->number], ['Received on', $p->date->format('j M Y')], $for ? ['For', $for] : null, ['Amount', $amount, true]]))];
    }

    /** Two columns with a line below each row. @param array<int, array{0: string, 1: ?string, 2?: bool}|null> $rows */
    public static function rows(array $rows): string
    {
        $out = '';
        foreach (array_filter($rows, fn ($r) => $r && (string) $r[1] !== '') as $r) {
            $b = ! empty($r[2]) ? 'font-weight:bold;' : '';
            $out .= '<tr><td valign="top" style="padding:10px 12px 10px 0;border-bottom:1px solid #e4e1f3;'.$b.'">'.e($r[0]).'</td><td align="right" valign="top" style="padding:10px 0;border-bottom:1px solid #e4e1f3;text-align:right;'.$b.'">'.nl2br(e($r[1])).'</td></tr>';
        }

        return $out ? '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="font-size:15px;line-height:1.5">'.$out.'</table>' : '';
    }

    /** A personal message in the company design. @return array{0: string, 1: string} */
    public static function letter(string $subject, string $message, ?Client $client, string $to, ?Document $doc): array
    {
        $vars = ($doc?->type === 'invoice' ? self::invoice($doc) : ($doc ? ['number' => $doc->number, 'item' => $doc->title ?: $doc->number] : [])) + Mailroom::names($client?->name ?? $doc?->client_name, $client?->company, $to);
        $design = EmailTemplate::where('name', 'Personal message')->orderBy('id')->first();
        $html = $design?->render() ?? '';
        if (! preg_match('/\{\{\s*message\s*\}\}/', $html)) {
            $html = EmailDesign::html(EmailDesign::starter(['blocks' => ['message', 'details']]));
        }
        // Fields inside the message are filled first; the finished text is not searched again
        $text = EmailDesign::fill(EmailDesign::markdown($message), array_diff_key($vars, ['details' => 1]));

        return [EmailDesign::fill($subject, $vars, false), EmailDesign::fill($html, $vars + ['message' => new HtmlString($text), 'details' => ''] + Mailroom::footer(null))];
    }
}
