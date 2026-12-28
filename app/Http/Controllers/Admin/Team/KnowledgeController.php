<?php

namespace App\Http\Controllers\Admin\Team;

use App\Http\Controllers\Controller;
use App\Models\KnowledgeFolder;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeRule;
use App\Models\Role;
use App\Models\User;
use App\Support\Access;
use App\Support\Approvals;
use App\Support\Audit;
use App\Support\Library;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The Knowledge Base. The route only asks for "knowledge.view"; the rest is decided per folder and entry. */
class KnowledgeController extends Controller
{
    /** Worked out once per request and never kept longer, so a changed rule counts at once. */
    private function library(): Library
    {
        $kept = request()->attributes;
        $kept->has('library') || $kept->set('library', new Library(auth()->user()));

        return $kept->get('library');
    }

    /** Hidden entries do not exist for this person; visible ones without the right are refused. */
    private function find(int $id, string $action = 'view'): KnowledgeItem
    {
        $item = $this->library()->limit(KnowledgeItem::query())->findOrFail($id);
        abort_unless($this->library()->can($action, $item), 403);

        return $item;
    }

    private function folderOr404(int $id): KnowledgeFolder
    {
        $folder = $this->library()->folders[$id] ?? null;
        abort_unless($folder && $this->library()->can('view', $folder), 404);

        return $folder;
    }

    public function index(Request $request)
    {
        $f = $request->validate([
            'folder' => 'nullable|integer', 'q' => 'nullable|string|max:100', 'kind' => ['nullable', Rule::in(array_keys(config('knowledge.kinds')))], 'tag' => 'nullable|string|max:30',
            'show' => 'nullable|in:favourites,mine,drafts,archived',
        ]);
        $user = $request->user();
        $library = $this->library();
        $folder = isset($f['folder']) ? $this->folderOr404((int) $f['folder']) : null;
        $filtering = (bool) array_filter(array_diff_key($f, ['folder' => 1]));
        $seen = fn () => $library->limit(KnowledgeItem::query());
        $show = $f['show'] ?? null;
        $favourites = DB::table('knowledge_favourites')->where('user_id', $user->id)->pluck('item_id')->all();
        // Without a search the start page lists only entries whose folder is hidden, so a single shared entry can be found
        $within = $folder ? ($filtering ? $this->below($folder->id) : [$folder->id]) : null;
        $items = $seen()->with(['current', 'folder:id,name', 'editor:id,name'])
            ->when($within, fn ($q) => $q->whereIn('folder_id', $within))
            ->when(! $folder && ! $filtering, fn ($q) => $q->whereNotIn('folder_id', $library->foldersFor('view')))
            ->when($f['q'] ?? null, function ($q, $v) {
                foreach (preg_split('/\s+/', trim($v)) as $word) {
                    $like = '%'.addcslashes($word, '%_\\').'%';
                    $q->where(fn ($w) => collect(['title', 'description', 'tags', 'body', 'hex', 'url'])->each(fn ($c) => $w->orWhere($c, 'like', $like)));
                }
            })
            ->when($f['kind'] ?? null, fn ($q, $v) => $q->where('kind', $v))
            ->when($f['tag'] ?? null, fn ($q, $v) => $q->where('tags', 'like', '%,'.addcslashes(mb_strtolower($v), '%_\\').',%'))
            ->when($show === 'favourites', fn ($q) => $q->whereIn('id', $favourites))->when($show === 'mine', fn ($q) => $q->where(fn ($w) => $w->where('created_by', $user->id)->orWhere('owner_id', $user->id)))->when($show === 'drafts', fn ($q) => $q->where('status', 'draft'))
            ->when($show === 'archived', fn ($q) => $q->where('status', 'archived'), fn ($q) => $q->where('status', '!=', 'archived'))
            ->orderByRaw("case kind when 'color' then 0 when 'file' then 1 else 2 end")->orderBy('title')->paginate(48)->withQueryString();
        $folders = $filtering ? collect() : $library->inside($folder?->id);
        $counts = $seen()->where('status', '!=', 'archived')->selectRaw('folder_id, count(*) as n')->groupBy('folder_id')->pluck('n', 'folder_id');

        return view('admin.knowledge.index', [
            'folder' => $folder, 'trail' => $library->trail($folder), 'folders' => $folders->map(fn ($x) => ['folder' => $x, 'n' => collect($this->below($x->id))->sum(fn ($id) => $counts[$id] ?? 0)]),
            'items' => $items, 'filters' => $f, 'filtering' => $filtering, 'favourites' => $favourites, 'library' => $library,
            'tags' => $seen()->where('status', '!=', 'archived')->whereNotNull('tags')->pluck('tags')->flatMap(fn ($t) => array_filter(explode(',', $t)))->countBy()->sortDesc()->keys()->take(40)->sort()->values(),
            'parents' => $library->paths('edit'),
        ]);
    }

