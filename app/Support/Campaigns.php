<?php

namespace App\Support;

use App\Models\EmailCampaign;
use App\Models\EmailContact;
use App\Models\EmailMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Who gets a campaign, and its way from draft to finished. */
class Campaigns
{
    /** Everyone the choices describe, before anyone is left out for not having agreed. */
    public static function chosen(array $a): Builder
    {
        $tagged = fn ($q, string $tag) => $q->where('tags', 'like', '%,'.addcslashes(mb_strtolower($tag), '%_\\').',%');
        $picked = array_filter([$a['categories'] ?? [], $a['groups'] ?? [], $a['tags'] ?? [], $a['emails'] ?? []]);

        return EmailContact::query()
            ->when(($a['who'] ?? 'pick') !== 'all', fn ($q) => $picked ? $q->where(fn ($w) => $w
                ->when($a['categories'] ?? [], fn ($x, $v) => $x->orWhereIn('category', $v))
                ->when($a['groups'] ?? [], fn ($x, $v) => $x->orWhereHas('groups', fn ($g) => $g->whereKey($v)))
                ->when($a['tags'] ?? [], function ($x, $v) use ($tagged) {
                    foreach ($v as $t) {
                        $x->orWhere(fn ($one) => $tagged($one, $t));
                    }
                })
                ->when($a['emails'] ?? [], fn ($x, $v) => $x->orWhereIn('email', $v))) : $q->whereRaw('1 = 0'))
            ->when($a['not_categories'] ?? [], fn ($q, $v) => $q->whereNotIn('category', $v))
            ->when($a['not_groups'] ?? [], fn ($q, $v) => $q->whereDoesntHave('groups', fn ($g) => $g->whereKey($v)))
            ->when($a['not_emails'] ?? [], fn ($q, $v) => $q->whereNotIn('email', $v));
    }

    /** @return array{go: int, chosen: int, none: int, unsubscribed: int, blocked: int, unknown: array<int, string>} */
    public static function count(array $a): array
    {
        $chosen = self::chosen($a)->count();
        $go = self::chosen($a)->reachable()->count();
        $none = self::chosen($a)->where('status', 'none')->count();
        $left = self::chosen($a)->where('status', 'unsubscribed')->count();
        $emails = $a['emails'] ?? [];

        return ['go' => $go, 'chosen' => $chosen, 'none' => $none, 'unsubscribed' => $left, 'blocked' => $chosen - $go - $none - $left,
            'unknown' => $emails ? array_values(array_diff($emails, EmailContact::whereIn('email', $emails)->pluck('email')->all())) : []];
    }

    /** What still stops this campaign. @return array<int, string> */
    public static function missing(EmailCampaign $c): array
    {
        return array_values(array_filter([
            ! $c->template ? 'Choose a template.' : null,
            ! $c->subject ? 'Write a subject.' : null,
            ($dead = $c->template?->deadButton()) !== null ? 'The button "'.$dead.'" in the template has no web address, so readers would not see it.' : null,
            ! $c->account ? 'Choose the sender.' : (! $c->account->active ? 'The sender is switched off.' : null),
            self::count($c->audience ?? [])['go'] === 0 ? 'Nobody in this selection has agreed to campaigns.' : null,
        ]));
    }

    /** Fixes the content and either starts now or waits for its time. Called by Approvals. */
    public static function launch(EmailCampaign $campaign, array $payload): void
    {
        DB::transaction(function () use ($campaign, $payload) {
            $c = EmailCampaign::with('template')->lockForUpdate()->findOrFail($campaign->id);
            if ($c->status !== 'draft') {
                throw new \DomainException('This campaign was already started.');
            }
            if (($payload['fingerprint'] ?? null) !== $c->fingerprint) {
                throw new \DomainException('The campaign or its template changed after this request. Please send it for approval again.');
            }
            if ($missing = self::missing($c)) {
                throw new \DomainException(implode(' ', $missing));
            }
            $at = ! empty($payload['at']) ? \Illuminate\Support\Carbon::parse($payload['at']) : null;
            $c->forceFill(['html' => $c->template->render($c->preheader), 'status' => 'scheduled', 'scheduled_at' => $at?->isFuture() ? $at : now()])->save();
            if ($c->scheduled_at->lte(now())) {
                self::start($c);
            }
        });
        $campaign->refresh();
        Mailroom::soon();
    }

