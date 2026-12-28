<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccessGrant;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Document;
use App\Models\Presence;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\TeamMember;
use App\Models\User;
use App\Support\Access;
use App\Support\Approvals;
use App\Support\Audit;
use App\Support\Presences;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Accounts, roles and extra access. Nobody can hand out more than they hold themselves. */
class AccessController extends Controller
{
    /** Records that can be shared one by one: section and the column with its name */
    private const SHARED = ['client' => [Client::class, 'clients', 'name'], 'project' => [Project::class, 'projects', 'name'], 'contract' => [Contract::class, 'contracts', 'title'], 'task' => [Task::class, 'tasks', 'title'], 'document' => [Document::class, null, 'number']];

    public function index()
    {
        return view('admin.access.index', [
            'users'   => User::with('accessRole')->orderByRaw("status = 'active' desc")->orderBy('name')->paginate(30),
            'roles'   => Role::withCount('users')->orderByDesc('is_super')->orderBy('name')->get(),
            'signedIn' => $this->sessions()->groupBy('user_id')->map->count(),
        ]);
    }

    public function create()
    {
        return view('admin.access.create', ['roles' => $this->rolesFor(auth()->user()), 'profiles' => $this->profiles()]);
    }

    public function store(Request $request)
    {
        $actor = $request->user();
        $data = $request->validate($this->rules() + ['role_id' => ['required', Rule::in($this->rolesFor($actor)->pluck('id'))]], ['role_id.in' => 'You can only give a role that has no more access than your own.']);
        $role = Role::findOrFail($data['role_id']);

        $user = DB::transaction(function () use ($data, $role) {
            $user = (new User)->forceFill([
                'name' => $data['name'], 'email' => $data['email'], 'designation' => $data['designation'] ?? null, 'access_expires_at' => $data['access_expires_at'] ?? null,
                'password' => Str::password(40), 'status' => 'active', 'role_id' => $role->id, 'role' => $role->is_super ? 'admin' : 'staff',
            ]);
            $user->save();
            $this->linkProfile($user, $data['team_member_id'] ?? null);

            return $user;
        });

        return redirect()->route('admin.access.users.show', $user)->with('success', $user->name.' was added.')->with('setup_link', $this->setupLink($user));
    }

