<?php

namespace App\Http\Controllers\Admin\Email;

use App\Http\Controllers\Controller;
use App\Models\EmailAccount;
use App\Models\EmailBlock;
use App\Models\EmailMessage;
use App\Models\EmailTemplate;
use App\Models\EmailWorkflow;
use App\Models\Setting;
use App\Support\Mailroom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Mailboxes that send for us, and the automatic emails. */
class MailboxController extends Controller
{
    public function index()
    {
        $accounts = EmailAccount::orderByDesc('is_default')->orderBy('id')->get();

        return view('admin.email.mailboxes', [
            'accounts' => $accounts, 'records' => $accounts->pluck('domain')->unique()->mapWithKeys(fn ($d) => [$d => Mailroom::records($d)]), 'cron' => CampaignController::cron(),
            'workflows' => EmailWorkflow::with('template')->get()->sortBy(fn ($w) => array_search($w->key, array_keys(config('email.workflows')))), 'templates' => EmailTemplate::orderBy('name')->get(['id', 'name', 'category']), 'siteEmail' => Setting::get('site_email'),
            'queue' => EmailMessage::whereIn('status', ['queued', 'sending'])->count(), 'failed' => EmailMessage::where('status', 'failed')->where('updated_at', '>', now()->subDays(7))->count(), 'blocks' => EmailBlock::selectRaw('reason, count(*) as n')->groupBy('reason')->pluck('n', 'reason'),
            'log' => EmailMessage::with(['campaign:id,name', 'account:id,email'])->latest('updated_at')->latest('id')->limit(15)->get(),
        ]);
    }

    public function create()
    {
        return view('admin.email.mailbox', ['a' => new EmailAccount(['name' => Mailroom::ourName(), 'provider' => 'hostinger', 'port' => 465, 'imap_port' => 993, 'hourly_limit' => 50, 'daily_limit' => 100, 'active' => true])]);
    }

    public function edit(int $account)
    {
        return view('admin.email.mailbox', ['a' => EmailAccount::findOrFail($account)]);
    }

    public function store(Request $request)
    {
        return $this->save($request, new EmailAccount);
    }

    public function update(Request $request, int $account)
    {
        return $this->save($request, EmailAccount::findOrFail($account));
    }

    private function save(Request $request, EmailAccount $a)
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        // On the live server only real mail servers are possible, never addresses inside the hosting network
        $host = ['string', 'max:190', app()->isProduction() ? 'regex:/^(?=.*[a-z])([a-z0-9-]+\.)+[a-z]{2,}$/i' : 'regex:/^[a-z0-9.-]+$/i'];
        $data = $request->validate([
            'name' => 'required|string|max:100', 'email' => ['required', 'email', 'max:190', Rule::unique('email_accounts')->ignore($a)], 'reply_to' => 'nullable|email|max:190', 'provider' => ['required', Rule::in(array_keys(config('email.providers')))],
            'host' => ['required', ...$host], 'port' => ['required', app()->isProduction() ? 'in:465,587,2525' : 'integer'], 'imap_host' => ['nullable', ...$host], 'imap_port' => ['nullable', app()->isProduction() ? 'in:993' : 'integer'],
            'username' => 'nullable|string|max:190', 'password' => [$a->exists ? 'nullable' : 'required', 'string', 'max:300'], 'hourly_limit' => 'required|integer|min:1|max:10000', 'daily_limit' => 'required|integer|min:1|max:100000', 'active' => 'nullable|boolean',
        ], ['host.regex' => 'Enter the name of the mail server, for example smtp.hostinger.com.', 'imap_host.regex' => 'Enter the name of the mail server, for example imap.hostinger.com.', 'port.in' => 'Use port 465 or 587.', 'imap_port.in' => 'Use port 993.', 'password.required' => 'Enter the password of the mailbox.']);
        $data['username'] = ($data['username'] ?? '') ?: $data['email'];
        $data['imap_port'] = $data['imap_port'] ?? 993;
        $data['active'] = $request->boolean('active');
        $moved = $a->exists && ($a->host !== $data['host'] || $a->username !== $data['username']);
        if (blank($data['password'] ?? null)) {
            unset($data['password']);
            // Otherwise someone could point the mailbox at their own server and collect the saved password there
            if ($moved || ($a->exists && $a->imap_host !== ($data['imap_host'] ?? null) && ! empty($data['imap_host']))) {
                return back()->withInput()->withErrors(['password' => 'Enter the password again, because the server or user name changed.']);
            }
        }
        $a->fill($data);
        $a->isDirty(['imap_host', 'username']) && $a->forceFill(['bounce_uid' => null, 'bounce_validity' => null, 'bounce_error' => null]);
        $a->is_default = $a->is_default || ! EmailAccount::where('is_default', true)->whereKeyNot($a->id ?? 0)->exists();
        $a->save();
        Cache::forget('mail-dns:'.$a->domain);
        $wrong = $a->active ? Mailroom::check($a) : null;

