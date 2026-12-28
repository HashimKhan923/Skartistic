<?php

use App\Models\{AccessGrant, Approval, AuditLog, Client, Document, File, Project, Role, Setting, Task, User};
use App\Support\{Access, Audit, BusinessEvent};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Http, Route, Storage};

uses(RefreshDatabase::class);

beforeEach(fn () => Http::fake());

function boss(): User
{
    $user = User::factory()->create();
    $user->forceFill(['role_id' => Role::where('is_super', true)->value('id'), 'role' => 'admin'])->save();

    return $user->fresh();
}

function member(array $permissions, array $scopes = []): User
{
    static $n = 0;
    $role = Role::create(['name' => 'Role '.++$n, 'permissions' => $permissions, 'scopes' => $scopes]);
    $user = User::factory()->create();
    $user->forceFill(['role_id' => $role->id, 'role' => 'staff'])->save();

    return $user->fresh();
}

function invoiceFor(?Project $project = null, array $over = []): Document
{
    static $n = 0;

    return Document::create($over + ['type' => 'invoice', 'number' => 'INV-T-'.++$n, 'client_name' => 'Acme', 'status' => 'pending', 'issue_date' => today(), 'currency' => 'PKR',
        'project_id' => $project?->id, 'data' => ['items' => [['name' => 'Site', 'qty' => 1, 'price' => 98765]], 'payment' => 'BANK-SECRET']]);
}

/* ── Who gets in ── */

it('keeps full access for an admin account from before roles existed', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
    foreach (['/admin/dashboard', '/admin/documents/invoice', '/admin/access', '/admin/access/roles/create', '/admin/access/people/create', '/admin/audit-log', '/admin/approvals', '/admin/settings'] as $path) {
        $this->get($path)->assertOk();
    }
});

it('gives every admin route a known permission', function () {
    $map = new ReflectionMethod(Access::class, 'forRoute');
    $open = $unknown = [];
    foreach (Route::getRoutes() as $route) {
        $name = (string) $route->getName();
        if (! str_starts_with($name, 'admin.') || ! in_array('admin', $route->gatherMiddleware()) && ! in_array(App\Http\Middleware\AdminMiddleware::class, Route::gatherRouteMiddleware($route))) {
            continue;
        }
        $needed = $map->invoke(null, $name, ['type' => 'invoice', 'module' => 'clients'], $route->methods()[0]);
        if ($needed === null) {
            $unknown[] = $name;
        } elseif (array_diff($needed, Access::all())) {
            $unknown[] = $name.' => '.implode(',', $needed);
        }
        if ($needed === []) {
            $open[] = $name;
        }
    }
    expect($unknown)->toBe([])->and(count($open))->toBeGreaterThan(5);
});

it('refuses direct addresses outside a role, for pages and scripts', function () {
    $this->actingAs(member(['tasks.view']));
    foreach (['/admin/work/clients', '/admin/documents/invoice', '/admin/access', '/admin/audit-log', '/admin/settings', '/admin/contacts', '/admin/seo', '/admin/blog'] as $path) {
        $this->get($path)->assertForbidden();
    }
    $this->postJson('/admin/work/clients', ['name' => 'X'])->assertForbidden();
    $this->post('/admin/work/tasks', ['title' => 'X', 'status' => 'todo', 'priority' => 'low'])->assertForbidden();
    $this->get('/admin/work/tasks')->assertOk()->assertDontSee('Add task')->assertDontSee('Team Access');
    expect(Client::count() + Task::count())->toBe(0)->and(AuditLog::where('action', 'denied')->count())->toBe(10);
});

it('opens every screen a starter role is offered in the menu', function (string $name) {
    $user = User::factory()->create();
    $user->forceFill(['role_id' => Role::where('name', $name)->value('id'), 'role' => 'staff'])->save();
    invoiceFor(Project::create(['name' => 'P', 'status' => 'active']));
    $html = $this->actingAs($user->fresh())->get('/admin/dashboard')->assertOk()->getContent();
    preg_match_all('~href="([^"]*/admin/[^"#]*)"~', $html, $links);
    foreach (array_unique($links[1]) as $url) {
        expect($this->followingRedirects()->get(html_entity_decode($url))->status())->toBe(200, $url);
    }
})->with(['Super Admin', 'Project Manager', 'Developer', 'UI/UX Designer', 'Video Editor', 'Marketing', 'Finance']);

