<?php

namespace App\Http\Controllers\Admin\Email;

use App\Http\Controllers\Controller;
use App\Http\Controllers\EmailLinkController;
use App\Models\Client;
use App\Models\Document;
use App\Models\EmailAccount;
use App\Models\EmailMessage;
use App\Support\Audit;
use App\Support\ClientMail;
use App\Support\Mailroom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Emails about a client's own business: history, the ones that wait for a check, and personal messages. */
class ClientMailController extends Controller
{
    private function find(int $id): EmailMessage
    {
        return EmailMessage::readableBy(auth()->user())->findOrFail($id);
    }

    public function index(Request $request)
    {
        $f = $request->validate(['q' => 'nullable|string|max:100', 'status' => ['nullable', Rule::in(array_keys(config('email.message_statuses')))], 'workflow' => ['nullable', Rule::in(array_merge(['personal'], array_keys(config('email.workflows'))))]]);
        // Without a scheduled job, opening this page moves the waiting emails on
        CampaignController::cron() || Mailroom::soon();
        $user = $request->user();

        return view('admin.email.client-mail', [
            'filters' => $f, 'review' => EmailMessage::readableBy($user)->with('client:id,name')->where('status', 'review')->latest('id')->limit(50)->get(), 'account' => EmailAccount::main(), 'cron' => CampaignController::cron(),
            'messages' => EmailMessage::readableBy($user)->with('client:id,name')->where('status', '!=', 'review')->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('to_email', 'like', $l = '%'.addcslashes(trim($v), '%_\\').'%')->orWhere('to_name', 'like', $l)->orWhere('title', 'like', $l)))
                ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->when($f['workflow'] ?? null, fn ($q, $v) => $v === 'personal' ? $q->whereNull('workflow') : $q->where('workflow', $v))->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function show(int $message)
    {
        $m = $this->find($message)->load(['client:id,name', 'creator:id,name', 'account:id,email', 'subject']);
        $why = null;
        if ($m->html === null) {
            try {
                ClientMail::build($m);
            } catch (\DomainException $e) {
                $why = $e->getMessage();
            }
        }

        return view('admin.email.client-message', ['m' => $m, 'why' => $why]);
    }

    public function look(int $message)
    {
        $m = $this->find($message);
        try {
            $html = $m->html ?? ClientMail::build($m)[1];
        } catch (\DomainException $e) {
            $html = '<p style="font-family:Arial;padding:24px">'.e($e->getMessage()).'</p>';
        }

        return response($html)->withHeaders(EmailLinkController::SAFE);
    }

    public function decide(Request $request, int $message)
    {
        $to = $request->validate(['to' => 'required|in:send,discard,retry'])['to'];
        $m = $this->find($message);
        $from = ['send' => ['review'], 'discard' => ['review', 'queued'], 'retry' => ['failed']][$to];
        // One statement, so two people cannot send the same email twice
        $done = EmailMessage::whereKey($m->id)->whereIn('status', $from)->update($to === 'discard' ? ['status' => 'cancelled', 'error' => 'Stopped by '.$request->user()->name] : ['status' => 'queued', 'next_at' => null, 'attempts' => 0, 'error' => null]);
        if (! $done) {
            throw new \DomainException('This is no longer possible. The email is now: '.strtolower($m->refresh()->badge[0]).'.');
        }
        Audit::record('email_'.$to, $m, $m->title);
        $to !== 'discard' && Mailroom::soon();

        return redirect()->route('admin.clientmail.show', $m)->with('success', $to === 'discard' ? 'This email will not be sent.' : 'The email is on its way. Reload in a moment to see what the mail server says.');
    }

    /* ── A personal message ── */

    /** @return array{0: ?Client, 1: ?Document} */
    private function about(Request $request): array
    {
        $user = $request->user();
        $doc = null;
        if ($request->filled('document')) {
            $doc = Document::visibleInAnyType($user)->findOrFail($request->integer('document'));
            abort_unless($user->allowed($doc->type.'.sensitive'), 403);
        }
        $client = $request->filled('client') ? Client::visibleTo($user)->findOrFail($request->integer('client')) : ($doc?->client_id ? Client::visibleTo($user)->find($doc->client_id) : null);

        return [$client, $doc];
    }

    public function create(Request $request)
    {
        [$client, $doc] = $this->about($request);
        $user = $request->user();
        $label = $doc ? config("documents.types.$doc->type.label") : null;
        $seen = $user->allowed('clients.sensitive');

        return view('admin.email.compose', [
            'client' => $client, 'doc' => $doc, 'account' => EmailAccount::main(), 'seen' => $seen,
            'clients' => Client::visibleTo($user)->whereNotNull('email')->where('email', '!=', '')->orderBy('name')->get(['id', 'name', 'company', 'email']),
            'to' => $client?->email ?: ($doc?->data['client_email'] ?? null), 'file' => $this->file($request->query('file')),
            'subject' => $doc ? "$label $doc->number from ".Mailroom::ourName() : '',
            'text' => "Hello {{first_name|there}},\n\n".($doc ? 'please find '.strtolower($label)." **$doc->number** ".($doc->type === 'invoice' ? 'below'.($request->query('file') ? ' and in the attached PDF.' : '.') : 'attached.')."\n\nIf you have a question, simply reply to this email." : '')."\n\nKind regards,\n".$user->name,
            'nonce' => Str::random(24),
        ]);
    }

    /** The PDF made in the document editor, kept privately until the message is sent. */
    public function attach(Request $request)
    {
        $max = config('email.attachment_mb') * 1024;
        $file = $request->validate(['pdf' => "required|file|mimes:pdf|max:$max", 'name' => 'required|string|max:120'])['pdf'];
        [, $doc] = $this->about($request);
        abort_unless($doc, 404);
        $path = $file->storeAs('email-files/'.$request->user()->id, Str::lower(Str::random(32)).'.pdf', 'local');
        $request->session()->put('mail-file.'.($key = Str::random(16)), ['path' => $path, 'name' => Str::limit(preg_replace('/[^\w\-. ]+/', '', $request->string('name')), 90, '').'.pdf', 'mime' => 'application/pdf', 'document' => $doc->id]);
        Audit::record('exported', $doc, null, [], ['format' => 'pdf for email']);

        return response()->json(['url' => route('admin.clientmail.create', ['document' => $doc->id, 'file' => $key])]);
    }

    private function file(mixed $key): ?array
    {
        $file = is_string($key) ? session('mail-file.'.preg_replace('/\W/', '', $key)) : null;

        return $file && Storage::disk('local')->exists($file['path']) ? $file + ['key' => $key] : null;
    }

    private function letter(Request $request): array
    {
        $data = $request->validate(['to' => 'nullable|email|max:190', 'subject' => 'required|string|max:200', 'message' => 'required|string|max:20000'], ['subject.required' => 'Write a subject.', 'message.required' => 'Write a message.']);
        [$client, $doc] = $this->about($request);
        $known = $client?->email ?: ($doc?->data['client_email'] ?? null);
        // The address is only a free choice for people who may see and handle client addresses
        $to = $request->user()->allowed('clients.sensitive') && ! empty($data['to']) ? $data['to'] : $known;
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['to' => $client || $doc ? 'This client has no email address yet.' : 'Choose a client.']);
        }