    public function show(User $user)
    {
        $actor = auth()->user();
        $records = collect(self::SHARED)->except('document')
            ->flatMap(fn ($m, $type) => $m[0]::visibleTo($actor, $m[1])->when($type === 'task', fn ($q) => $q->where('status', '!=', 'done'))->orderBy($m[2])->limit(500)->get(['id', $m[2]])->map(fn ($r) => ['value' => "$type:$r->id", 'label' => ucfirst($type).': '.$r->{$m[2]}]))
            ->concat(Document::visibleInAnyType($actor)->latest('id')->limit(300)->get(['id', 'type', 'number', 'client_name'])->map(fn ($d) => ['value' => "document:$d->id", 'label' => trim("$d->number $d->client_name")]));

        return view('admin.access.show', [
            'person'    => $user->load('accessRole'),
            'manage'    => $actor->allowed('access.edit') && $actor->canManage($user),
            'roles'     => $this->rolesFor($actor),
            'profiles'  => $this->profiles($user),
            'grants'    => $user->grants()->with(['granter', 'subject'])->latest('id')->get(),
            'abilities' => $actor->isSuper() ? Access::all() : $actor->abilities(),
            'records'   => $records,
            'sessions'  => $this->sessions()->where('user_id', $user->id)->map(function ($s) {
                $s->key = Presences::key($s->id);
                $s->since = Presence::where('session', $s->key)->value('signed_in_at');

                return $s;
            })->values(),
            'history'   => AuditLog::where(fn ($q) => $q->where('user_id', $user->id)->orWhere(fn ($s) => $s->where('subject_type', 'user')->where('subject_id', $user->id)))
                ->whereIn('action', ['login', 'logout', 'login_failed', 'login_blocked', 'password_changed', 'access_ended', 'sessions_ended', 'setup_link', 'denied'])->latest('id')->limit(15)->get(),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $this->guard($user);
        $data = $request->validate($this->rules($user));
        DB::transaction(function () use ($user, $data) {
            $user->forceFill(['name' => $data['name'], 'email' => $data['email'], 'designation' => $data['designation'] ?? null, 'access_expires_at' => $data['access_expires_at'] ?? null]);
            $this->keepOneSuper($user);
            $user->save();
            $this->linkProfile($user, $data['team_member_id'] ?? null);
        });

        return back()->with('success', 'Account saved.');
    }

    public function role(Request $request, User $user)
    {
        $this->guard($user);
        $data = $request->validate(['role_id' => ['required', Rule::in($this->rolesFor($request->user())->pluck('id'))], 'reason' => 'nullable|string|max:500']);
        $role = Role::findOrFail($data['role_id']);
        if ($user->role_id === $role->id) {
            return back()->with('success', $user->name.' already has this role.');
        }
        try {
            $message = Approvals::run('user', $user, 'Role of '.$user->name.' to '.$role->name, ['role_id' => $role->id], $data['reason'] ?? null);
        } catch (\DomainException $e) {
            return back()->withErrors(['role_id' => $e->getMessage()]);
        }

        return back()->with('success', $message);
    }

    public function status(Request $request, User $user)
    {
        $this->guard($user);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(User::STATUSES))]]);
        $user->forceFill($data);
        $this->keepOneSuper($user);
        $user->save();
        if ($data['status'] !== 'active') {
            Access::endSessions($user);
        }

        return back()->with('success', $user->name.' is now '.strtolower(User::STATUSES[$data['status']]).'.'.($data['status'] !== 'active' ? ' They were signed out. Their work and history are kept.' : ''));
    }

    public function link(User $user)
    {
        $this->guard($user);

        return back()->with('setup_link', $this->setupLink($user));
    }

    public function endSessions(User $user)
    {
        $this->guard($user);
        Access::endSessions($user);
        Audit::record('sessions_ended', $user);

        return back()->with('success', $user->name.' was signed out on every device.');
    }

    public function endSession(User $user, string $session)
    {
        $this->guard($user);
        Access::endSession($user, $session);
        Audit::record('sessions_ended', $user, $user->name.', one device');

        return back()->with('success', $user->name.' was signed out on that device.');
    }

    public function grant(Request $request, User $user)
    {
        $this->guard($user);
        $actor = $request->user();
        $data = $request->validate([
            'kind'       => 'required|in:ability,record',
            'ability'    => ['nullable', 'required_if:kind,ability', Rule::in($actor->isSuper() ? Access::all() : $actor->abilities())],
            'record'     => ['nullable', 'required_if:kind,record', 'regex:/^('.implode('|', array_keys(self::SHARED)).'):\d+$/'],
            'expires_at' => 'nullable|date|after:now',
            'reason'     => 'nullable|string|max:255',
        ], ['ability.in' => 'You can only give access that you have yourself.', 'ability.required_if' => 'Choose what they may do.', 'record.required_if' => 'Choose a record.']);

        $payload = ['ability' => null, 'subject_type' => null, 'subject_id' => null, 'expires_at' => ! empty($data['expires_at']) ? now()->parse($data['expires_at'])->toDateTimeString() : null, 'reason' => $data['reason'] ?? null];
        if ($data['kind'] === 'ability') {
            $payload['ability'] = $data['ability'];
        } else {
            [$type, $id] = explode(':', $data['record']);
            $record = self::SHARED[$type][0]::find($id);
            if (! $record?->isVisibleTo($actor)) {
                throw ValidationException::withMessages(['record' => 'Choose a record from the list.']);
            }
            [$payload['subject_type'], $payload['subject_id']] = [$type, (int) $id];
        }
        $label = (new AccessGrant)->forceFill($payload)->label;

        return back()->with('success', Approvals::run('grant', $user, 'Access for '.$user->name.' ('.$label.')', $payload, $payload['reason']));
    }

    public function revoke(User $user, AccessGrant $grant)
    {
        abort_unless($grant->user_id === $user->id, 404);
        $this->guard($user);
        $grant->update(['revoked_at' => $grant->revoked_at ?? now(), 'revoked_by' => $grant->revoked_by ?? auth()->id()]);

        return back()->with('success', 'Access removed.');
    }

    /* ── Roles ── */

    public function editRole(?Role $role = null)
    {
        $role ??= new Role(['permissions' => [], 'scopes' => []]);
        $actor = auth()->user();

        return view('admin.access.role', ['role' => $role, 'own' => $actor->isSuper() ? Access::all() : $actor->abilities(), 'locked' => $role->exists && ! $this->mayEditRole($role)]);
    }

    public function storeRole(Request $request)
    {
        $data = $this->roleData($request);
        $role = Role::create($data);

        return redirect()->route('admin.access.users.index')->with('success', $role->name.' was added.');
    }

    public function updateRole(Request $request, Role $role)
    {
        abort_unless($this->mayEditRole($role), 403);
        $data = $this->roleData($request, $role);
        $message = Approvals::run('role', $role, 'Permissions of '.$role->name, $data, $request->input('reason'));

        return redirect()->route('admin.access.users.index')->with('success', $message);
    }

    public function destroyRole(Role $role)
    {
        abort_unless($this->mayEditRole($role), 403);
        if ($role->users()->exists()) {
            return back()->with('error', 'Give the people with this role another one first.');
        }
        $role->delete();

        return redirect()->route('admin.access.users.index')->with('success', $role->name.' was deleted.');
    }

    private function mayEditRole(Role $role): bool
    {
        $actor = auth()->user();

        return ! $role->is_super && ($actor->isSuper() || ($role->id !== $actor->role_id && $actor->covers($role->permissions, $role->scopes)));
    }

    private function roleData(Request $request, ?Role $role = null): array
    {
        $actor = $request->user();
        $data = $request->validate([
            'name'          => ['required', 'string', 'max:80', Rule::unique('roles')->ignore($role)],
            'description'   => 'nullable|string|max:255',
            'permissions'   => 'nullable|array',
            'permissions.*' => [Rule::in($actor->isSuper() ? Access::all() : $actor->abilities())],
            'scopes'        => 'nullable|array',
            'scopes.*'      => 'in:all,assigned',
            'reason'        => 'nullable|string|max:500',
        ], ['permissions.*.in' => 'You can only give access that you have yourself.']);
        $permissions = $data['permissions'] ?? [];
        // Every other action needs to see the section first
        foreach ($permissions as $ability) {
            [$section, $action] = explode('.', $ability);
            if ($action !== 'view' && in_array('view', config("access.sections.$section.actions"))) {
                $permissions[] = "$section.view";
            }
        }
        $permissions = array_values(array_unique($permissions));
        if (! $actor->isSuper() && array_diff($permissions, $actor->abilities())) {
            throw ValidationException::withMessages(['permissions' => 'You can only give access that you have yourself.']);
        }
        $scopes = array_intersect_key($data['scopes'] ?? [], array_filter(config('access.sections'), fn ($s) => ! empty($s['scoped'])));
        foreach ($scopes as $section => $scope) {
            if ($scope === 'all' && $actor->scopeOf($section) !== 'all' && in_array("$section.view", $permissions)) {
                throw ValidationException::withMessages(['scopes' => 'You only see assigned '.strtolower(config("access.sections.$section.label")).', so this role cannot see all of them.']);
            }
        }

        return ['name' => $data['name'], 'description' => $data['description'] ?? null, 'permissions' => $permissions, 'scopes' => $scopes];
    }

    /* ── Helpers ── */

    private function guard(User $user): void
    {
        abort_unless(auth()->user()->canManage($user), 403);
    }

    private function rolesFor(User $actor)
    {
        return Role::orderByDesc('is_super')->orderBy('name')->get()->filter(fn (Role $role) => $actor->isSuper() || (! $role->is_super && $actor->covers($role->permissions, $role->scopes)))->values();
    }

    private function keepOneSuper(User $user): void
    {
        if ($user->isSuper() && ! $user->isActive() && Approvals::otherSupers($user) === 0) {
            throw ValidationException::withMessages(['status' => 'At least one active Super Admin is needed.']);
        }
    }

    private function rules(?User $user = null): array
    {
        return [
            'name' => 'required|string|max:120', 'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)], 'designation' => 'nullable|string|max:120',
            'access_expires_at' => 'nullable|date', 'team_member_id' => ['nullable', Rule::in($this->profiles($user)->pluck('id'))],
        ];
    }

    /** Website team profiles that are not linked to another account. */
    private function profiles(?User $user = null)
    {
        return TeamMember::where(fn ($q) => $q->whereNull('user_id')->when($user, fn ($w) => $w->orWhere('user_id', $user->id)))->orderBy('name')->get(['id', 'name', 'position', 'user_id']);
    }

    private function linkProfile(User $user, ?int $profile): void
    {
        TeamMember::where('user_id', $user->id)->when($profile, fn ($q) => $q->whereKeyNot($profile))->get()->each->update(['user_id' => null]);
        if ($profile) {
            TeamMember::findOrFail($profile)->update(['user_id' => $user->id]);
        }
    }

    private function setupLink(User $user): string
    {
        Audit::record('setup_link', $user);

        return route('admin.setup', ['token' => Password::createToken($user), 'email' => $user->email]);
    }

    private function sessions()
    {
        if (config('session.driver') !== 'database') {
            return collect();
        }

        return DB::table(config('session.table', 'sessions'))->whereNotNull('user_id')->where('last_activity', '>', now()->subMinutes((int) config('session.lifetime'))->timestamp)
            ->orderByDesc('last_activity')->get(['id', 'user_id', 'ip_address', 'user_agent', 'last_activity']);
    }
}
