<?php

use App\Models\{Approval, AuditLog, Backup, BackupPlan, BackupRestore, Bug, Client, Contract, Deployment, Presence, Project, Release, Role, Setting, Task, User};
use App\Support\{Dump, Presences, Vault};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Cache, DB, File, Http, Storage};

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake();
    $this->box = sys_get_temp_dir().DIRECTORY_SEPARATOR.'vault-'.bin2hex(random_bytes(6));
    config(['ops.backup_path' => $this->box]);
});

afterEach(fn () => File::deleteDirectory($this->box));

const CHROME = ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36'];
const PHONE = ['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1'];

function bugIn(?Project $project = null, array $over = []): Bug
{
    $bug = new Bug($over + ['title' => 'Checkout button does nothing', 'project_id' => $project?->id, 'reported_on' => today()]);
    $bug->reporter_id = $over['reporter_id'] ?? null;
    $bug->save();

    return $bug->fresh();
}

function readyRelease(Project $project, string $version = '1.4.0'): Release
{
    $r = Release::create(['project_id' => $project->id, 'version' => $version]);
    $r->forceFill(['status' => 'ready'])->save();

    return $r->fresh();
}

function plan(string $kind): BackupPlan
{
    return BackupPlan::where('kind', $kind)->first();
}

function bell($test, User $user): array
{
    return collect($test->actingAs($user)->getJson('/admin/notifications')->assertOk()->json('items'))->map(fn ($i) => $i['title'].' | '.$i['sub'])->all();
}

/* ── Live activity ── */

it('shows who is online, away and offline, from the server\'s clock', function () {
    $boss = boss();
    $dev = member([]);
    $dev->update(['name' => 'Dana Dev']);
    $this->actingAs($dev)->withHeaders(CHROME)->postJson('/admin/pulse', ['path' => '/admin/dashboard', 'active' => true])->assertOk();
    $person = fn () => collect($this->actingAs($boss)->getJson('/admin/live-activity/data')->assertOk()->json('people'))->firstWhere('name', 'Dana Dev');
    expect($person())->toMatchArray(['state' => 'online', 'section' => 'Dashboard'])->and($person()['sessions'][0]['on'])->toBe('Chrome on Windows');

    // The page stays open but nobody uses it
    Presence::where('user_id', $dev->id)->update(['active_at' => now()->subMinutes(6), 'seen_at' => now()]);
    expect($person()['state'])->toBe('away');

    // The computer sleeps or the connection is lost: no more reports arrive
    Presence::where('user_id', $dev->id)->update(['seen_at' => now()->subSeconds(120)]);
    expect($person()['state'])->toBe('offline')->and($person()['last'])->not->toBeNull();

    // It comes back
    Presence::where('user_id', $dev->id)->update(['seen_at' => now(), 'active_at' => now()]);
    expect($person()['state'])->toBe('online');
});

it('counts a person once with two devices, and names the section but never the record', function () {
    $boss = boss();
    $client = Client::create(['name' => 'Secret Client Ltd']);
    foreach ([[CHROME, 'a', '/admin/work/clients/'.$client->id.'/edit'], [PHONE, 'b', '/admin/bugs']] as [$agent, $key, $path]) {
        $this->actingAs($boss)->withHeaders($agent)->postJson('/admin/pulse', ['path' => $path, 'active' => true])->assertOk();
        Presence::latest('id')->first()->update(['session' => str_repeat($key, 16)]);
    }
    $data = $this->getJson('/admin/live-activity/data')->json();
    expect($data['counts']['online'])->toBe(1)->and($data['sessions'])->toBe(2)->and(collect($data['people'])->firstWhere('id', $boss->id)['sessions'])->toHaveCount(2);
    expect(Presence::pluck('section')->all())->toBe(['Clients', 'Bugs and issues'])->and(json_encode($data['people']))->not->toContain('Secret Client');
});

it('does not let a background tab look active', function () {
    $this->actingAs($boss = boss())->postJson('/admin/pulse', ['path' => '/admin/bugs', 'active' => true]);
    Presence::query()->update(['active_at' => now()->subMinutes(10)]);
    $this->postJson('/admin/pulse', ['path' => '/admin/settings', 'active' => false])->assertOk();
    expect(Presence::first())->state->toBe('away')->section->toBe('Bugs and issues');
});