    /** @return array<int, int> this folder and every visible one below it */
    private function below(int $id): array
    {
        $found = [$id];
        foreach ($this->library()->inside($id) as $child) {
            array_push($found, ...$this->below($child->id));
        }

        return $found;
    }

    public function show(int $item)
    {
        $item = $this->find($item)->load(['folder', 'current', 'owner:id,name', 'editor:id,name', 'versions.user:id,name']);
        $may = array_values(array_filter(Library::ACTIONS, fn ($a) => $this->library()->can($a, $item)));

        return view('admin.knowledge.show', [
            'item' => $item, 'trail' => $this->library()->trail($item->folder), 'may' => $may, 'official' => in_array('edit', $this->library()->onItem($item)),
            'favourite' => DB::table('knowledge_favourites')->where(['user_id' => auth()->id(), 'item_id' => $item->id])->exists(),
            'forRoles' => Role::whereIn('id', $item->roles ?? [])->orderBy('name')->pluck('name'),
        ]);
    }

    public function create(Request $request)
    {
        $kind = array_key_exists($request->query('kind'), config('knowledge.kinds')) ? $request->query('kind') : 'page';
        $folders = $this->library()->paths('upload');
        abort_unless($folders, 403);

        return $this->form(new KnowledgeItem(['kind' => $kind, 'folder_id' => isset($folders[$request->integer('folder')]) ? $request->integer('folder') : null]), $folders);
    }

    public function edit(int $item)
    {
        $item = $this->find($item, 'edit');

        return $this->form($item, $this->library()->paths('upload') + [$item->folder_id => $this->library()->folders[$item->folder_id]->name]);
    }

    private function form(KnowledgeItem $item, array $folders)
    {
        return view('admin.knowledge.form', [
            'item' => $item, 'folders' => $folders, 'team' => Access::team(), 'roles' => Role::orderBy('name')->get(['id', 'name']), 'max' => Library::maxMb(),
            'official' => $item->exists ? in_array('edit', $this->library()->onItem($item)) : (bool) $this->library()->foldersFor('edit'),
        ]);
    }