    /** The list is made at the start, so someone who unsubscribed in the meantime is not on it. */
    private static function start(EmailCampaign $c): void
    {
        $now = now();
        self::chosen($c->audience ?? [])->reachable()->select(['id', 'name', 'email', 'client_id'])->chunkById(500, function ($people) use ($c, $now) {
            EmailMessage::query()->toBase()->insertOrIgnore($people->map(fn ($p) => ['kind' => 'campaign', 'token' => EmailMessage::token(), 'campaign_id' => $c->id, 'contact_id' => $p->id, 'client_id' => $p->client_id, 'account_id' => $c->account_id,
                'to_email' => $p->email, 'to_name' => $p->name, 'title' => $c->subject, 'status' => 'queued', 'created_by' => $c->created_by, 'created_at' => $now, 'updated_at' => $now])->all());
        });
        $c->forceFill(['status' => 'sending', 'started_at' => $now])->save();
    }

    public static function startDue(): void
    {
        foreach (EmailCampaign::where('status', 'scheduled')->where('scheduled_at', '<=', now())->pluck('id') as $id) {
            DB::transaction(function () use ($id) {
                $c = EmailCampaign::lockForUpdate()->find($id);
                $c?->status === 'scheduled' && self::start($c);
            });
        }
    }

    public static function finish(): void
    {
        EmailCampaign::where('status', 'sending')->whereDoesntHave('messages', fn ($q) => $q->whereIn('status', ['queued', 'sending']))->update(['status' => 'sent', 'finished_at' => now()]);
    }

    public static function change(EmailCampaign $campaign, string $to): void
    {
        DB::transaction(function () use ($campaign, $to) {
            $c = EmailCampaign::lockForUpdate()->findOrFail($campaign->id);
            $from = ['pause' => ['sending'], 'resume' => ['paused'], 'cancel' => ['scheduled', 'sending', 'paused'], 'draft' => ['scheduled']][$to];
            if (! in_array($c->status, $from)) {
                throw new \DomainException('This is no longer possible. The campaign is now: '.strtolower($c->badge[0]).'.');
            }
            if ($to === 'cancel') {
                $c->messages()->where('status', 'queued')->update(['status' => 'cancelled']);
            }
            $c->forceFill(match ($to) {
                'pause' => ['status' => 'paused'], 'resume' => ['status' => 'sending'],
                'cancel' => ['status' => 'cancelled', 'finished_at' => now()], 'draft' => ['status' => 'draft', 'scheduled_at' => null, 'html' => null],
            })->save();
        });
        $campaign->refresh();
    }

    /** @return array<string, int> */
    public static function results(EmailCampaign $c): array
    {
        $by = $c->messages()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $seen = $c->messages()->toBase()->selectRaw('count(opened_at) as opened, count(clicked_at) as clicked, count(unsubscribed_at) as unsubscribed, count(sent_at) as accepted')->first();

        return ['total' => (int) $by->sum(), 'waiting' => (int) ($by['queued'] ?? 0) + (int) ($by['sending'] ?? 0), 'accepted' => (int) $seen->accepted, 'failed' => (int) ($by['failed'] ?? 0), 'bounced' => (int) ($by['bounced'] ?? 0),
            'skipped' => (int) ($by['skipped'] ?? 0) + (int) ($by['cancelled'] ?? 0), 'opened' => (int) $seen->opened, 'clicked' => (int) $seen->clicked, 'unsubscribed' => (int) $seen->unsubscribed];
    }
}
