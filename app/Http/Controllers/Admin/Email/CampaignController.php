<?php

namespace App\Http\Controllers\Admin\Email;

use App\Http\Controllers\Controller;
use App\Http\Controllers\EmailLinkController;
use App\Models\Approval;
use App\Models\EmailAccount;
use App\Models\EmailCampaign;
use App\Models\EmailClick;
use App\Models\EmailGroup;
use App\Models\EmailMessage;
use App\Models\EmailTemplate;
use App\Support\Approvals;
use App\Support\Audit;
use App\Support\Campaigns;
use App\Support\Mailroom;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class CampaignController extends Controller
{
    public static function cron(): bool
    {
        return ($seen = Cache::get('scheduler-seen')) && $seen > now()->subHour()->timestamp;
    }

    public function index(Request $request)
    {
        $f = $request->validate(['q' => 'nullable|string|max:100', 'status' => ['nullable', Rule::in(array_keys(config('email.campaign_statuses')))]]);
        // Without a scheduled job, opening this page moves the waiting emails on
        self::cron() || Mailroom::soon();
        $month = EmailMessage::where('kind', 'campaign')->where('created_at', '>=', now()->subDays(30))->toBase()->selectRaw("count(sent_at) as sent, count(opened_at) as opened, count(clicked_at) as clicked, count(bounced_at) as bounced, count(unsubscribed_at) as gone")->first();

        return view('admin.email.campaigns', [
            'filters' => $f, 'month' => $month, 'account' => EmailAccount::main(), 'cron' => self::cron(),
            'campaigns' => EmailCampaign::with('creator:id,name')->withCount(['messages', 'messages as sent_n' => fn ($q) => $q->whereNotNull('sent_at'), 'messages as open_n' => fn ($q) => $q->whereNotNull('opened_at'), 'messages as click_n' => fn ($q) => $q->whereNotNull('clicked_at')])
                ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('name', 'like', $l = '%'.addcslashes(trim($v), '%_\\').'%')->orWhere('subject', 'like', $l)))->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function create(Request $request)
    {
        $t = EmailTemplate::find($request->integer('template'));

        return $this->form(new EmailCampaign(['template_id' => $t?->id, 'subject' => $t?->subject, 'preheader' => $t?->preheader, 'account_id' => EmailAccount::main()?->id, 'audience' => ['who' => 'pick']]));
    }

    public function edit(int $campaign)
    {
        $c = $this->draft($campaign);

        return $this->form($c);
    }

    private function draft(int $id): EmailCampaign
    {
        $c = EmailCampaign::findOrFail($id);
        if ($c->status !== 'draft') {
            throw new \DomainException('Only a draft can be changed.');
        }

        return $c;
    }

    private function form(EmailCampaign $c)
    {
        return view('admin.email.campaign-form', [
            'c' => $c, 'templates' => EmailTemplate::orderBy('name')->get(['id', 'name', 'subject', 'preheader', 'category']), 'accounts' => EmailAccount::where('active', true)->orWhere('id', $c->account_id)->orderByDesc('is_default')->get(), 'groups' => EmailGroup::withCount('contacts')->orderBy('name')->get(), 'tags' => ContactController::tags(),
            'count' => Campaigns::count($c->audience ?? []),
        ]);
    }

    private function audience(Request $request): array
    {
        $a = $request->validate([
            'who' => 'required|in:all,pick', 'categories' => 'nullable|array', 'not_categories' => 'nullable|array', 'categories.*' => Rule::in($k = array_keys(config('email.categories'))), 'not_categories.*' => Rule::in($k),
            'groups' => 'nullable|array', 'not_groups' => 'nullable|array', 'groups.*' => 'integer', 'not_groups.*' => 'integer', 'tags' => 'nullable|array|max:60', 'tags.*' => 'string|max:30', 'emails' => 'nullable|string|max:60000', 'not_emails' => 'nullable|string|max:60000',
        ]);
        $list = fn (?string $v) => array_values(array_unique(array_filter(preg_split('/[\s,;]+/', mb_strtolower((string) $v)), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
        $a['emails'] = $list($a['emails'] ?? null);
        $a['not_emails'] = $list($a['not_emails'] ?? null);
        foreach (['groups', 'not_groups'] as $key) {
            $a[$key] = array_map('intval', $a[$key] ?? []);
        }
        if ($a['who'] === 'all') {
            $a = array_diff_key($a, ['categories' => 1, 'groups' => 1, 'tags' => 1, 'emails' => 1]);
        }

        return array_filter($a);
    }

    public function store(Request $request)
    {
        return $this->save($request, new EmailCampaign(['created_by' => $request->user()->id]));
    }

    public function update(Request $request, int $campaign)
    {
        return $this->save($request, $this->draft($campaign));
    }

    private function save(Request $request, EmailCampaign $c)
    {
        $data = $request->validate(['name' => 'required|string|max:150', 'template_id' => ['nullable', Rule::exists('email_templates', 'id')], 'account_id' => ['nullable', Rule::exists('email_accounts', 'id')], 'subject' => 'nullable|string|max:200', 'preheader' => 'nullable|string|max:200', 'from_name' => 'nullable|string|max:100'], ['name.required' => 'Give the campaign a name. Only your team sees it.']);
        $c->fill($data + ['audience' => $this->audience($request)])->save();

        return redirect()->route('admin.email.campaigns.show', $c)->with('success', 'Draft saved. Nothing was sent yet.');
    }

    public function audienceCount(Request $request)
    {
        return response()->json(Campaigns::count($this->audience($request)));
    }

    public function show(Request $request, int $campaign)
    {
        $c = EmailCampaign::with(['template', 'account', 'creator:id,name'])->findOrFail($campaign);
        $f = $request->validate(['q' => 'nullable|string|max:100', 'who' => 'nullable|in:waiting,sent,opened,clicked,bounced,failed,skipped,unsubscribed']);
        $people = $c->messages()->with('contact:id,name')->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('to_email', 'like', $l = '%'.addcslashes(trim($v), '%_\\').'%')->orWhere('to_name', 'like', $l)))
            ->when($f['who'] ?? null, fn ($q, $v) => match ($v) {
                'waiting' => $q->whereIn('status', ['queued', 'sending']), 'skipped' => $q->whereIn('status', ['skipped', 'cancelled']),
                'sent' => $q->whereNotNull('sent_at'), 'opened', 'clicked', 'unsubscribed' => $q->whereNotNull($v.'_at'), default => $q->where('status', $v),
            })->latest('sent_at')->latest('id')->paginate(30)->withQueryString();

        return view('admin.email.campaign', [
            'c' => $c, 'r' => Campaigns::results($c), 'people' => $people, 'filters' => $f, 'missing' => $c->status === 'draft' ? Campaigns::missing($c) : [], 'count' => $c->status === 'draft' || $c->status === 'scheduled' ? Campaigns::count($c->audience ?? []) : null,
            'links' => EmailClick::whereIn('message_id', $c->messages()->select('id'))->selectRaw('url, count(*) as n, count(distinct message_id) as people')->groupBy('url')->orderByDesc('people')->limit(10)->get(),
            'waiting' => Approval::with('requester:id,name')->where('action', 'campaign')->where('subject_id', $c->id)->where('status', 'pending')->first(), 'cron' => self::cron(),
        ]);
    }

    /** Asked for by the open page while a campaign runs. It also works through the queue, for a server without a scheduled job. */
    public function progress(int $campaign)
    {
        $c = EmailCampaign::findOrFail($campaign);
        Mailroom::tick(6);
        $c->refresh();

        return response()->json(['status' => $c->status, 'label' => $c->badge[0], 'numbers' => Campaigns::results($c), 'trouble' => $c->account?->refresh()->wait_until?->isFuture() ? $c->account->last_error : null]);
    }

    public function look(int $campaign)
    {
        $c = EmailCampaign::with('template')->findOrFail($campaign);

        return response(Mailroom::sample($c->html ?? $c->template?->render($c->preheader) ?? '<p>Choose a template first.</p>'))->withHeaders(EmailLinkController::SAFE);
    }

    public function test(Request $request, int $campaign)
    {
        $to = $request->validate(['to' => 'required|email|max:190'])['to'];
        $c = EmailCampaign::with(['template', 'account'])->findOrFail($campaign);
        if (! $c->template || ! $c->account) {
            throw new \DomainException('Choose a template and a sender first.');
        }
        $m = Mailroom::test($c->account, $to, Mailroom::sample((string) $c->subject), Mailroom::sample($c->html ?? $c->template->render($c->preheader)), $c->from_name);

        return back()->with($m->status === 'sent' ? 'success' : 'error', $m->status === 'sent' ? 'The mail server accepted the test for '.$to.'. Look in the spam folder too.' : 'Not sent. '.$m->error);
    }

    public function launch(Request $request, int $campaign)
    {
        $data = $request->validate(['when' => 'required|in:now,later', 'at' => 'nullable|required_if:when,later|date|after:now', 'sure' => 'accepted'], ['at.required_if' => 'Choose a date and time.', 'at.after' => 'Choose a time that is still to come.', 'sure.accepted' => 'Tick the box to confirm.']);
        $c = $this->draft($campaign);
        if ($missing = Campaigns::missing($c)) {
            throw new \DomainException(implode(' ', $missing));
        }
        $at = $data['when'] === 'later' ? Carbon::parse($data['at'])->format('Y-m-d H:i:s') : null;
        $said = Approvals::run('campaign', $c, 'Send campaign '.$c->name, ['fingerprint' => $c->fingerprint, 'at' => $at], null, ! $request->user()->allowed('email.approve'));
        $c->refresh();

        return back()->with('success', match ($c->status) {
            'draft' => $said, 'scheduled' => 'Scheduled for '.$c->scheduled_at->format('j M Y, H:i').'.', default => 'Sending has started.',
        });
    }

    public function change(Request $request, int $campaign)
    {
        $to = $request->validate(['to' => 'required|in:pause,resume,cancel,draft'])['to'];
        $c = EmailCampaign::findOrFail($campaign);
        // Going on with a stopped campaign sends emails, so it needs the same right as starting it
        abort_if($to === 'resume' && ! $request->user()->allowed('email.approve'), 403);
        Campaigns::change($c, $to);
        $to === 'resume' && Mailroom::soon();
        Audit::record('campaign_'.$to, $c);

        return back()->with('success', ['pause' => 'Paused. Emails that already left cannot be called back.', 'resume' => 'Sending goes on.', 'cancel' => 'Cancelled. Nobody else will get it.', 'draft' => 'It is a draft again and will not be sent.'][$to]);
    }

    /** Tries failed emails again. Bounced ones stay, because the address does not work. */
    public function retry(int $campaign)
    {
        $c = EmailCampaign::findOrFail($campaign);
        abort_unless(request()->user()->allowed('email.approve'), 403);
        if (! in_array($c->status, ['sending', 'paused', 'sent'])) {
            throw new \DomainException('This campaign cannot send any more.');
        }
        $n = $c->messages()->where('status', 'failed')->update(['status' => 'queued', 'attempts' => 0, 'next_at' => null, 'error' => null]);
        if ($n && $c->status === 'sent') {
            $c->forceFill(['status' => 'sending', 'finished_at' => null])->save();
        }
        Audit::record('campaign_retry', $c, null, [], ['emails' => $n]);
        Mailroom::soon();

        return back()->with('success', $n.' emails are in the queue again.');
    }

    public function duplicate(int $campaign)
    {
        $c = EmailCampaign::findOrFail($campaign);
        $copy = new EmailCampaign($c->only(['template_id', 'account_id', 'subject', 'preheader', 'from_name', 'audience']) + ['name' => mb_substr($c->name, 0, 140).' (copy)', 'created_by' => auth()->id()]);
        $copy->save();

        return redirect()->route('admin.email.campaigns.edit', $copy)->with('success', 'This is a new draft with the same settings.');
    }

    public function destroy(int $campaign)
    {
        EmailCampaign::findOrFail($campaign)->delete();

        return redirect()->route('admin.email.campaigns.index')->with('success', 'Draft deleted.');
    }
}
