<?php

namespace App\Http\Controllers\Admin\Email;

use App\Http\Controllers\Controller;
use App\Http\Controllers\EmailLinkController;
use App\Models\EmailAccount;
use App\Models\EmailTemplate;
use App\Models\MediaFile;
use App\Support\EmailDesign;
use App\Support\Mailroom;
use App\Support\Uploads;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TemplateController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['q' => 'nullable|string|max:100', 'category' => ['nullable', Rule::in(array_keys(config('email.template_categories')))]]);
        $like = '%'.addcslashes(trim($f['q'] ?? ''), '%_\\').'%';

        return view('admin.email.templates', ['filters' => $f, 'templates' => EmailTemplate::with('workflows')->when($f['q'] ?? null, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('subject', 'like', $like)))->when($f['category'] ?? null, fn ($q, $v) => $q->where('category', $v))->latest('updated_at')->latest('id')->paginate(18)->withQueryString()]);
    }

    public function create(Request $request)
    {
        if ($request->query('mode') === 'html') {
            return $this->form(new EmailTemplate(['mode' => 'html', 'html' => "<div style=\"max-width:600px;margin:0 auto;padding:24px\">\n  <h1>Hello {{first_name|there}}</h1>\n  <p>Your text</p>\n</div>"]));
        }

        return $this->form(new EmailTemplate(['design' => EmailDesign::starter(['head' => 'Hello {{first_name|there}}', 'text' => 'Write your text here.', 'blocks' => ['button']])]));
    }

    public function edit(int $template)
    {
        return $this->form(EmailTemplate::findOrFail($template));
    }

    private function form(EmailTemplate $template)
    {
        return view('admin.email.builder', [
            'template' => $template, 'account' => EmailAccount::main(), 'design' => $template->mode === 'blocks' ? EmailDesign::clean($template->design ?? []) : null,
            'pictures' => auth()->user()->allowed('media.view') ? MediaFile::where('mime_type', 'like', 'image/%')->where('mime_type', 'not like', '%svg%')->latest('id')->limit(40)->get() : collect(),
        ]);
    }

    private function data(Request $request, string $mode): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:150', 'category' => ['required', Rule::in(array_keys(config('email.template_categories')))], 'subject' => 'nullable|string|max:200', 'preheader' => 'nullable|string|max:200',
            'design' => [$mode === 'blocks' ? 'required' : 'exclude', 'string', 'max:1000000'], 'html' => [$mode === 'html' ? 'required' : 'exclude', 'string', 'max:500000'],
        ], ['name.required' => 'Give the template a name.']);
        if ($mode === 'blocks') {
            $data['design'] = EmailDesign::clean(json_decode($data['design'], true) ?: throw ValidationException::withMessages(['design' => 'The design could not be read. Reload the page and try again.']));
        } else {
            $data['html'] = EmailDesign::safeHtml($data['html']);
        }

        return $data;
    }

    public function store(Request $request)
    {
        $mode = $request->input('mode') === 'html' ? 'html' : 'blocks';
        $t = EmailTemplate::create($this->data($request, $mode) + ['mode' => $mode, 'created_by' => $request->user()->id, 'updated_by' => $request->user()->id]);

        return $this->saved($request, $t);
    }

    public function update(Request $request, int $template)
    {
        $t = EmailTemplate::findOrFail($template);
        if ($request->integer('version') !== $t->version) {
            throw ValidationException::withMessages(['version' => 'Someone saved a newer version of this template while you were working. Open it in another tab to see what changed.']);
        }
        $t->update($this->data($request, $t->mode) + ['version' => $t->version + 1, 'updated_by' => $request->user()->id]);

        return $this->saved($request, $t);
    }

    private function saved(Request $request, EmailTemplate $t)
    {
        $url = route('admin.email.templates.edit', $t);

        return $request->expectsJson() ? response()->json(['url' => $url, 'action' => route('admin.email.templates.update', $t), 'version' => $t->version]) : redirect($url)->with('success', 'Template saved.');
    }

    /** The builder sends its present state and gets finished HTML, so there is only one place that draws an email. */
    public function draw(Request $request)
    {
        $data = $request->validate(['design' => 'nullable|string|max:1000000', 'html' => 'nullable|string|max:500000', 'preheader' => 'nullable|string|max:200', 'edit' => 'nullable|boolean', 'raw' => 'nullable|boolean']);
        if (isset($data['html'])) {
            return response()->json(['html' => Mailroom::sample(EmailDesign::ownHtml($data['html'], $data['preheader'] ?? null))]);
        }
        $design = EmailDesign::clean(json_decode($data['design'] ?? '', true) ?: []);
        if ($request->boolean('edit')) {
            return response()->json(['html' => EmailDesign::html($design, null, true)]);
        }
        if ($request->boolean('raw')) {
            return response()->json(['html' => EmailDesign::html($design, $data['preheader'] ?? null)]);
        }

        return response()->json(['html' => Mailroom::sample(EmailDesign::html($design, $data['preheader'] ?? null))]);
    }

    /** A finished template by itself, for the small pictures in lists. */
    public function look(int $template)
    {
        $t = EmailTemplate::findOrFail($template);

        return response(Mailroom::sample($t->render(), $t->category !== 'client'))->withHeaders(EmailLinkController::SAFE);
    }

    public function test(Request $request)
    {
        $data = $request->validate(['to' => 'required|email|max:190', 'subject' => 'nullable|string|max:200', 'preheader' => 'nullable|string|max:200', 'design' => 'nullable|string|max:1000000', 'html' => 'nullable|string|max:500000']);
        $account = EmailAccount::main() ?? throw new \DomainException('Connect a mailbox first, under Mailbox and Automatic Emails.');
        $html = isset($data['html']) ? EmailDesign::ownHtml($data['html'], $data['preheader'] ?? null) : EmailDesign::html(json_decode($data['design'] ?? '', true) ?: [], $data['preheader'] ?? null);
        $m = Mailroom::test($account, $data['to'], Mailroom::sample(($data['subject'] ?? '') ?: 'Template'), Mailroom::sample($html));

        return $m->status === 'sent' ? response()->json(['message' => 'The mail server accepted the test for '.$m->to_email.'. Look in the spam folder too.']) : response()->json(['message' => 'Not sent. '.$m->error], 422);
    }

    /** Pictures go to the public folder, because the reader's email program has to fetch them. */
    public function picture(Request $request)
    {
        $file = $request->validate(['image' => 'required|image|mimes:png,jpg,jpeg,gif|max:4096'], ['image.mimes' => 'Use a PNG, JPG or GIF. Many email programs do not show other types.', 'image.max' => 'The picture can be up to 4 MB. Smaller ones load faster.'])['image'];

        return response()->json(['url' => asset('storage/'.Uploads::store($file, 'email', 'image'))]);
    }

    public function duplicate(int $template)
    {
        $t = EmailTemplate::findOrFail($template);
        $copy = $t->replicate(['version']);
        $copy->forceFill(['name' => mb_substr($t->name, 0, 140).' (copy)', 'version' => 1, 'created_by' => auth()->id(), 'updated_by' => auth()->id()])->save();

        return redirect()->route('admin.email.templates.edit', $copy)->with('success', 'This is the copy. Change what you need and save.');
    }

    public function destroy(int $template)
    {
        $t = EmailTemplate::with('workflows')->findOrFail($template);
        if ($t->workflows->isNotEmpty()) {
            throw new \DomainException('This template is used by the automatic email "'.$t->workflows[0]->label.'". Choose another template there first.');
        }
        $t->delete();

        return redirect()->route('admin.email.templates.index')->with('success', 'Template deleted. Campaigns that were already sent keep their content.');
    }
}