    private function data(Request $request, KnowledgeItem $item): array
    {
        $kind = $item->kind;
        $data = $request->validate([
            'folder_id' => 'required|integer', 'title' => 'required|string|max:255', 'description' => 'nullable|string|max:1000', 'tags' => 'nullable|string|max:400', 'status' => 'nullable|in:draft,official',
            'body' => [in_array($kind, ['page', 'sop', 'code']) ? 'required' : 'exclude', 'string', 'max:200000'],
            'url' => [$kind === 'link' ? 'required' : 'exclude', 'url:http,https', 'max:1000'], 'hex' => [$kind === 'color' ? 'required' : 'exclude', 'regex:/^#[0-9a-f]{6}$/i'],
            'language' => [$kind === 'code' ? 'nullable' : 'exclude', Rule::in(config('knowledge.languages'))],
            'department' => [$kind === 'sop' ? 'nullable' : 'exclude', Rule::in(config('knowledge.departments'))], 'owner_id' => [$kind === 'sop' ? 'nullable' : 'exclude', Rule::in(Access::team()->pluck('id')->push($item->owner_id)->filter())],
            'roles' => [$kind === 'sop' ? 'nullable' : 'exclude', 'array'], 'roles.*' => ['integer', Rule::exists('roles', 'id')],
            'file' => [$kind === 'file' ? ($item->exists ? 'nullable' : 'required') : 'exclude', 'file', 'max:'.Library::maxMb() * 1024, 'extensions:'.config('knowledge.file_types')],
            'note' => 'nullable|string|max:500',
        ], [
            'body.required' => 'Write the text.', 'url.required' => 'Enter the address.', 'url.url' => 'Enter a full address that starts with https://', 'hex.regex' => 'Write the colour like #2c2464.', 'file.required' => 'Choose a file.', 'owner_id.in' => 'Choose someone from the team.',
            'file.max' => 'Files can be up to '.Library::maxMb().' MB.', 'file.uploaded' => 'The upload failed. The file may be larger than the server allows.', 'file.extensions' => 'This type of file is not allowed here.',
        ]);
        foreach (['title', 'description', 'body', 'url', 'note'] as $key) {
            $this->refuseSecret($key, $data[$key] ?? null);
        }
        if (($file = $data['file'] ?? null) && $file->getSize() < 2097152 && preg_match('/^(txt|md|csv|json|svg)$/i', $file->getClientOriginalExtension())) {
            $this->refuseSecret('file', $file->getContent());
        }
        // Moving an entry can open it to other people, so it needs the right to add at the new place
        $folder = (int) $data['folder_id'];
        if ($folder !== (int) $item->folder_id && (! isset($this->library()->folders[$folder]) || ! $this->library()->can('upload', $this->library()->folders[$folder]) || ($item->exists && ! in_array('edit', $this->library()->onItem($item))))) {
            throw ValidationException::withMessages(['folder_id' => 'You cannot put entries into that folder.']);
        }
        $edits = $item->exists ? in_array('edit', $this->library()->onItem($item)) : $this->library()->can('edit', $this->library()->folders[$folder]);
        $data['status'] = $edits ? ($item->status === 'archived' ? 'archived' : $data['status'] ?? $item->status) : 'draft';
        $data['tags'] = Library::tags($data['tags'] ?? null);
        isset($data['hex']) && $data['hex'] = strtolower($data['hex']);
        if ($kind === 'sop') {
            $data['roles'] = array_map('intval', $data['roles'] ?? []) ?: null;
        }

        return $data;
    }

    private function refuseSecret(string $field, ?string $text): void
    {
        if ($found = Library::secretIn($text)) {
            throw ValidationException::withMessages([$field => "This looks like it holds $found. Keep it in a password manager, and write here where to find it."]);
        }
    }

    public function store(Request $request)
    {
        $kind = $request->validate(['kind' => ['required', Rule::in(array_keys(config('knowledge.kinds')))]])['kind'];
        $item = new KnowledgeItem(['kind' => $kind]);
        $data = $this->data($request, $item);
        $item = Library::save($item, array_diff_key($data, ['file' => 1, 'note' => 1]), $data['file'] ?? null, 'First version');

        return redirect()->route('admin.knowledge.show', $item)->with('success', $item->status === 'draft' ? 'Saved as a draft. Someone who may edit this folder can make it official.' : 'Saved.');
    }

    public function update(Request $request, int $item)
    {
        $item = $this->find($item, 'edit');
        if ($request->integer('version') !== $item->version) {
            throw ValidationException::withMessages(['version' => 'Someone saved a newer version while you were writing. Copy your text, open the entry again and add your change there.']);
        }
        $data = $this->data($request, $item);
        Library::save($item, array_diff_key($data, ['file' => 1, 'note' => 1]), $data['file'] ?? null, $data['note'] ?? null);

        return redirect()->route('admin.knowledge.show', $item)->with('success', 'Saved.');
    }

    public function status(Request $request, int $item)
    {
        $item = $this->find($item, 'edit');
        abort_unless(in_array('edit', $this->library()->onItem($item)), 403);
        $to = $request->validate(['to' => ['required', Rule::in(array_keys(config('knowledge.statuses')))]])['to'];
        Library::save($item, ['status' => $to]);

        return back()->with('success', $item->title.' is now: '.strtolower($item->badge[0]).'.');
    }