        return redirect()->route('admin.email.mailboxes.index')->with($wrong ? 'error' : 'success', $wrong ? 'Saved, but the sign-in did not work. The mail server said: '.$wrong : ($a->active ? 'Saved. The sign-in worked.' : 'Saved.'));
    }

    public function check(int $account)
    {
        $a = EmailAccount::findOrFail($account);
        Cache::forget('mail-dns:'.$a->domain);
        $wrong = Mailroom::check($a);

        return back()->with($wrong ? 'error' : 'success', $wrong ? 'The sign-in did not work. The mail server said: '.$wrong : 'The sign-in worked. Waiting emails go out now.');
    }

    public function test(Request $request, int $account)
    {
        $to = $request->validate(['to' => 'required|email|max:190'])['to'];
        $html = \App\Support\EmailDesign::html(\App\Support\EmailDesign::starter(['head' => 'Your mailbox works', 'text' => 'This is a test from your dashboard. If you can read it, sending works.']));
        $m = Mailroom::test(EmailAccount::findOrFail($account), $to, 'Your mailbox works', Mailroom::sample($html));

        return back()->with($m->status === 'sent' ? 'success' : 'error', $m->status === 'sent' ? 'The mail server accepted the test for '.$to.'. Look in the spam folder too.' : 'Not sent. '.$m->error);
    }

    public function main(int $account)
    {
        $a = EmailAccount::where('active', true)->findOrFail($account);
        DB::transaction(function () use ($a) {
            EmailAccount::whereKeyNot($a->id)->where('is_default', true)->get()->each(fn ($x) => $x->forceFill(['is_default' => false])->save());
            $a->forceFill(['is_default' => true])->save();
        });

        return back()->with('success', $a->email.' is the main sender now.');
    }

    public function destroy(int $account)
    {
        $a = EmailAccount::findOrFail($account);
        if (EmailMessage::where('account_id', $a->id)->whereIn('status', ['queued', 'sending'])->exists()) {
            throw new \DomainException('Emails from this mailbox are still waiting. Cancel them or wait until they left.');
        }
        DB::transaction(function () use ($a) {
            $a->delete();
            $a->is_default && EmailAccount::orderBy('id')->first()?->forceFill(['is_default' => true])->save();
        });

        return redirect()->route('admin.email.mailboxes.index')->with('success', 'Mailbox removed. Its password is deleted here.');
    }

    public function workflow(Request $request, string $key)
    {
        $w = EmailWorkflow::where('key', $key)->firstOrFail();
        $inside = ! empty(config("email.workflows.$key.inside"));
        $data = $request->validate(['mode' => ['required', Rule::in($inside ? ['off', 'auto'] : ['off', 'check', 'auto'])], 'template_id' => [$inside ? 'exclude' : 'required', Rule::exists('email_templates', 'id')], 'days' => 'nullable|string|max:60']);
        if (config("email.workflows.$key.days")) {
            $days = array_values(array_unique(array_filter(array_map('intval', preg_split('/[^\d]+/', (string) ($data['days'] ?? ''), -1, PREG_SPLIT_NO_EMPTY)), fn ($d) => $d >= 0 && $d <= 120)));
            rsort($days);
            if (! $days) {
                return back()->withErrors(['days' => 'Write how many days before, for example 30, 7.']);
            }
            $data['days'] = $days;
        } else {
            unset($data['days']);
        }
        if ($data['mode'] !== 'off' && ! EmailAccount::main()) {
            throw new \DomainException('Connect a mailbox first. Then switch this on.');
        }
        $w->update($data);
        if ($data['mode'] === 'off') {
            EmailMessage::where('workflow', $key)->whereIn('status', ['review', 'queued'])->update(['status' => 'cancelled', 'error' => 'This automatic email was switched off.']);
        }

        return back()->with('success', $w->label.': '.['off' => 'off', 'check' => 'waits for your check', 'auto' => 'sent automatically'][$w->mode].'.');
    }
}