        return [$client, $doc, $to, ...ClientMail::letter($data['subject'], $data['message'], $client, $to, $doc)];
    }

    public function preview(Request $request)
    {
        [, , $to, $title, $html] = $this->letter($request);

        return response()->json(['html' => $html, 'subject' => $title]);
    }

    public function store(Request $request)
    {
        $extra = $request->validate(['nonce' => 'required|string|size:24', 'file' => 'nullable|string|max:40', 'files' => 'nullable|array|max:5', 'files.*' => 'file|extensions:pdf,png,jpg,jpeg,doc,docx,xls,xlsx,csv,txt,zip|max:'.config('email.attachment_mb') * 1024], ['files.*.extensions' => 'This type of file is not allowed.', 'files.*.max' => 'A file can be up to '.config('email.attachment_mb').' MB.']);
        [$client, $doc, $to, $title, $html] = $this->letter($request);
        $account = EmailAccount::main() ?? throw new \DomainException('Connect a mailbox first, under Mailbox and Automatic Emails.');
        $pdf = $this->file($extra['file'] ?? null);
        if ($pdf && $pdf['document'] !== $doc?->id) {
            $pdf = null;
        }
        $size = collect($extra['files'] ?? [])->sum(fn ($f) => $f->getSize()) + ($pdf ? Storage::disk('local')->size($pdf['path']) : 0);
        if ($size > config('email.attachment_mb') * 1048576) {
            throw ValidationException::withMessages(['files' => 'All files together can be up to '.config('email.attachment_mb').' MB. Many mail servers refuse more.']);
        }
        $files = $pdf ? [array_diff_key($pdf, ['key' => 1, 'document' => 1])] : [];
        foreach ($extra['files'] ?? [] as $f) {
            $files[] = ['path' => $f->store('email-files/'.$request->user()->id, 'local'), 'name' => Str::limit(basename($f->getClientOriginalName()), 100, ''), 'mime' => $f->getMimeType() ?: 'application/octet-stream'];
        }
        $m = Mailroom::queue(['kind' => 'client', 'event_key' => 'personal:'.$request->user()->id.':'.$extra['nonce'], 'client_id' => $client?->id ?? $doc?->client_id, 'account_id' => $account->id, 'subject_type' => $doc?->getMorphClass(), 'subject_id' => $doc?->id, 'money' => (bool) $doc,
            'to_email' => $to, 'to_name' => $client?->name ?? $doc?->client_name, 'title' => Str::limit($title, 240), 'html' => $html, 'attachments' => $files ?: null]);
        if (! $m) {
            return redirect()->route('admin.clientmail.index')->with('success', 'This email was already sent once, so it was not sent again.');
        }
        $pdf && $request->session()->forget('mail-file.'.$pdf['key']);
        Audit::record('email_sent', $client ?? $doc, $title, [], ['to' => $m->to_email, 'files' => count($files)]);
        Mailroom::soon();

        return redirect()->route('admin.clientmail.show', $m)->with('success', 'The email is on its way. Reload in a moment to see what the mail server says.');
    }

    public function download(int $message, int $file)
    {
        $f = $this->find($message)->attachments[$file] ?? null;
        abort_unless($f && Storage::disk('local')->exists($f['path']), 404);

        return Storage::disk('local')->download($f['path'], $f['name'], ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff']);
    }
}