it('signs out suspended and expired accounts at the next request', function (array $change) {
    $user = member(['tasks.view']);
    $this->actingAs($user)->get('/admin/work/tasks')->assertOk();
    $user->forceFill($change)->save();
    $this->get('/admin/work/tasks')->assertRedirect(route('admin.login'));
    $this->assertGuest();
})->with([[['status' => 'suspended']], [['status' => 'inactive']], [['access_expires_at' => '2020-01-01 00:00:00']]]);

it('refuses to sign in a suspended account', function () {
    $user = member(['tasks.view']);
    $user->forceFill(['status' => 'suspended'])->save();
    $this->post('/admin/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('makes a weak password change before anything else', function () {
    $user = boss();
    $this->post('/admin/login', ['email' => $user->email, 'password' => 'password']);
    $this->get('/admin/dashboard')->assertRedirect(route('admin.password.change'));
    $this->get(route('admin.password.change'))->assertOk()->assertSee('Current password');
    $this->put(route('admin.password.update'), ['current_password' => 'password', 'password' => 'short1', 'password_confirmation' => 'short1'])->assertSessionHasErrors('password');
    $this->put(route('admin.password.update'), ['current_password' => 'password', 'password' => 'longer-pass-77', 'password_confirmation' => 'longer-pass-77'])->assertRedirect(route('admin.dashboard'));
    $this->get('/admin/dashboard')->assertOk();
});

it('adds a person whose password link works once', function () {
    $role = Role::where('name', 'Developer')->first();
    $link = $this->actingAs(boss())->post(route('admin.access.users.store'), ['name' => 'Dev', 'email' => 'dev@example.test', 'role_id' => $role->id])->assertSessionHasNoErrors()->getSession()->get('setup_link');
    $this->post(route('admin.logout'));
    $this->get($link)->assertOk()->assertSee('dev@example.test');
    $post = route('admin.setup.store', basename(parse_url($link, PHP_URL_PATH)));
    $new = ['email' => 'dev@example.test', 'password' => 'first-pass-11', 'password_confirmation' => 'first-pass-11'];
    $this->post($post, $new)->assertRedirect(route('admin.login'));
    $this->post($post, ['password' => 'second-pass-22', 'password_confirmation' => 'second-pass-22'] + $new)->assertSessionHasErrors('email');
    $this->post('/admin/login', ['email' => 'dev@example.test', 'password' => 'first-pass-11'])->assertRedirect();
    $this->assertAuthenticated();
});

/* ── Which records ── */

it('shows only assigned projects, tasks and documents everywhere', function () {
    $user = member(['projects.view', 'projects.edit', 'projects.download', 'tasks.view', 'invoice.view', 'invoice.sensitive'], ['projects' => 'assigned', 'tasks' => 'assigned', 'invoice' => 'assigned']);
    $mine = Project::create(['name' => 'Zebra mine', 'status' => 'active']);
    $other = Project::create(['name' => 'Zebra other', 'status' => 'active']);
    $mine->members()->attach($user);
    $task = Task::create(['title' => 'Zebra hidden task', 'project_id' => $other->id, 'status' => 'todo', 'priority' => 'low']);
    [$seen, $hidden] = [invoiceFor($mine), invoiceFor($other)];

    $this->actingAs($user);
    $this->get('/admin/work/projects')->assertSee('Zebra mine')->assertDontSee('Zebra other');
    $this->get("/admin/work/projects/{$mine->id}/edit")->assertOk();
    $this->get("/admin/work/projects/{$other->id}/edit")->assertNotFound();
    $this->put("/admin/work/projects/{$other->id}", ['name' => 'Taken', 'status' => 'active'])->assertNotFound();
    $this->get("/admin/work/tasks/{$task->id}/edit")->assertNotFound();
    $this->get('/admin/documents/invoice')->assertSee($seen->number)->assertDontSee($hidden->number);
    $this->get("/admin/documents/invoice/{$hidden->id}/edit")->assertNotFound();
    $found = $this->getJson('/admin/search?q=Zebra')->assertOk()->getContent();
    expect($found)->toContain('Zebra mine')->not->toContain('Zebra other')->not->toContain('hidden task');
    expect($this->getJson('/admin/dashboard/data')->assertOk()->getContent())->not->toContain('Zebra other')->not->toContain('hidden task');

    // Sharing one record, for a while
    AccessGrant::create(['user_id' => $user->id, 'subject_type' => 'project', 'subject_id' => $other->id, 'expires_at' => now()->addHour()]);
    $this->actingAs($user->fresh())->get("/admin/work/projects/{$other->id}/edit")->assertOk();
    $this->travel(2)->hours();
    $this->actingAs($user->fresh())->get("/admin/work/projects/{$other->id}/edit")->assertNotFound();
});

it('hides client contact details and keeps them on save', function () {
    $client = Client::create(['name' => 'Acme', 'email' => 'secret@acme.test', 'phone' => '0300-777', 'notes' => 'private note']);
    $this->actingAs(member(['clients.view', 'clients.edit', 'clients.create', 'invoice.view', 'invoice.create']));
    $this->get('/admin/work/clients')->assertSee('Acme')->assertDontSee('secret@acme.test');
    $this->get("/admin/work/clients/{$client->id}/edit")->assertOk()->assertDontSee('secret@acme.test')->assertDontSee('private note');
    $this->put("/admin/work/clients/{$client->id}", ['name' => 'Acme Ltd', 'email' => 'changed@x.test', 'phone' => ''])->assertRedirect();
    expect($client->fresh())->name->toBe('Acme Ltd')->email->toBe('secret@acme.test')->phone->toBe('0300-777');
    expect($this->postJson('/admin/work/clients', ['name' => 'Other', 'email' => 'secret@acme.test'])->assertStatus(409)->getContent())->not->toContain('0300-777');

    $doc = invoiceFor();
    $this->get('/admin/documents/invoice')->assertOk()->assertSee($doc->number)->assertDontSee('98,765')->assertDontSee('BANK-SECRET');
    $this->get("/admin/documents/invoice/{$doc->id}/edit")->assertForbidden();
});

it('keeps files private to people who can open the record', function () {
    Storage::fake('local');
    $client = Client::create(['name' => 'Acme']);
    $this->actingAs(boss())->post(route('admin.files.store', ['client', $client->id]), ['file' => UploadedFile::fake()->create('contract.pdf', 20, 'application/pdf'), 'category' => 'contract'])->assertSessionHasNoErrors();
    $this->post(route('admin.files.store', ['client', $client->id]), ['file' => UploadedFile::fake()->create('shell.php', 1), 'category' => 'other'])->assertSessionHasErrors('file');
    $file = File::firstOrFail();
    Storage::disk('local')->assertExists($file->path);
    $this->get("/admin/work/clients/{$client->id}/edit")->assertSee('contract.pdf');
    $this->get(route('admin.files.download', $file))->assertOk()->assertDownload('contract.pdf');
    $this->actingAs(member(['clients.view']))->get(route('admin.files.download', $file))->assertForbidden();
    $this->actingAs(member(['projects.view', 'projects.download']))->get(route('admin.files.download', $file))->assertNotFound();
    $this->post(route('admin.logout'));
    $this->get(route('admin.files.download', $file))->assertRedirect(route('admin.login'));
    expect(AuditLog::where('action', 'downloaded')->count())->toBe(1);
    $client->delete();
    Storage::disk('local')->assertMissing($file->path);
});

/* ── Nobody can raise their own access ── */

it('stops people giving themselves or others more than they have', function () {
    $lead = member(['access.view', 'access.create', 'access.edit', 'access.settings', 'tasks.view'], ['tasks' => 'assigned']);
    $wider = Role::create(['name' => 'Wider', 'permissions' => ['invoice.view'], 'scopes' => []]);
    $allTasks = Role::create(['name' => 'All tasks', 'permissions' => ['tasks.view'], 'scopes' => ['tasks' => 'all']]);
    $fine = Role::create(['name' => 'Fine', 'permissions' => ['tasks.view'], 'scopes' => ['tasks' => 'assigned']]);
    $super = boss();
    $this->actingAs($lead);
    $this->put(route('admin.access.users.role', $lead), ['role_id' => $fine->id])->assertForbidden();
    $this->post(route('admin.access.users.grant', $lead), ['kind' => 'ability', 'ability' => 'tasks.view'])->assertForbidden();
    foreach (['link', 'grant'] as $act) {
        $this->post(route("admin.access.users.$act", $super))->assertForbidden();
    }
    foreach ([$wider, $allTasks, $super->accessRole] as $role) {
        $this->post(route('admin.access.users.store'), ['name' => 'N', 'email' => 'n@example.test', 'role_id' => $role->id])->assertSessionHasErrors('role_id');
    }
    $this->put(route('admin.access.roles.update', $lead->accessRole), ['name' => 'Mine', 'permissions' => ['tasks.view']])->assertForbidden();
    $this->put(route('admin.access.roles.update', $super->accessRole), ['name' => 'X', 'permissions' => []])->assertForbidden();
    $this->post(route('admin.access.roles.store'), ['name' => 'Sneaky', 'permissions' => ['invoice.view']])->assertSessionHasErrors();
    $this->post(route('admin.access.roles.store'), ['name' => 'Sneaky', 'permissions' => ['tasks.view'], 'scopes' => ['tasks' => 'all']])->assertSessionHasErrors('scopes');
    $this->put(route('admin.profile.update'), ['name' => 'Lead', 'email' => $lead->email, 'role' => 'admin', 'role_id' => $super->role_id, 'status' => 'active']);
    expect($lead->fresh()->isSuper())->toBeFalse()->and(User::where('email', 'n@example.test')->exists())->toBeFalse()->and(Role::where('name', 'Sneaky')->exists())->toBeFalse();
});

it('always keeps one active Super Admin', function () {
    [$a, $b] = [boss(), boss()];
    $dev = Role::where('name', 'Developer')->value('id');
    $this->actingAs($a)->patch(route('admin.access.users.status', $b), ['status' => 'suspended'])->assertSessionHasNoErrors();
    expect($b->fresh()->isActive())->toBeFalse();
    $b->fresh()->forceFill(['status' => 'active'])->save();
    $this->actingAs($b->fresh());
    $a->forceFill(['access_expires_at' => now()->addMinute()])->save();
    $this->put(route('admin.access.users.role', $a), ['role_id' => $dev])->assertSessionHasNoErrors();
    expect($a->fresh()->isSuper())->toBeFalse()->and(App\Support\Approvals::otherSupers($b))->toBe(0);
});

/* ── Approvals ── */

it('deletes only after a second person approves, and only once', function () {
    $client = Client::create(['name' => 'Acme']);
    $asker = member(['clients.view', 'clients.delete']);
    $this->actingAs($asker)->delete("/admin/work/clients/{$client->id}")->assertRedirect();
    $this->delete("/admin/work/clients/{$client->id}");
    expect(Approval::count())->toBe(1)->and($client->fresh())->not->toBeNull();
    $request = Approval::first();
    $this->get(route('admin.approvals.show', $request))->assertOk()->assertDontSee('Approve and do it now');
    $this->post(route('admin.approvals.decide', $request->id), ['decision' => 'approve'])->assertForbidden();

    $this->actingAs(member(['clients.view', 'approvals.approve']))->post(route('admin.approvals.decide', $request->id), ['decision' => 'approve'])->assertForbidden();
    $this->actingAs($stranger = member(['tasks.view']))->get(route('admin.approvals.show', $request))->assertNotFound();

    $this->actingAs(boss());
    $this->get(route('admin.approvals.show', $request))->assertOk()->assertSee('Approve and do it now');
    $this->post(route('admin.approvals.decide', $request->id), ['decision' => 'reject'])->assertSessionHasErrors('comment');
    $this->post(route('admin.approvals.decide', $request->id), ['decision' => 'approve', 'comment' => 'Fine'])->assertSessionHasNoErrors();
    expect($client->fresh())->toBeNull()->and($request->fresh()->status)->toBe('approved');
    $this->post(route('admin.approvals.decide', $request->id), ['decision' => 'approve'])->assertStatus(409);
    $this->get(route('admin.approvals.show', $request))->assertOk()->assertSee('Fine');
    $this->get(route('admin.approvals.index', ['status' => 'all']))->assertOk()->assertSee('Delete client Acme');
});

it('holds role changes and extra access until approved', function () {
    $lead = member(['access.view', 'access.edit', 'access.settings', 'tasks.view', 'tasks.edit', 'projects.view']);
    $person = member(['tasks.view']);
    $target = Role::create(['name' => 'Editor', 'permissions' => ['tasks.view'], 'scopes' => []]);
    $project = Project::create(['name' => 'P', 'status' => 'active']);
    $this->actingAs($lead);
    $this->put(route('admin.access.users.role', $person), ['role_id' => $target->id])->assertSessionHasNoErrors();
    $this->put(route('admin.access.roles.update', $target), ['name' => 'Editor', 'permissions' => ['tasks.edit']])->assertSessionHasNoErrors();
    $this->post(route('admin.access.users.grant', $person), ['kind' => 'record', 'record' => 'project:'.$project->id, 'expires_at' => now()->addDay()->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
    expect(Approval::pluck('action')->sort()->values()->all())->toBe(['grant', 'role', 'user'])->and(AccessGrant::count())->toBe(0)->and($target->fresh()->permissions)->toBe(['tasks.view']);
    $this->actingAs(boss());
    foreach (Approval::all() as $a) {
        $this->get(route('admin.approvals.show', $a))->assertOk();
        $this->post(route('admin.approvals.decide', $a->id), ['decision' => 'approve']);
        expect($a->fresh()->status)->toBe('approved');
    }
    $this->get(route('admin.access.users.show', $person))->assertOk()->assertSee('Project: P');
    expect($person->fresh())->role_id->toBe($target->id)->and($person->fresh()->allowed('tasks.edit'))->toBeTrue();
    $grant = AccessGrant::first();
    $this->delete(route('admin.access.users.revoke', [$person, $grant]))->assertRedirect();
    expect($grant->fresh()->state)->toBe('Revoked');
});

/* ── Audit log ── */

it('records who changed what, without secrets, and shows tampering', function () {
    $this->actingAs($user = boss());
    $client = Client::create(['name' => 'Before']);
    $client->update(['name' => 'After']);
    $log = AuditLog::where('action', 'updated')->where('subject_type', 'client')->firstOrFail();
    expect($log)->user_id->toBe($user->id)->old_values->toBe(['name' => 'Before'])->new_values->toBe(['name' => 'After'])->is_intact->toBeTrue();
    $user->update(['password' => 'something-new-1']);
    Setting::set('smtp_password', 'hunter2-hunter2');
    expect(AuditLog::all()->toJson())->not->toContain('hunter2')->not->toContain('$2y$');
    expect(fn () => $log->update(['action' => 'x']))->toThrow(LogicException::class)->and(fn () => $log->delete())->toThrow(LogicException::class);

    $this->get(route('admin.audit.index'))->assertOk()->assertSee('Before')->assertDontSee('Altered in database');
    DB::table('audit_logs')->where('id', $log->id)->update(['user_name' => 'Someone else']);
    $this->get(route('admin.audit.index'))->assertSee('Altered in database');
    $csv = $this->get(route('admin.audit.export', ['action' => 'updated']))->assertOk()->streamedContent();
    expect($csv)->toContain('After')->toContain('NO');

    $this->actingAs(member(['audit.view']))->get(route('admin.audit.index'))->assertOk()->assertDontSee('<s>Before</s>', false);
    $this->get(route('admin.audit.export'))->assertForbidden();
});

/* ── Linked records and quick-create ── */

it('adds a client from another screen and spots a repeat', function () {
    $this->actingAs(boss());
    $id = $this->postJson('/admin/work/clients', ['name' => 'Acme', 'email' => 'a@acme.test'])->assertCreated()->json('client.id');
    $this->postJson('/admin/work/clients', ['name' => 'Acme'])->assertStatus(409);
    $this->postJson('/admin/work/clients', ['name' => 'Different', 'email' => 'a@acme.test'])->assertStatus(409)->assertJsonPath('existing.id', $id);
    $this->postJson('/admin/work/clients', ['name' => 'Different', 'email' => 'a@acme.test', 'keep_both' => 1])->assertCreated();
    $this->post('/admin/work/clients', ['name' => 'Third', 'email' => 'a@acme.test'])->assertSessionHasErrors('name');
    $this->followingRedirects()->from('/admin/work/clients/create')->post('/admin/work/clients', ['name' => 'Third', 'email' => 'a@acme.test'])->assertSee('Add it anyway');
    $this->get('/admin/documents/invoice/create')->assertOk()->assertSee('quick-client');
});

it('links a document to its project and that project\'s client', function () {
    $this->actingAs(boss());
    [$a, $b] = [Client::create(['name' => 'A']), Client::create(['name' => 'B'])];
    $project = Project::create(['name' => 'Site', 'client_id' => $a->id, 'status' => 'active']);
    $send = fn (array $x) => $this->postJson('/admin/documents/invoice', $x + ['number' => 'INV-L-'.uniqid(), 'client_name' => 'A', 'status' => 'draft', 'issue_date' => '2026-01-01', 'currency' => 'PKR', 'data' => ['items' => []]]);
    $send(['project_id' => $project->id])->assertOk();
    expect(Document::first()->client_id)->toBe($a->id);
    $send(['project_id' => $project->id, 'client_id' => $b->id])->assertStatus(422);
    $this->postJson('/admin/documents/invoice/'.Document::first()->id.'/exported', ['format' => 'pdf'])->assertOk();
    $this->get("/admin/work/projects/{$project->id}/edit")->assertOk()->assertSee('INV-L-');
    $this->get("/admin/work/clients/{$a->id}/edit")->assertOk()->assertSee('INV-L-')->assertSee('Site');
});

it('assigns a team to a project and work to a person', function () {
    $this->actingAs(boss());
    $dev = member(['projects.view', 'tasks.view'], ['projects' => 'assigned', 'tasks' => 'assigned']);
    $project = Project::create(['name' => 'Site', 'status' => 'active']);
    $this->put("/admin/work/projects/{$project->id}", ['name' => 'Site', 'status' => 'active', 'team_shown' => 1, 'members' => [$dev->id]])->assertSessionHasNoErrors();
    $this->post('/admin/work/tasks', ['title' => 'Zebra work', 'status' => 'todo', 'priority' => 'low', 'assigned_to' => $dev->id])->assertSessionHasNoErrors();
    $this->get("/admin/work/projects/{$project->id}/edit")->assertOk()->assertSee($dev->name);
    $this->get('/admin/work/tasks?mine=1')->assertOk()->assertDontSee('Zebra work');
    $this->actingAs($dev);
    $this->get('/admin/work/tasks?mine=1')->assertSee('Zebra work');
    $this->get("/admin/work/projects/{$project->id}/edit")->assertOk()->assertDontSee('Save changes');
});

it('runs one business event only once', function () {
    $runs = 0;
    foreach ([1, 2] as $_) {
        BusinessEvent::once('test:1', function () use (&$runs) { $runs++; });
    }
    expect($runs)->toBe(1);
});