    public function restore(Request $request, int $item)
    {
        $item = $this->find($item, 'edit');
        $old = $item->versions()->where('version', $request->validate(['version' => 'required|integer'])['version'])->firstOrFail();
        if ($old->version === $item->version) {
            throw new \DomainException('This is the present version already.');
        }
        Library::restore($item, $old);

        return back()->with('success', "Version $old->version is the present one again, as version $item->version.");
    }

    public function favourite(int $item)
    {
        $key = ['user_id' => auth()->id(), 'item_id' => $this->find($item)->id];
        $on = ! DB::table('knowledge_favourites')->where($key)->delete();
        $on && DB::table('knowledge_favourites')->insertOrIgnore($key);

        return request()->expectsJson() ? response()->json(['on' => $on]) : back();
    }

    /** The only way to a stored file. "look" shows it inside the page; everything else is a download. */
    public function file(Request $request, int $item)
    {
        $item = $this->find($item);
        $version = $request->filled('v') ? $item->versions()->where('version', $request->integer('v'))->firstOrFail() : $item->current;
        abort_unless($version?->path && Storage::disk('local')->exists($version->path), 404);
        $headers = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=300'];
        if ($request->boolean('look')) {
            abort_unless($version->previews, 404);

            // An SVG can hold scripts; this keeps them from running when it is opened by itself
            return Storage::disk('local')->response($version->path, $version->file_name, $headers + ['Content-Type' => $version->mime] + ($version->mime === 'application/pdf' ? [] : ['Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox"]));
        }
        abort_unless($this->library()->can('download', $item), 403);
        Audit::record('downloaded', $item, $item->title.', version '.$version->version);

        return Storage::disk('local')->download($version->path, $version->file_name, $headers + ['Content-Type' => 'application/octet-stream']);
    }

    public function destroy(int $item)
    {
        $item = $this->find($item, 'delete');
        if ($item->status !== 'archived') {
            throw new \DomainException('Archive it first. Only archived entries can be deleted.');
        }
        $folder = $item->folder_id;
        $message = Approvals::run('delete', $item, 'Delete Knowledge Base entry '.$item->title);

        return ($item->exists ? back() : redirect()->route('admin.knowledge.index', ['folder' => $folder]))->with('success', $message);
    }

    /* ── Folders ── */

    public function folder(Request $request, ?int $folder = null)
    {
        $super = $request->user()->isSuper();
        $folder = $folder ? $this->folderOr404($folder) : new KnowledgeFolder;
        $data = $request->validate(['name' => 'required|string|max:100', 'description' => 'nullable|string|max:500', 'parent_id' => 'nullable|integer', 'restricted' => 'nullable|boolean']);
        $data['parent_id'] = isset($data['parent_id']) ? (int) $data['parent_id'] : null;
        if (! $super) {
            // Where a folder sits and whether it is closed decide who sees it, so only the Super Admin changes that
            unset($data['restricted']);
            if ($folder->exists) {
                abort_unless($this->library()->can('edit', $folder), 403);
                $data['parent_id'] = $folder->parent_id;
            } else {
                abort_unless($data['parent_id'] && $this->library()->can('edit', $this->folderOr404($data['parent_id'])), 403);
            }
        } else {
            $data['restricted'] = $request->boolean('restricted');
        }
        if ($data['parent_id']) {
            $depth = 1;
            for ($up = $this->library()->folders[$data['parent_id']] ?? null; $up; $up = $this->library()->folders[$up->parent_id] ?? null) {
                if ($up->is($folder) || ++$depth > 8) {
                    throw ValidationException::withMessages(['parent_id' => 'A folder cannot be put there.']);
                }
            }
            if ($depth === 1) {
                throw ValidationException::withMessages(['parent_id' => 'Choose a folder from the list.']);
            }
        }
        if ($this->library()->folders->contains(fn ($x) => $x->parent_id === $data['parent_id'] && $x->isNot($folder) && mb_strtolower($x->name) === mb_strtolower($data['name']))) {
            throw ValidationException::withMessages(['name' => 'There is already a folder with this name here.']);
        }
        $folder->exists || $data['position'] = 100;
        $folder->fill($data)->save();

        return redirect()->route('admin.knowledge.index', ['folder' => $folder->id])->with('success', 'Folder saved.');
    }

    public function dropFolder(int $folder)
    {
        $folder = $this->folderOr404($folder);
        abort_unless($this->library()->can('delete', $folder), 403);
        if ($folder->children()->exists() || $folder->items()->exists()) {
            throw new \DomainException('This folder is not empty. Move or delete what is inside it first, archived entries too.');
        }
        $folder->delete();

        return redirect()->route('admin.knowledge.index', array_filter(['folder' => $folder->parent_id]))->with('success', 'Folder deleted.');
    }

    /* ── Rules: Super Admin only ── */

    public function access(Request $request)
    {
        abort_unless($request->user()->isSuper(), 403);
        [$folder, $item] = $this->place($request);
        $roles = Role::orderByDesc('is_super')->orderBy('name')->get();

        return view('admin.knowledge.access', [
            'folder' => $folder, 'item' => $item, 'roles' => $roles, 'people' => User::where('status', 'active')->orderBy('name')->get(['id', 'name', 'role_id']),
            'rules' => KnowledgeRule::with(['role', 'user'])->where('folder_id', $folder?->id)->where('item_id', $item?->id)->orderBy('user_id')->get(),
            'result' => $roles->mapWithKeys(fn ($r) => [$r->id => ($l = Library::forRole($r, $this->library()->folders)) ? ($item ? $l->onItem($item) : $l->inFolder($folder?->id)) : []]),
            'personal' => KnowledgeRule::with(['user:id,name', 'folder:id,name', 'item:id,title'])->whereNotNull('user_id')->get()->reject(fn ($r) => $r->folder_id === $folder?->id && $r->item_id === $item?->id),
            'paths' => $this->library()->paths('view'), 'trail' => $this->library()->trail($item ? $item->folder : $folder),
        ]);
    }

    /** @return array{0: ?KnowledgeFolder, 1: ?KnowledgeItem} */
    private function place(Request $request): array
    {
        $data = $request->validate(['folder' => 'nullable|integer', 'item' => 'nullable|integer']);

        return [isset($data['folder']) && ! isset($data['item']) ? $this->folderOr404((int) $data['folder']) : null, isset($data['item']) ? KnowledgeItem::findOrFail($data['item']) : null];
    }

    public function rule(Request $request)
    {
        abort_unless($request->user()->isSuper(), 403);
        [$folder, $item] = $this->place($request);
        $data = $request->validate(['who' => ['required', 'regex:/^(role|user):\d+$/'], 'actions' => 'nullable|array', 'actions.*' => Rule::in(Library::ACTIONS)], ['who.required' => 'Choose a role or a person.']);
        [$type, $id] = explode(':', $data['who']);
        $who = $type === 'role' ? Role::find($id) : User::find($id);
        if (! $who || ($who instanceof Role ? $who->is_super : $who->isSuper())) {
            throw ValidationException::withMessages(['who' => 'Choose another role or person. The Super Admin always sees everything.']);
        }
        $actions = array_values(array_intersect(Library::ACTIONS, $data['actions'] ?? []));
        if ($actions && ! in_array('view', $actions)) {
            array_unshift($actions, 'view');
        }
        KnowledgeRule::updateOrCreate(['folder_id' => $folder?->id, 'item_id' => $item?->id, 'role_id' => $type === 'role' ? $who->id : null, 'user_id' => $type === 'user' ? $who->id : null], ['actions' => $actions, 'created_by' => $request->user()->id]);
        $closed = $who instanceof Role ? ! in_array('knowledge.view', $who->permissions ?? []) : ! $who->allowed('knowledge.view');

        return back()->with('success', 'Rule saved for '.$who->name.'.'.($closed && $actions ? ' It works once '.($type === 'role' ? 'this role' : 'their role').' may open the Knowledge Base (Team Access, Roles).' : ''));
    }

    public function dropRule(Request $request, int $rule)
    {
        abort_unless($request->user()->isSuper(), 403);
        KnowledgeRule::findOrFail($rule)->delete();

        return back()->with('success', 'Rule removed.');
    }
}