it('keeps live activity for people who may see it', function () {
    $this->actingAs(member(['projects.view']))->get('/admin/live-activity')->assertForbidden();
    $this->getJson('/admin/live-activity/data')->assertForbidden();
    // Everyone reports, also without that right
    $this->postJson('/admin/pulse', ['path' => '/admin/dashboard', 'active' => true])->assertOk();
    $who = member(['monitoring.view']);
    AuditLog::query()->delete();
    $this->actingAs(boss());
    Client::create(['name' => 'Hidden Name']);
    $body = $this->actingAs($who)->getJson('/admin/live-activity/data')->assertOk()->getContent();
    expect($body)->toContain('Created client')->not->toContain('Hidden Name');
    $this->get('/admin/live-activity')->assertOk()->assertSee('Who has this dashboard open');
    auth()->logout();
    $this->postJson('/admin/pulse', ['path' => '/admin', 'active' => true])->assertUnauthorized();
});

it('signs one device out, or all of them when access stops', function () {
    $boss = boss();
    $dev = member(['tasks.view']);
    foreach (['one', 'two'] as $s) {
        DB::table('sessions')->insert(['id' => $s, 'user_id' => $dev->id, 'ip_address' => '1.1.1.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);
        Presence::create(['user_id' => $dev->id, 'session' => Presences::key($s), 'browser' => 'Chrome', 'device' => 'Windows', 'signed_in_at' => now(), 'seen_at' => now(), 'active_at' => now()]);
    }
    config(['session.driver' => 'database']);
    $this->actingAs($boss)->delete('/admin/access/people/'.$dev->id.'/sessions/'.Presences::key('one'))->assertRedirect();
    expect(DB::table('sessions')->where('user_id', $dev->id)->pluck('id')->all())->toBe(['two'])->and(Presence::live()->where('user_id', $dev->id)->count())->toBe(1);
    App\Support\Access::endSessions($dev);
    expect(Presence::live()->where('user_id', $dev->id)->count())->toBe(0);
    $this->actingAs(member(['access.view']))->delete('/admin/access/people/'.$dev->id.'/sessions/'.Presences::key('two'))->assertForbidden();
});

it('opens a single contract or task to one person until it ends', function () {
    $boss = boss();
    $dev = member(['contracts.view', 'tasks.view'], ['contracts' => 'assigned', 'tasks' => 'assigned']);
    $task = Task::create(['title' => 'Private task']);
    $client = Client::create(['name' => 'Acme']);
    $contract = Contract::forceCreate(['title' => 'Care plan', 'client_id' => $client->id, 'amount' => 1000, 'start_date' => today(), 'bill_from' => today(), 'every' => 1, 'unit' => 'month']);
    expect($task->isVisibleTo($dev))->toBeFalse()->and($contract->isVisibleTo($dev))->toBeFalse();
    foreach (["task:$task->id", "contract:$contract->id"] as $record) {
        $this->actingAs($boss)->post('/admin/access/people/'.$dev->id.'/grants', ['kind' => 'record', 'record' => $record, 'expires_at' => now()->addDay()->format('Y-m-d H:i')])->assertSessionHasNoErrors();
    }
    $dev = $dev->fresh();
    expect($task->isVisibleTo($dev))->toBeTrue()->and($contract->isVisibleTo($dev))->toBeTrue();
    $this->travel(2)->days();
    $dev = $dev->fresh();
    expect($task->isVisibleTo($dev))->toBeFalse()->and($contract->isVisibleTo($dev))->toBeFalse();
});

/* ── Bugs ── */

it('takes a bug from report to solution with a full history', function () {
    $boss = boss();
    $dev = member(['bugs.view', 'bugs.edit'], ['bugs' => 'assigned']);
    $tester = member(['bugs.view', 'bugs.create'], ['bugs' => 'assigned']);
    $this->actingAs($tester)->post('/admin/bugs', ['title' => 'Menu is empty on phones', 'type' => 'bug', 'priority' => 'critical', 'severity' => 'high', 'reported_on' => today()->toDateString(), 'assigned_to' => $dev->id])->assertSessionHasNoErrors();
    $bug = Bug::first();
    // The tester may not assign, so that part is ignored
    expect($bug)->status->toBe('open')->assigned_to->toBeNull()->number->toBe('BUG-0001')->reporter_id->toBe($tester->id);
    expect(implode(bell($this, $boss)))->toContain('Critical bug');
    $this->actingAs($dev)->get("/admin/bugs/$bug->id")->assertNotFound();

    $this->actingAs($boss)->post("/admin/bugs/$bug->id/assign", ['assigned_to' => $dev->id])->assertSessionHasNoErrors();
    expect($bug->fresh()->status)->toBe('assigned')->and(implode(bell($this, $dev)))->toContain('is assigned to you');
    $go = fn ($to, $note = null) => $this->actingAs($dev)->from("/admin/bugs/$bug->id")->post("/admin/bugs/$bug->id/move", array_filter(['to' => $to, 'note' => $note]));
    $go('progress')->assertSessionHasNoErrors();
    $go('testing')->assertSessionHasNoErrors();
    $go('resolved')->assertSessionHasErrors('note');
    $go('resolved', 'The menu loaded before its data.')->assertSessionHasNoErrors();
    expect($bug->fresh())->status->toBe('resolved')->resolution->toBe('The menu loaded before its data.')->resolved_at->not->toBeNull();
    expect(implode(bell($this, $tester)))->toContain('you reported is resolved');

    $go('reopened', 'Still empty on Android')->assertSessionHasNoErrors();
    expect($bug->fresh())->reopened->toBe(1)->resolved_at->toBeNull();
    $go('closed')->assertSessionHasErrors('note');
    $go('assigned')->assertSessionHas('error');
    $this->actingAs($tester)->post("/admin/bugs/$bug->id/comment", ['body' => 'Tried again on two phones'])->assertSessionHasNoErrors();
    $this->post("/admin/bugs/$bug->id/move", ['to' => 'progress'])->assertForbidden();
    $this->get("/admin/bugs/$bug->id")->assertOk()->assertSee('Tried again on two phones')->assertSee('Resolved to Reopened: Still empty on Android')->assertDontSee('Next step');
    expect($bug->updates()->count())->toBe(7);
});

it('finds late, critical and unassigned bugs, and shows them on the project', function () {
    $this->actingAs($boss = boss());
    $p = Project::create(['name' => 'Shop', 'status' => 'active']);
    $late = bugIn($p, ['title' => 'Late one', 'target_date' => today()->subDay()]);
    bugIn($p, ['title' => 'Critical one', 'priority' => 'critical']);
    bugIn(null, ['title' => 'Our own']);
    $done = bugIn($p, ['title' => 'Finished one']);
    $done->forceFill(['status' => 'closed'])->save();
    $this->get('/admin/bugs')->assertSee('Late one')->assertDontSee('Finished one');
    $this->get('/admin/bugs?status=late')->assertSee('Late one')->assertDontSee('Critical one');
    $this->get('/admin/bugs?status=all&project='.$p->id)->assertSee('Finished one')->assertDontSee('Our own</b>', false);
    $this->get('/admin/bugs?project=own')->assertSee('Our own')->assertDontSee('Late one');
    $this->get('/admin/bugs?q=BUG-000'.$late->id)->assertSee('Late one')->assertDontSee('Critical one');
    $this->get('/admin/bugs?priority=nonsense')->assertSessionHasErrors('priority');
    $this->get("/admin/work/projects/$p->id/edit")->assertOk()->assertSee('Unresolved bugs')->assertSee('Critical one')->assertDontSee('Finished one');
    expect(implode(bell($this, $boss)))->toContain('Late one | Bug past its target date');
    $found = collect($this->getJson('/admin/search?q=BUG-'.$late->id)->json('results') ?? $this->getJson('/admin/search?q=BUG-'.$late->id)->json());
    expect(json_encode($found))->toContain('Late one')->not->toContain('Critical one');
    $this->getJson('/admin/dashboard/data')->assertOk()->assertJsonFragment(['label' => 'Critical bugs', 'n' => 1]);
});

it('connects a problem that comes back with its first report', function () {
    $this->actingAs(boss());
    $a = bugIn(null, ['title' => 'Checkout button missing on phones']);
    $b = bugIn(null, ['title' => 'Checkout button missing again on phones']);
    $c = bugIn(null, ['title' => 'Phones: checkout button missing']);
    bugIn(null, ['title' => 'Invoice total is wrong']);
    $this->get("/admin/bugs/$b->id")->assertSee('Has this happened before?')->assertSee($a->number)->assertDontSee('Invoice total is wrong');
    $this->post("/admin/bugs/$b->id/repeat", ['of' => $a->id])->assertSessionHasNoErrors();
    $this->post("/admin/bugs/$c->id/repeat", ['of' => $b->id])->assertSessionHasNoErrors();
    expect($c->fresh()->repeat_of)->toBe($a->id);
    $this->post("/admin/bugs/$a->id/repeat", ['of' => $b->id])->assertSessionHasErrors('of');
    $this->get("/admin/bugs/$a->id")->assertSee('Reported 3 times');
});

it('keeps screenshots of a bug private', function () {
    Storage::fake('local');
    $boss = boss();
    $bug = bugIn(null, ['title' => 'x']);
    $this->actingAs($boss)->post("/admin/files/bug/$bug->id", ['file' => UploadedFile::fake()->image('screen.png'), 'category' => array_key_first(config('access.file_categories'))])->assertSessionHasNoErrors();
    $file = $bug->files()->first();
    $this->actingAs(member(['bugs.view', 'bugs.download'], ['bugs' => 'assigned']))->get(route('admin.files.download', $file))->assertNotFound();
    $this->actingAs(member(['bugs.view']))->get(route('admin.files.download', $file))->assertForbidden();
    $this->actingAs(member(['bugs.view', 'bugs.download']))->get(route('admin.files.download', $file))->assertOk();
});

/* ── Releases ── */

it('releases a version only after approval and a confirmed check', function () {
    $boss = boss();
    $dev = member(['releases.view', 'releases.create', 'releases.edit', 'projects.view']);
    $p = Project::create(['name' => 'Shop', 'status' => 'active']);
    $this->actingAs($dev)->post('/admin/releases', ['project_id' => $p->id, 'version' => '1.4.0', 'type' => 'minor', 'notes' => ['features' => "Search\nFilters", 'fixes' => '']])->assertSessionHasNoErrors();
    $r = Release::first();
    expect($r->notes)->toBe(['features' => "Search\nFilters"]);
    $this->post('/admin/releases', ['project_id' => $p->id, 'version' => '1.4.0', 'type' => 'minor'])->assertSessionHasErrors('version');
    $bug = bugIn($p);
    $bug->update(['release_id' => $r->id]);
    $move = fn ($to) => $this->from("/admin/releases/$r->id")->post("/admin/releases/$r->id/move", ['to' => $to]);
    $move('released')->assertSessionHas('error');
    $move('ready_testing');
    $move('testing');
    $move('passed')->assertSessionHas('error');
    expect($r->fresh()->status)->toBe('testing');
    $bug->forceFill(['status' => 'resolved', 'resolved_at' => now()])->save();
    $this->post("/admin/releases/$r->id/deploy", ['environment' => 'production'])->assertSessionHas('error');
    $move('passed');
    $move('ready');

    // Approval is needed even when the general rule is off, because this person may not approve
    Setting::set('approval_rules', json_encode(['deploy' => false]));
    $this->post("/admin/releases/$r->id/deploy", ['environment' => 'production', 'person_id' => $dev->id])->assertSessionHasNoErrors();
    $d = Deployment::first();
    expect($d->status)->toBe('waiting')->and($r->fresh()->status)->toBe('ready');
    $this->post("/admin/releases/$r->id/deployments/$d->id/start")->assertSessionHas('error');
    $this->post("/admin/releases/$r->id/deploy", ['environment' => 'production'])->assertSessionHas('error');
    $a = Approval::where('action', 'deploy')->first();
    $this->actingAs(member(['approvals.approve', 'releases.view']))->post("/admin/approvals/$a->id/decide", ['decision' => 'approve'])->assertForbidden();
    $this->actingAs($boss)->post("/admin/approvals/$a->id/decide", ['decision' => 'approve'])->assertSessionHasNoErrors();
    expect($d->fresh())->status->toBe('approved')->approved_by->toBe($boss->id);

    $this->actingAs($dev)->post("/admin/releases/$r->id/deployments/$d->id/start")->assertSessionHasNoErrors();
    expect($r->fresh()->status)->toBe('deploying');
    // Starting it is not success, and the developer cannot confirm production
    $this->post("/admin/releases/$r->id/deployments/$d->id/finish", ['result' => 'worked', 'note' => 'fine', 'sure' => 1])->assertForbidden();
    $this->actingAs($boss)->post("/admin/releases/$r->id/deployments/$d->id/finish", ['result' => 'worked', 'note' => 'fine'])->assertSessionHasErrors('sure');
    $this->post("/admin/releases/$r->id/deployments/$d->id/finish", ['result' => 'worked', 'note' => 'Bought a test product', 'sure' => 1])->assertSessionHasNoErrors();
    expect($r->fresh())->status->toBe('released')->released_at->not->toBeNull()->and($bug->fresh()->fixed_version)->toBe('1.4.0');
    $this->get("/admin/releases/$r->id")->assertOk()->assertSee('Bought a test product')->assertSee('<li>Search</li>', false);
    $this->delete("/admin/releases/$r->id")->assertRedirect();
    expect(Release::count())->toBe(1);
    $this->post("/admin/releases/$r->id/deployments/$d->id/roll-back", ['reason' => 'Payments failed'])->assertSessionHasNoErrors();
    expect($r->fresh()->status)->toBe('rolled_back')->and($d->fresh()->rollback_reason)->toBe('Payments failed');
});

it('frees the release when a deployment is refused, cancelled or fails', function () {
    $boss = boss();
    $dev = member(['releases.view', 'releases.edit']);
    $r = readyRelease(Project::create(['name' => 'Shop', 'status' => 'active']));
    $ask = function () use ($dev, $r) {
        $this->actingAs($dev)->post("/admin/releases/$r->id/deploy", ['environment' => 'production', 'person_id' => $dev->id])->assertSessionMissing('error');

        return Deployment::latest('id')->first();
    };
    $d = $ask();
    $this->actingAs($boss)->post('/admin/approvals/'.Approval::latest('id')->value('id').'/decide', ['decision' => 'reject', 'comment' => 'Not today']);
    expect($d->fresh()->status)->toBe('cancelled');
    $d = $ask();
    $this->post("/admin/releases/$r->id/deployments/$d->id/cancel")->assertSessionHasNoErrors();
    expect($d->fresh()->status)->toBe('cancelled')->and(Approval::latest('id')->first()->status)->toBe('cancelled');
    $d = $ask();
    // The version went back to development while the request waited
    $r->forceFill(['status' => 'development'])->save();
    $this->actingAs($boss)->post('/admin/approvals/'.Approval::latest('id')->value('id').'/decide', ['decision' => 'approve']);
    expect($d->fresh()->status)->not->toBe('approved');
    $r->forceFill(['status' => 'ready'])->save();
    $this->post("/admin/releases/$r->id/deploy", ['environment' => 'production']);
    $d = Deployment::latest('id')->first();
    expect($d->status)->toBe('approved');
    $this->post("/admin/releases/$r->id/deployments/$d->id/start");
    $this->post("/admin/releases/$r->id/deployments/$d->id/finish", ['result' => 'failed', 'note' => 'Server was full'])->assertSessionHasNoErrors();
    expect($r->fresh()->status)->toBe('failed')->and($d->fresh()->log)->toContain('Server was full')->and(implode(bell($this, $boss)))->toContain('failed');
});

it('lets the team deploy to staging without touching the status', function () {
    $this->actingAs($dev = member(['releases.view', 'releases.edit']));
    $r = Release::create(['project_id' => Project::create(['name' => 'Shop', 'status' => 'active'])->id, 'version' => '2.0']);
    $this->post("/admin/releases/$r->id/deploy", ['environment' => 'staging'])->assertSessionHasNoErrors();
    $d = Deployment::first();
    $this->post("/admin/releases/$r->id/deployments/$d->id/start");
    $this->post("/admin/releases/$r->id/deployments/$d->id/finish", ['result' => 'worked', 'note' => 'Opened it', 'sure' => 1])->assertSessionHasNoErrors();
    expect($d->fresh()->status)->toBe('succeeded')->and($r->fresh()->status)->toBe('development');
});

it('limits people with assigned access to their own bugs and releases', function () {
    $dev = member(['bugs.view', 'releases.view', 'releases.edit', 'projects.view'], ['bugs' => 'assigned', 'releases' => 'assigned', 'projects' => 'assigned']);
    $mine = Project::create(['name' => 'Mine', 'status' => 'active']);
    $mine->members()->attach($dev->id);
    $other = Project::create(['name' => 'Other', 'status' => 'active']);
    $own = bugIn($mine, ['title' => 'My bug']);
    $far = bugIn($other, ['title' => 'Far bug']);
    $r1 = readyRelease($mine);
    $r2 = readyRelease($other, '9.9');
    $this->actingAs($dev)->get('/admin/bugs')->assertSee('My bug')->assertDontSee('Far bug');
    $this->get("/admin/bugs/$far->id")->assertNotFound();
    $this->get('/admin/releases')->assertSee('1.4.0')->assertDontSee('9.9');
    $this->get("/admin/releases/$r2->id")->assertNotFound();
    $this->post("/admin/releases/$r1->id/link", ['kind' => 'bug', 'id' => $far->id])->assertNotFound();
    $this->post("/admin/releases/$r1->id/link", ['kind' => 'bug', 'id' => $own->id])->assertSessionHas('error');
    $own->forceFill(['status' => 'resolved'])->save();
    $this->post("/admin/releases/$r1->id/link", ['kind' => 'bug', 'id' => $own->id])->assertSessionHasNoErrors()->assertSessionMissing('error');
    expect($own->fresh()->release_id)->toBe($r1->id);
});

/* ── Backups ── */

it('writes a database copy that reads back exactly, in isolation', function () {
    $from = config('database.connections.sqlite');
    foreach (['a', 'b'] as $n) {
        File::ensureDirectoryExists($this->box);
        touch("$this->box/$n.sqlite");
        config(["database.connections.copy_$n" => ['database' => "$this->box/$n.sqlite", 'foreign_key_constraints' => true] + $from]);
        $db = DB::connection("copy_$n");
        $db->unprepared('create table migrations (id integer primary key, migration varchar, batch integer); create table people (id integer primary key, name text, note text, amount numeric, raw blob); create table audit_logs (id integer primary key, action text); create table sessions (id text, payload text);');
        $db->table('migrations')->insert(['migration' => 'first', 'batch' => 1]);
    }
    $a = DB::connection('copy_a');
    $b = DB::connection('copy_b');
    $hard = "It's \"tricky\";\r\n-- rows people 99\n(1,2)\nDROP TABLE IF EXISTS `people`;\n\\ end; سلطان 🎨";
    $a->table('people')->insert([['name' => $hard, 'note' => null, 'amount' => 12.5], ['name' => '', 'note' => '0', 'amount' => -3]]);
    $a->table('audit_logs')->insert(['action' => 'old']);
    $a->table('sessions')->insert(['id' => 'secret-session', 'payload' => 'x']);
    $b->table('people')->insert(['name' => 'Added later']);
    $b->table('audit_logs')->insert(['action' => 'newer']);
    $file = "$this->box/copy.sql.gz";
    expect(Dump::write($file, $a))->toBe(['rows' => 4, 'tables' => 4])->and(Dump::verify($file)['people'])->toBe(2);
    expect(gzdecode(file_get_contents($file)))->not->toContain('secret-session');

    // The trial leaves the data alone
    Dump::rehearse($file, $b);
    expect($b->table('people')->pluck('name')->all())->toBe(['Added later']);

    Dump::load($file, $b);
    expect($b->table('people')->orderBy('id')->get()->toArray())->toEqual($a->table('people')->orderBy('id')->get()->toArray());
    // The record of what happened survives
    expect($b->table('audit_logs')->pluck('action')->all())->toBe(['newer']);

    $b->table('migrations')->insert(['migration' => 'second', 'batch' => 2]);
    $b->table('people')->delete();
    expect(fn () => Dump::load($file, $b))->toThrow(DomainException::class)->and($b->table('people')->count())->toBe(0);
    DB::purge('copy_a');
    DB::purge('copy_b');
});

it('calls a backup successful only when the finished file is whole', function () {
    $b = Vault::make(Vault::start(plan('database'), 'manual'));
    expect($b)->status->toBe('success')->verified->toBeTrue()->and($b->isHere())->toBeTrue()->and($b->check_note)->toContain('Read back in full');
    expect(Vault::test($b))->toBeTrue()->and($b->test_note)->toContain('temporary tables');

    // Someone or something damages the file
    $all = file_get_contents($b->path());
    file_put_contents($b->path(), substr($all, 0, (int) (strlen($all) / 2)));
    expect(Vault::recheck($b))->toBeFalse()->and($b->check_note)->toContain('changed or damaged')->and(collect(Vault::problems())->pluck('title')->implode(' '))->toContain($b->number);
    expect(fn () => Dump::verify($b->path()))->toThrow(RuntimeException::class);
    $this->actingAs(boss())->post("/admin/backups/$b->id/check", ['what' => 'check'])->assertSessionHas('error');
});

it('packs documents, tests them and puts them back over the present ones', function () {
    $root = storage_path('app/private/ops-test');
    File::ensureDirectoryExists($root);
    try {
        file_put_contents("$root/a.txt", 'first');
        $b = Vault::make(Vault::start(plan('documents'), 'manual'));
        expect($b->status)->toBe('success')->and($b->items)->toBeGreaterThanOrEqual(1)->and(Vault::test($b))->toBeTrue()->and(glob("$this->box/work-*"))->toBe([]);
        file_put_contents("$root/a.txt", 'changed');
        file_put_contents("$root/new.txt", 'new');
        $boss = boss();
        $this->actingAs($boss)->post("/admin/backups/$b->id/restore", ['reason' => 'File was damaged'])->assertSessionMissing('error');
        $r = BackupRestore::first();
        expect($r->status)->toBe('approved');
        $this->post("/admin/backups/restores/$r->id/run", ['confirm' => 'restore', 'password' => 'password'])->assertSessionHasErrors('confirm');
        $this->post("/admin/backups/restores/$r->id/run", ['confirm' => 'RESTORE', 'password' => 'wrong'])->assertSessionHasErrors('password');
        expect(file_get_contents("$root/a.txt"))->toBe('changed');
        $this->post("/admin/backups/restores/$r->id/run", ['confirm' => 'RESTORE', 'password' => 'password'])->assertSessionHas('success');
        expect(file_get_contents("$root/a.txt"))->toBe('first')->and(file_get_contents("$root/new.txt"))->toBe('new');
        expect($r->fresh())->status->toBe('done')->run_by->toBe($boss->id)->and($r->fresh()->safety->status)->toBe('success');
        // Presence reports have their own limit, so an open dashboard never blocks a restoration
        foreach (range(1, 15) as $x) {
            $this->postJson('/admin/pulse', ['path' => '/admin', 'active' => true])->assertOk();
        }
        // Once only
        $this->post("/admin/backups/restores/$r->id/run", ['confirm' => 'RESTORE', 'password' => 'password'])->assertSessionHas('error');
        expect(AuditLog::where('action', 'restored')->count())->toBe(1);
    } finally {
        File::deleteDirectory($root);
    }
});

it('needs a second person for a restoration, and forgets old permissions', function () {
    $b = Vault::make(Vault::start(plan('database'), 'manual'));
    $asker = member(['backups.view', 'backups.edit']);
    Setting::set('approval_rules', json_encode(['restore' => false]));
    $this->actingAs($asker)->post("/admin/backups/$b->id/restore", ['reason' => 'Wrong import'])->assertSessionMissing('error');
    $r = BackupRestore::first();
    expect($r->status)->toBe('waiting');
    $this->post("/admin/backups/$b->id/restore", ['reason' => 'Again'])->assertSessionHas('error');
    $this->post("/admin/backups/restores/$r->id/run", ['confirm' => 'RESTORE', 'password' => 'password'])->assertForbidden();
    $boss = boss();
    $this->actingAs($boss)->post("/admin/backups/restores/$r->id/run", ['confirm' => 'RESTORE', 'password' => 'password'])->assertSessionHas('error');
    $this->post('/admin/approvals/'.Approval::first()->id.'/decide', ['decision' => 'approve'])->assertSessionHasNoErrors();
    expect($r->fresh()->isUsable())->toBeTrue()->and(implode(bell($this, $boss)))->toContain('is authorised');
    $this->travel(25)->hours();
    expect($r->fresh()->isUsable())->toBeFalse();
    $this->actingAs($boss)->post("/admin/backups/restores/$r->id/run", ['confirm' => 'RESTORE', 'password' => 'password'])->assertSessionHas('error');
});

it('runs on time, tries again after a failure and keeps the right number', function () {
    BackupPlan::where('kind', '!=', 'database')->update(['active' => false]);
    plan('database')->update(['time' => '02:00', 'keep' => 2]);
    $this->travelTo(today()->addDay()->setTime(2, 5));
    expect(Vault::runDue()?->status)->toBe('success')->and(Vault::runDue())->toBeNull();
    foreach ([1, 2] as $x) {
        $this->travel(1)->days();
        Vault::runDue();
    }
    expect(Backup::whereNull('removed_at')->count())->toBe(2)->and(Backup::count())->toBe(3)->and(glob("$this->box/*.gz"))->toHaveCount(2);

    // The folder cannot be used
    $this->travel(1)->days();
    file_put_contents($bad = "$this->box/blocked", 'x');
    config(['ops.backup_path' => $bad]);
    expect(Vault::runDue()->status)->toBe('failed')->and(Vault::runDue())->toBeNull();
    expect(implode(bell($this, boss())))->toContain('Database backup failed');
    config(['ops.backup_path' => $this->box]);
    $this->travel(21)->minutes();
    expect(Vault::runDue()->status)->toBe('success')->and(collect(Vault::problems())->pluck('title')->implode(' '))->not->toContain('failed');

    // Nothing for days
    $this->travel(5)->days();
    expect(collect(Vault::problems())->pluck('title')->implode(' '))->toContain('no recent backup');
    // A job that was cut off
    $stuck = Vault::start(plan('database'), 'manual');
    $this->travel(3)->hours();
    Vault::closeStuck();
    expect($stuck->fresh()->status)->toBe('failed');
});

it('warns about space and records backups of other systems', function () {
    $this->actingAs($boss = boss());
    $b = Vault::make(Vault::start(plan('database'), 'manual'));
    $b->forceFill(['size' => 200 * 1048576])->save();
    $this->put('/admin/backups/limit', ['limit' => 0.1])->assertSessionHasNoErrors();
    expect(implode(bell($this, $boss)))->toContain('nearly full');
    $this->post('/admin/backups/plans', ['name' => 'Hosting backup', 'location' => 'Hosting panel', 'frequency' => 'weekly', 'alert_days' => 9])->assertSessionHasNoErrors();
    $p = plan('external');
    $this->post("/admin/backups/plans/$p->id/run")->assertSessionHas('error');
    $this->post("/admin/backups/plans/$p->id/record", ['status' => 'success', 'made_at' => now()->format('Y-m-d H:i'), 'note' => 'Seen in the panel', 'size_mb' => 12])->assertSessionHasNoErrors();
    expect($p->fresh()->lastGood->check_note)->toBe('Checked by hand: Seen in the panel');
    $this->get('/admin/backups')->assertOk()->assertSee('Hosting backup')->assertSee('Healthy');
});

it('hands out copies only to people who may download them', function () {
    $b = Vault::make(Vault::start(plan('database'), 'manual'));
    $this->actingAs(member(['backups.view', 'backups.create']))->get("/admin/backups/$b->id")->assertOk()->assertDontSee('/download');
    $this->get("/admin/backups/$b->id/download")->assertForbidden();
    $this->actingAs(member(['backups.view', 'backups.download']))->get("/admin/backups/$b->id/download")->assertOk()->assertDownload();
    expect(AuditLog::where('action', 'downloaded')->count())->toBe(1)->and($b->fresh()->downloaded_at)->not->toBeNull();
});

/* ── All of it ── */

it('opens every new page and refuses it without permission', function () {
    $boss = boss();
    $p = Project::create(['name' => 'Shop', 'status' => 'active']);
    $bug = bugIn($p);
    $r = readyRelease($p);
    $this->actingAs($boss)->post("/admin/releases/$r->id/deploy", ['environment' => 'production']);
    $b = Vault::make(Vault::start(plan('database'), 'manual'));
    $pages = ['/admin/live-activity', '/admin/bugs', '/admin/bugs/create?project='.$p->id, "/admin/bugs/$bug->id", "/admin/bugs/$bug->id/edit", '/admin/releases', '/admin/releases/create', "/admin/releases/$r->id", "/admin/releases/$r->id/edit", '/admin/backups', "/admin/backups/$b->id"];
    foreach ($pages as $page) {
        $this->get($page)->assertOk();
    }
    $this->get('/admin/dashboard')->assertOk()->assertSee('Team and development');
    $this->actingAs($none = member(['clients.view']));
    foreach ($pages as $page) {
        $this->get($page)->assertForbidden();
    }
    foreach (["/admin/bugs/$bug->id/move", "/admin/releases/$r->id/deploy", '/admin/backups/plans/1/run', "/admin/backups/$b->id/restore"] as $page) {
        $this->post($page)->assertForbidden();
    }
    $this->get('/admin/dashboard')->assertOk()->assertDontSee('Team and development');
    // Read only
    $this->actingAs(member(['bugs.view', 'releases.view', 'backups.view']));
    foreach (["/admin/bugs/$bug->id", "/admin/releases/$r->id", '/admin/backups', "/admin/backups/$b->id"] as $page) {
        $this->get($page)->assertOk()->assertDontSee('Next step')->assertDontSee('/run"', false);
    }
    // A project with this history cannot vanish
    $this->actingAs($boss)->delete("/admin/work/projects/$p->id");
    expect(Project::count())->toBe(1);
});

it('says that activity is recorded', function () {
    $this->get('/admin/login')->assertOk()->assertSee('activity inside this dashboard are recorded');
    $this->actingAs(boss())->get('/admin/profile')->assertOk()->assertSee('Nothing outside this dashboard is monitored');
});
