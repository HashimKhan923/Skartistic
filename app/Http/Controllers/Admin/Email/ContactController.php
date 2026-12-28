<?php

namespace App\Http\Controllers\Admin\Email;

use App\Http\Controllers\Controller;
use App\Models\AuditLead;
use App\Models\Client;
use App\Models\Contact;
use App\Models\EmailBlock;
use App\Models\EmailContact;
use App\Models\EmailGroup;
use App\Support\Audit;
use App\Support\ContactFile;
use App\Support\Library;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ContactController extends Controller
{
    private function filters(Request $request): array
    {
        return $request->validate(['q' => 'nullable|string|max:100', 'category' => ['nullable', Rule::in(array_keys(config('email.categories')))], 'status' => 'nullable|in:none,subscribed,unsubscribed,blocked,duplicates', 'group' => 'nullable|integer', 'tag' => 'nullable|string|max:30']);
    }

    private function query(array $f)
    {
        return EmailContact::query()
            ->when($f['q'] ?? null, function ($q, $v) {
                $like = '%'.addcslashes(trim($v), '%_\\').'%';
                $q->where(fn ($w) => collect(['name', 'email', 'company', 'phone', 'tags'])->each(fn ($c) => $w->orWhere($c, 'like', $like)));
            })
            ->when($f['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when($f['group'] ?? null, fn ($q, $v) => $q->whereHas('groups', fn ($g) => $g->whereKey($v)))
            ->when($f['tag'] ?? null, fn ($q, $v) => $q->where('tags', 'like', '%,'.addcslashes(mb_strtolower($v), '%_\\').',%'))
            ->when($f['status'] ?? null, fn ($q, $v) => match ($v) {
                'blocked' => $q->whereHas('block', fn ($b) => $b->where('reason', '!=', 'unsubscribed')),
                // The address is always unique, so this looks for the same phone, or the same name at the same company
                'duplicates' => $q->whereExists(fn ($x) => $x->from('email_contacts as d')->whereColumn('d.id', '!=', 'email_contacts.id')->where(fn ($w) => $w->where(fn ($p) => $p->where('d.phone', '!=', '')->whereColumn('d.phone', 'email_contacts.phone'))
                    ->orWhere(fn ($n) => $n->where('d.name', '!=', '')->whereColumn('d.name', 'email_contacts.name')->whereRaw("coalesce(d.company,'') = coalesce(email_contacts.company,'')")))),
                default => $q->where('status', $v),
            });
    }

    public function index(Request $request)
    {
        $f = $this->filters($request);

        return view('admin.email.contacts', [
            'filters' => $f, 'contacts' => $this->query($f)->with(['groups', 'block'])->when(($f['status'] ?? '') === 'duplicates', fn ($q) => $q->orderBy('name')->orderBy('phone'))->latest('id')->paginate(50)->withQueryString(),
            'groups' => EmailGroup::withCount('contacts')->orderBy('name')->get(), 'tags' => $this->tags(),
            'counts' => ['all' => EmailContact::count(), 'reach' => EmailContact::reachable()->count(), 'none' => EmailContact::where('status', 'none')->count(), 'out' => EmailBlock::count()],
        ]);
    }

    public static function tags()
    {
        return EmailContact::whereNotNull('tags')->distinct()->limit(2000)->pluck('tags')->flatMap(fn ($t) => array_filter(explode(',', $t)))->countBy()->sortDesc()->keys()->take(60)->sort()->values();
    }

    public function create()
    {
        return $this->form(new EmailContact);
    }

    public function edit(int $contact)
    {
        return $this->form(EmailContact::with(['groups', 'block', 'client', 'messages' => fn ($q) => $q->where('kind', 'campaign')->with('campaign:id,name')->limit(20)])->findOrFail($contact));
    }

    private function form(EmailContact $contact)
    {
        return view('admin.email.contact', ['contact' => $contact, 'groups' => EmailGroup::orderBy('name')->get(), 'clients' => Client::visibleTo(auth()->user())->orderBy('name')->get(['id', 'name', 'company'])]);
    }

    public function store(Request $request)
    {
        return $this->save($request, new EmailContact(['source' => 'Added by hand', 'created_by' => $request->user()->id]));
    }

    public function update(Request $request, int $contact)
    {
        return $this->save($request, EmailContact::findOrFail($contact));
    }

    private function save(Request $request, EmailContact $contact)
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => 'nullable|string|max:190', 'email' => ['required', 'email', 'max:190', Rule::unique('email_contacts')->ignore($contact)], 'company' => 'nullable|string|max:190', 'phone' => 'nullable|string|max:60',
            'category' => ['required', Rule::in(array_keys(config('email.categories')))], 'tags' => 'nullable|string|max:400', 'status' => 'required|in:none,subscribed,unsubscribed', 'consent' => 'nullable|string|max:500', 'client_id' => 'nullable|integer',
            'groups' => 'nullable|array', 'groups.*' => Rule::exists('email_groups', 'id'),
        ], ['email.unique' => 'This email address is already in your contacts.']);
        if (! empty($data['client_id']) && (int) $data['client_id'] !== $contact->client_id && ! Client::visibleTo($request->user())->whereKey($data['client_id'])->exists()) {
            throw ValidationException::withMessages(['client_id' => 'Choose the client from the list.']);
        }
        $data['tags'] = Library::tags($data['tags'] ?? null);
        $agrees = $data['status'] === 'subscribed' && ($contact->status !== 'subscribed' || $contact->email !== $data['email']);
        if ($agrees && blank($data['consent'] ?? null)) {
            throw ValidationException::withMessages(['consent' => 'Write how and when this person agreed, for example "Asked for the newsletter by email on 3 May".']);
        }
        $block = EmailBlock::where('email', $data['email'])->first();
        if ($agrees && $block && $block->reason !== 'unsubscribed') {
            throw ValidationException::withMessages(['status' => 'This address is blocked ('.strtolower(config('email.block_reasons')[$block->reason][0]).'). Remove the block first.']);
        }
        if ($agrees && $block && $contact->exists && $data['consent'] === $contact->consent) {
            throw ValidationException::withMessages(['consent' => 'This person unsubscribed. Write how and when they agreed again.']);
        }
        DB::transaction(function () use ($contact, $data, $agrees, $block) {
            $contact->fill(array_diff_key($data, ['groups' => 1]) + ['client_id' => null]);
            if ($agrees) {
                $contact->consent_at = now();
                $block?->delete();
            } elseif ($data['status'] === 'unsubscribed') {
                EmailBlock::put($data['email'], 'unsubscribed', 'Set by '.auth()->user()->name);
            }
            $contact->save();
            $contact->groups()->sync($data['groups'] ?? []);
        });

        return redirect()->route('admin.email.contacts.index')->with('success', 'Contact saved.');
    }

    public function destroy(int $contact)
    {
        EmailContact::findOrFail($contact)->delete();

        return redirect()->route('admin.email.contacts.index')->with('success', 'Contact deleted. If they had unsubscribed, we still remember that.');
    }

    /** Stops or allows every email to an address. */
    public function block(Request $request, int $contact)
    {
        $contact = EmailContact::findOrFail($contact);
        if ($request->boolean('on')) {
            EmailBlock::put($contact->email, 'manual', 'Set by '.$request->user()->name);
        } else {
            EmailBlock::where('email', $contact->email)->where('reason', '!=', 'unsubscribed')->get()->each->delete();
            $contact->status === 'unsubscribed' && EmailBlock::put($contact->email, 'unsubscribed');
        }

        return back()->with('success', $request->boolean('on') ? 'Blocked. This address gets no email from here any more.' : 'The block is removed.');
    }

    /** One change for many contacts: the ticked ones, or everything the filters show. */
    public function bulk(Request $request)
    {
        $data = $request->validate([
            'do' => 'required|in:category,tag,untag,group,ungroup,subscribe,unsubscribe,delete', 'ids' => 'nullable|array|max:500', 'ids.*' => 'integer', 'everything' => 'nullable|boolean',
            'category' => ['nullable', 'required_if:do,category', Rule::in(array_keys(config('email.categories')))], 'tag' => 'nullable|required_if:do,tag,untag|string|max:30', 'group' => ['nullable', 'required_if:do,group,ungroup', Rule::exists('email_groups', 'id')], 'consent' => 'nullable|required_if:do,subscribe|string|max:500',
        ], ['consent.required_if' => 'Write how and when these people agreed.', 'category.required_if' => 'Choose a category.', 'tag.required_if' => 'Write a tag.', 'group.required_if' => 'Choose a group.']);
        abort_if($data['do'] === 'delete' && ! $request->user()->allowed('email.delete'), 403);
        parse_str((string) $request->input('filter'), $f);
        $query = $request->boolean('everything') ? $this->query($this->filters(new Request($f))) : EmailContact::whereKey($data['ids'] ?? []);
        $ids = $query->pluck('id');
        if ($ids->isEmpty()) {
            throw new \DomainException('Tick at least one contact first.');
        }
        $n = 0;
        DB::transaction(function () use ($data, $ids, &$n, $request) {
            foreach ($ids->chunk(500) as $part) {
                $rows = EmailContact::whereKey($part);
                $n += match ($data['do']) {
                    'category' => $rows->update(['category' => $data['category']]),
                    'delete' => $rows->delete(),
                    'group' => tap($part->count(), fn () => DB::table('email_contact_group')->insertOrIgnore($part->map(fn ($id) => ['group_id' => $data['group'], 'contact_id' => $id])->values()->all())),
                    'ungroup' => DB::table('email_contact_group')->where('group_id', $data['group'])->whereIn('contact_id', $part)->delete(),
                    'tag', 'untag' => $rows->get()->each(function ($c) use ($data) {
                        $tag = trim((string) Library::tags($data['tag']), ',');
                        $c->newQuery()->whereKey($c->id)->update(['tags' => Library::tags(implode(',', $data['do'] === 'tag' ? [...$c->tag_list, $tag] : array_diff($c->tag_list, [$tag])) ?: null)]);
                    })->count(),
                    // People who left are never brought back in bulk
                    'subscribe' => $rows->where('status', 'none')->whereDoesntHave('block')->update(['status' => 'subscribed', 'consent' => $data['consent'], 'consent_at' => now()]),
                    'unsubscribe' => tap($rows->get(), function ($all) {
                        foreach ($all as $c) {
                            EmailBlock::put($c->email, 'unsubscribed', 'Set by '.auth()->user()->name);
                        }
                        EmailContact::whereKey($all->modelKeys())->update(['status' => 'unsubscribed']);
                    })->count(),
                };
            }
            Audit::record('bulk_changed', null, "$n email contacts: ".$data['do'], [], array_filter(array_intersect_key($data, ['do' => 1, 'category' => 1, 'tag' => 1, 'group' => 1, 'consent' => 1])));
        });

        return back()->with('success', number_format($n).' '.Str::plural('contact', $n).' changed.'.($data['do'] === 'subscribe' && $n < $ids->count() ? ' The others were subscribed already, had unsubscribed or are blocked, so they stay as they are.' : ''));
    }

    /* ── Groups ── */

    public function group(Request $request, ?int $group = null)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('email_groups')->ignore($group)]], ['name.unique' => 'There is already a group with this name.']);
        EmailGroup::findOrNew($group)->fill($data)->save();

        return back()->with('success', 'Group saved.');
    }

    public function dropGroup(int $group)
    {
        EmailGroup::findOrFail($group)->delete();

        return redirect()->route('admin.email.contacts.index')->with('success', 'Group deleted. Its contacts are still here.');
    }

    /* ── In and out ── */

    public function export(Request $request)
    {
        $f = $this->filters($request);
        Audit::record('exported', null, 'Email contacts', [], array_filter($f) + ['count' => $this->query($f)->count()]);

        return response()->streamDownload(function () use ($f) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Name', 'Email', 'Company', 'Phone', 'Category', 'Tags', 'Groups', 'Status', 'Source', 'How they agreed', 'Date added'], ',', '"', '');
            $this->query($f)->with(['groups', 'block'])->chunkById(500, function ($rows) use ($out) {
                foreach ($rows as $c) {
                    fputcsv($out, array_map(ContactFile::cell(...), [$c->name, $c->email, $c->company, $c->phone, config('email.categories')[$c->category], implode(', ', $c->tag_list), $c->groups->pluck('name')->implode(', '), $c->badge[0], $c->source, $c->consent, $c->created_at->format('Y-m-d')]), ',', '"', '');
                }
            });
            fclose($out);
        }, 'email-contacts-'.today()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function waiting(Request $request): string
    {
        return 'email-imports/'.$request->user()->id.'.json';
    }

    /** Step 1: read the file and show what is in it. Nothing is added yet. */
    public function upload(Request $request)
    {
        $file = $request->validate(['file' => 'required|file|max:5120|extensions:csv,txt,xlsx'], ['file.extensions' => 'Choose a CSV or Excel (.xlsx) file.', 'file.max' => 'The file can be up to 5 MB.', 'file.required' => 'Choose a file.'])['file'];
        $rows = ContactFile::rows($file->getRealPath(), $file->getClientOriginalExtension());
        Storage::disk('local')->put($this->waiting($request), json_encode(['name' => Str::limit($file->getClientOriginalName(), 80, ''), 'rows' => $rows], JSON_INVALID_UTF8_SUBSTITUTE));

        return redirect()->route('admin.email.contacts.import');
    }

    public function import(Request $request)
    {
        $kept = json_decode((string) Storage::disk('local')->get($this->waiting($request)), true);
        if (! $kept) {
            return redirect()->route('admin.email.contacts.index');
        }
        [$map, $titles] = ContactFile::columns($kept['rows']);
        if ($request->has('map')) {
            $map = array_map('intval', array_filter((array) $request->query('map'), fn ($v) => is_numeric($v)));
            $titles = $request->boolean('titles');
        }
        $people = ContactFile::people($kept['rows'], $map, $titles);
        $have = collect(array_keys($people['good']))->chunk(500)->flatMap(fn ($part) => EmailContact::whereIn('email', $part)->pluck('email'));

        return view('admin.email.import', ['file' => $kept['name'], 'rows' => $kept['rows'], 'map' => $map, 'titles' => $titles, 'people' => $people, 'have' => $have->count(), 'groups' => EmailGroup::orderBy('name')->get()]);
    }

    /** Step 2: add them. Only a person who confirms the consent makes them subscribers. */
    public function finish(Request $request)
    {
        $data = $request->validate(['map' => 'required|array', 'map.*' => 'nullable|integer|min:0|max:200', 'titles' => 'nullable|boolean', 'category' => ['required', Rule::in(array_keys(config('email.categories')))], 'group' => ['nullable', Rule::exists('email_groups', 'id')], 'known' => 'required|in:skip,fill', 'agreed' => 'nullable|boolean', 'consent' => 'nullable|required_if:agreed,1|string|max:500'],
            ['consent.required_if' => 'Write how and when these people agreed.']);
        $kept = json_decode((string) Storage::disk('local')->get($this->waiting($request)), true) ?: throw new \DomainException('This import was already finished. Choose the file again.');
        $people = ContactFile::people($kept['rows'], array_map('intval', array_filter($data['map'], fn ($v) => $v !== null)), $request->boolean('titles'))['good'];
        $agreed = $request->boolean('agreed');
        $new = $filled = 0;
        DB::transaction(function () use ($people, $data, $agreed, $kept, $request, &$new, &$filled) {
            foreach (array_chunk($people, 500, true) as $part) {
                $emails = array_keys($part);
                $have = EmailContact::whereIn('email', $emails)->get()->keyBy('email');
                $blocked = EmailBlock::whereIn('email', $emails)->pluck('reason', 'email');
                $rows = [];
                foreach ($part as $email => $p) {
                    if ($old = $have[$email] ?? null) {
                        $empty = array_filter(['name' => $p['name'], 'company' => $p['company'], 'phone' => $p['phone']], fn ($v, $k) => $v && ! $old->$k, ARRAY_FILTER_USE_BOTH);
                        if ($data['known'] === 'fill' && $empty) {
                            EmailContact::whereKey($old->id)->update($empty);
                            $filled++;
                        }

                        continue;
                    }
                    $out = isset($blocked[$email]);
                    $rows[] = ['category' => $p['category'] ?? $data['category'], 'status' => $out ? ($blocked[$email] === 'unsubscribed' ? 'unsubscribed' : 'none') : ($agreed ? 'subscribed' : 'none'), 'source' => 'Import: '.$kept['name'], 'consent' => $agreed && ! $out ? $data['consent'] : null, 'consent_at' => $agreed && ! $out ? now() : null,
                        'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()] + $p;
                }
                $new += EmailContact::query()->toBase()->insertOrIgnore($rows);
                if (! empty($data['group'])) {
                    DB::table('email_contact_group')->insertOrIgnore(EmailContact::whereIn('email', $emails)->pluck('id')->map(fn ($id) => ['group_id' => $data['group'], 'contact_id' => $id])->all());
                }
            }
            Audit::record('imported', null, "$new email contacts from ".$kept['name'], [], ['new' => $new, 'filled' => $filled, 'consent' => $agreed ? $data['consent'] : null]);
        });
        Storage::disk('local')->delete($this->waiting($request));

        return redirect()->route('admin.email.contacts.index')->with('success', number_format($new).' new '.Str::plural('contact', $new).' added'.($filled ? ', '.$filled.' completed' : '').'.'.($agreed ? '' : ' They are not subscribed, because nobody confirmed that they agreed.'));
    }

    /** Copies people who are already in the system. It never subscribes anyone. */
    public function gather(Request $request)
    {
        $from = $request->validate(['from' => 'required|in:clients,messages,leads'])['from'];
        $user = $request->user();
        abort_unless($user->allowed($from === 'clients' ? 'clients.sensitive' : 'messages.view'), 403);
        [$rows, $category, $source] = match ($from) {
            'clients' => [Client::visibleTo($user)->whereNotNull('email')->get(['id', 'name', 'company', 'email', 'phone']), 'client', 'Client list'],
            'messages' => [Contact::genuine()->whereNotNull('email')->latest('id')->get(['name', 'email', 'phone']), 'potential', 'Website message'],
            'leads' => [AuditLead::genuine()->whereNotNull('email')->latest('id')->get(), 'lead', 'Audit request'],
        };
        $out = EmailBlock::where('reason', 'unsubscribed')->pluck('email')->flip();
        $people = $rows->filter(fn ($r) => filter_var($r->email, FILTER_VALIDATE_EMAIL))->unique(fn ($r) => mb_strtolower($r->email))->map(fn ($r) => ['name' => Str::limit($r->name, 185, '') ?: null, 'email' => $e = mb_strtolower($r->email), 'company' => $r->company ?? null, 'phone' => Str::limit((string) $r->phone, 55, '') ?: null, 'category' => $category, 'source' => $source,
            'status' => isset($out[$e]) ? 'unsubscribed' : 'none', 'client_id' => $from === 'clients' ? $r->id : null, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        $n = 0;
        foreach ($people->chunk(500) as $part) {
            $n += EmailContact::query()->toBase()->insertOrIgnore($part->values()->all());
        }
        if ($from === 'clients') {
            foreach ($people as $p) {
                EmailContact::where('email', $p['email'])->whereNull('client_id')->update(['client_id' => $p['client_id']]);
            }
        }
        Audit::record('imported', null, "$n email contacts: $source");

        return back()->with('success', $n ? "$n new ".Str::plural('contact', $n).' added. They are not subscribed until someone confirms that they agreed.' : 'Everyone from there is already in your contacts.');
    }
}
