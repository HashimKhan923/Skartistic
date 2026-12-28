<?php

use App\Models\{Bug, Document, EmailAccount, EmailMessage, Notice, NoticeSend, NotifyRule, Project, PushDevice, Renewal, Task, User};
use App\Support\{Health, Jobs, Mailroom, Notices, Push};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Cache, DB, Http};

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake(['fcm.googleapis.com/*' => Http::response('', 201), 'updates.push.services.mozilla.com/*' => Http::response('', 410), '*' => Http::response('<html></html>')]);
    $this->travelTo(Carbon::parse('2027-01-10 11:00'));
    Cache::forever('scheduler-seen', now()->addYear()->timestamp);
    rule('backup.problem', ['active' => false]); // a new test database has no backups
    $this->boss = boss();
});

/** The built-in rule of one kind, changed. */
function rule(string $type, array $set = []): NotifyRule
{
    $r = NotifyRule::where('type', $type)->where('builtin', true)->firstOrFail();
    $r->update($set);

    return $r;
}

function open(User $u): array
{
    Notices::sync($u);

    return Notice::where('user_id', $u->id)->whereNull('closed_at')->orderBy('id')->pluck('title')->all();
}

function late(array $over = []): Document
{
    return invoiceFor(null, $over + ['due_date' => today()->subDay()]);
}

function phone(User $u, string $host = 'fcm.googleapis.com'): PushDevice
{
    $e = "https://$host/fcm/send/".uniqid();

    return PushDevice::create(['user_id' => $u->id, 'endpoint' => $e, 'hash' => hash('sha256', $e), 'name' => 'Chrome on Windows']);
}

function sender(): EmailAccount
{
    $a = new EmailAccount(['name' => 'Studio', 'email' => 'hello@studio.test', 'provider' => 'other', 'host' => 'smtp.studio.test', 'port' => 465, 'username' => 'x', 'password' => 'mail-secret-1', 'hourly_limit' => 500, 'daily_limit' => 1000, 'active' => true]);
    $a->is_default = true;
    $a->save();

    return $a;
}

it('starts with one bell rule for every kind of event and nothing outside the dashboard', function () {
    expect(NotifyRule::count())->toBe(count(config('notify.types')))->and(NotifyRule::where('active', true)->where('builtin', true)->count())->toBe(NotifyRule::count() - 1)
        ->and(NotifyRule::get()->every(fn ($r) => $r->channels === ['bell']))->toBeTrue();
    late();
    Notices::tick();
    expect(NoticeSend::count())->toBe(0)->and(Notice::where('type', 'invoice.late')->count())->toBe(1);
});

it('never tells someone about a record they may not open, whatever the rule says', function () {
    $dev = member(['tasks.view']);
    $see = member(['invoice.view'], ['invoice' => 'all']);
    rule('invoice.late', ['audience' => 'people', 'audience_ids' => [$dev->id, $see->id], 'up_hours' => 1, 'up_audience' => 'people', 'up_ids' => [$dev->id], 'channels' => ['bell', 'push']]);
    late();
    Notices::tick();
    $this->travel(5)->hours();
    Notices::tick();
    expect(open($dev))->toBe([])->and(open($see))->toHaveCount(1)->and(open($this->boss))->toBe([]) // not chosen by the rule
        ->and(Notice::where('user_id', $see->id)->first()->sub)->not->toContain('98,765');
    // Rights that end take the open notification with them
    $see->accessRole->forceFill(['permissions' => []])->save();
    expect(open($see->fresh()))->toBe([]);
});

it('keeps notifications private to their owner', function () {
    $other = member(['invoice.view'], ['invoice' => 'all']);
    late();
    Notices::tick();
    $n = Notice::where('user_id', $this->boss->id)->first();
    $this->actingAs($other)->putJson("/admin/notices/$n->id", ['do' => 'read'])->assertNotFound();
    $d = phone($this->boss);
    $this->deleteJson('/admin/notices/device', ['id' => $d->id])->assertOk();
    expect(PushDevice::count())->toBe(1);
    $this->getJson('/admin/notices/latest', ['X-Device' => $d->hash])->assertNotFound();
    $this->getJson('/admin/notices/latest')->assertNotFound();
});

it('tells once, starts over with a new date and stops when it is settled', function () {
    $d = late(['due_date' => today()->addDays(3)]);
    Notices::tick();
    Notices::tick();
    expect(open($this->boss))->toBe([$d->number.' is due 13 Jan'])->and(Notice::count())->toBe(1);
    Notice::first()->update(['read_at' => now()]);
    $d->update(['due_date' => today()->addDays(2)]);
    expect(open($this->boss))->toBe([$d->number.' is due 12 Jan'])->and(Notice::whereNull('read_at')->whereNull('closed_at')->count())->toBe(1);
    $d->update(['due_date' => today()->addDays(20)]);
    expect(open($this->boss))->toBe([]);
    $d->update(['due_date' => today()->subDays(2)]);
    expect(open($this->boss))->toBe([$d->number.' is overdue']);
    $d->update(['status' => 'cancelled']);
    expect(open($this->boss))->toBe([]);
});

it('speaks up again at every step before a date', function () {
    $p = Project::create(['name' => 'Shop', 'status' => 'active', 'deadline' => today()->addDays(9)]);
    expect(open($this->boss))->toBe([]);
    $this->travel(2)->days();
    expect(open($this->boss))->toHaveCount(1);
    Notice::query()->update(['read_at' => now()]);
    $this->travel(3)->days();
    expect(open($this->boss))->toHaveCount(1)->and(Notice::whereNull('read_at')->count())->toBe(0);
    $this->travel(3)->days();
    expect(open($this->boss))->toHaveCount(1)->and(Notice::whereNull('read_at')->whereNull('closed_at')->count())->toBe(1);
    $p->update(['status' => 'completed']);
    expect(open($this->boss))->toBe([]);
});

it('stops the reminders of the old cycle after a renewal', function () {
    $r = Renewal::create(['name' => 'acme.test', 'type' => 'domain', 'expires_on' => today()->addDays(5), 'cost' => 4500]);
    expect(open($this->boss))->toHaveCount(1);
    $r->forceFill(['expires_on' => today()->addYear()])->save();
    expect(open($this->boss))->toBe([]);
});

it('listens to conditions: amount, urgency and the person responsible', function () {
    $r = rule('invoice.late', ['min_amount' => 100000]);
    late();
    expect(open($this->boss))->toBe([]);
    $r->update(['min_amount' => 98765]);
    expect(open($this->boss))->toHaveCount(1);
    rule('task.late', ['audience' => 'mine']);
    $a = member(['tasks.view'], ['tasks' => 'all']);
    $b = member(['tasks.view'], ['tasks' => 'all']);
    $t = Task::create(['title' => 'Fix the menu', 'status' => 'doing', 'due_date' => today()->subDay()]);
    $t->forceFill(['assigned_to' => $a->id])->save();
    expect(open($a))->toBe(['Fix the menu'])->and(open($b))->toBe([]);
});

it('repeats while something stays open, up to the limit, and not after archiving', function () {
    rule('invoice.late', ['channels' => ['bell', 'push'], 'repeat_days' => 2, 'repeat_max' => 2]);
    phone($this->boss);
    late();
    Notices::tick();
    foreach (range(1, 8) as $_) {
        Notice::query()->update(['read_at' => now()]);
        $this->travel(1)->days();
        Notices::tick();
    }
    expect(NoticeSend::where('status', 'sent')->count())->toBe(3)->and(Notice::first()->repeats)->toBe(2);
    late();
    Notices::tick();
    Notice::query()->update(['archived_at' => now()]);
    $this->travel(5)->days();
    Notices::tick();
    expect(Notice::latest('id')->first()->repeats)->toBe(0);
});

it('passes on what nobody deals with, once', function () {
    $lead = member(['invoice.view'], ['invoice' => 'all']);
    $see = member(['invoice.view'], ['invoice' => 'all']);
    rule('invoice.late', ['audience' => 'people', 'audience_ids' => [$see->id], 'up_hours' => 24, 'up_audience' => 'roles', 'up_ids' => [$lead->role_id]]);
    $d = late();
    Notices::tick();
    expect(open($lead))->toBe([]);
    $this->travel(25)->hours();
    Notices::tick();
    Notices::tick();
    expect(open($lead))->toBe(['Still open: '.$d->number.' is overdue'])->and(open($see))->toHaveCount(1);
    $d->update(['status' => 'cancelled']);
    expect(open($lead))->toBe([]);
});

it('waits for the morning, and never sends what was read or settled before', function () {
    $this->travelTo(Carbon::parse('2027-01-10 23:30'));
    phone($this->boss);
    rule('invoice.late', ['channels' => ['bell', 'push'], 'timing' => 'day']);
    rule('task.late', ['channels' => ['push'], 'timing' => 'digest']);
    [$a, $b, $c] = [late(), late(), late()];
    Task::create(['title' => 'Old task', 'status' => 'todo', 'due_date' => today()->subDay()]);
    Notices::tick();
    expect(NoticeSend::where('status', 'queued')->count())->toBe(4)->and(NoticeSend::min('next_at'))->toBe('2027-01-11 08:00:00')->and(NoticeSend::max('next_at'))->toBe('2027-01-11 09:00:00');
    Notice::where('title', 'like', $a->number.'%')->update(['read_at' => now()]);
    $b->update(['status' => 'cancelled']);
    $this->travelTo(Carbon::parse('2027-01-11 08:05'));
    Notices::tick();
    expect(NoticeSend::where('status', 'skipped')->count())->toBe(2)->and(NoticeSend::where('status', 'sent')->count())->toBe(1);
    Http::assertSentCount(1);
    $this->travelTo(Carbon::parse('2027-01-11 09:05'));
    Notices::tick();
    expect(NoticeSend::where('status', 'sent')->count())->toBe(2);
    // Someone who left hears nothing
    late();
    Notices::sync($this->boss);
    $this->boss->forceFill(['status' => 'inactive'])->save();
    Notices::deliver();
    expect(NoticeSend::latest('id')->first()->status)->toBe('skipped');
});

it('puts several things into one email with a general subject', function () {
    sender();
    rule('invoice.late', ['channels' => ['bell', 'email'], 'timing' => 'now']);
    $a = late(['client_name' => '<b>Evil</b> Ltd']);
    late();
    Notices::tick();
    Notices::tick();
    $m = EmailMessage::sole();
    expect($m->to_email)->toBe($this->boss->email)->and($m->title)->toContain('2 things need your attention')->not->toContain($a->number)
        ->and($m->html)->toContain($a->number.' is overdue')->toContain('&lt;b&gt;Evil')->not->toContain('<b>Evil')->toContain('/admin/documents')
        ->and(NoticeSend::where('status', 'sent')->where('message_id', $m->id)->count())->toBe(2);
});

it('reports an email without a mailbox as failed and tries again on request', function () {
    rule('invoice.late', ['channels' => ['email'], 'timing' => 'now']);
    late();
    Notices::tick();
    $s = NoticeSend::sole();
    expect($s->status)->toBe('failed')->and($s->error)->toContain('No mailbox');
    // Not in the bell when the rule leaves it out
    $this->actingAs($this->boss)->getJson('/admin/notifications')->assertJsonPath('unread', 0);
    sender();
    $this->actingAs(member(['automation.view']))->put("/admin/automation/sends/$s->id/retry")->assertForbidden();
    $this->actingAs($this->boss)->put("/admin/automation/sends/$s->id/retry")->assertSessionHas('success');
    Notices::deliver();
    expect($s->fresh()->status)->toBe('sent')->and(EmailMessage::count())->toBe(1);
    $this->put("/admin/automation/sends/$s->id/retry")->assertSessionHas('error');
    EmailMessage::sole()->forceFill(['status' => 'failed', 'error' => 'Refused'])->save();
    expect($s->fresh()->badge[2])->toBe('Refused');
    $this->put("/admin/automation/sends/$s->id/retry")->assertSessionHas('success');
    Notices::deliver();
    expect(EmailMessage::count())->toBe(2);
});

it('leaves out what a person switched off', function () {
    phone($this->boss);
    rule('invoice.late', ['channels' => ['bell', 'push'], 'timing' => 'now']);
    rule('task.late', ['channels' => ['bell', 'push'], 'timing' => 'now']);
    $all = array_keys(config('notify.categories'));
    $this->actingAs($this->boss)->put('/admin/notices/settings', ['on' => ['email' => $all, 'push' => array_values(array_diff($all, ['money']))]])->assertSessionHasNoErrors();
    expect($this->boss->fresh()->notify_mutes)->toBe(['push' => ['money']]);
    late();
    Task::create(['title' => 'Old task', 'status' => 'todo', 'due_date' => today()->subDay()]);
    Notices::tick();
    expect(NoticeSend::count())->toBe(1)->and(open($this->boss->fresh()))->toHaveCount(2);
});

it('wakes phones with an empty, signed message and gives the text only to their owner', function () {
    $d = phone($this->boss);
    $gone = phone($this->boss, 'updates.push.services.mozilla.com');
    rule('invoice.late', ['channels' => ['bell', 'push'], 'timing' => 'now']);
    $doc = late();
    Notices::tick();
    Http::assertSent(fn ($r) => str_contains($r->url(), 'fcm') && $r->body() === '' && str_starts_with($r->header('Authorization')[0], 'vapid t='));
    expect(PushDevice::pluck('id')->all())->toBe([$d->id]); // switched off on the device
    $this->actingAs($this->boss)->getJson('/admin/notices/latest', ['X-Device' => $d->hash])->assertOk()->assertJsonPath('title', $doc->number.' is overdue');

    // The signature is one a browser service can check
    [$head, $body, $sig] = explode('.', Push::token($d->endpoint));
    $raw = fn ($v) => base64_decode(strtr($v, '-_', '+/'));
    expect(json_decode($raw($body), true)['aud'])->toBe('https://fcm.googleapis.com')->and(strlen($raw($sig)))->toBe(64)->and(strlen($raw(Push::publicKey())))->toBe(65);
    $int = fn ($v) => ($v = ltrim($v, "\0")) && ord($v[0]) > 127 ? "\0".$v : $v;
    [$r, $s] = array_map($int, str_split($raw($sig), 32));
    $der = "\x02".chr(strlen($r)).$r."\x02".chr(strlen($s)).$s;
    $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$raw(Push::publicKey())), 64)."-----END PUBLIC KEY-----\n";
    expect(openssl_verify("$head.$body", "\x30".chr(strlen($der)).$der, $pem, OPENSSL_ALGO_SHA256))->toBe(1);
});

it('tries a phone again when the service is busy, and gives up in the end', function () {
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(['*' => Http::response('', 503)]);
    phone($this->boss);
    rule('invoice.late', ['channels' => ['push'], 'timing' => 'now']);
    late();
    foreach ([0, 6, 31, 181, 500] as $minutes) {
        $this->travel($minutes)->minutes();
        Notices::tick();
    }
    expect(NoticeSend::sole())->status->toBe('failed')->attempts->toBe(4)->error->toContain('503');
});

it('connects only real notification services, and one owner for each browser', function () {
    $this->actingAs($this->boss);
    foreach (['http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://evil.test/fcm.googleapis.com', 'https://fcm.googleapis.com:8080/x', 'https://fcm.googleapis.com.evil.test/x', 'https://a@fcm.googleapis.com/x'] as $bad) {
        $this->postJson('/admin/notices/device', ['endpoint' => $bad])->assertStatus(422);
    }
    $good = 'https://fcm.googleapis.com/fcm/send/abc';
    $this->postJson('/admin/notices/device', ['endpoint' => $good, 'name' => 'Chrome on Windows'])->assertOk();
    $this->postJson('/admin/notices/device/test')->assertOk();
    $this->get('/admin/notices')->assertOk()->assertSee('Chrome on Windows')->assertDontSee($good);
    $this->actingAs($two = member([]))->postJson('/admin/notices/device', ['endpoint' => $good])->assertOk();
    expect(PushDevice::sole()->user_id)->toBe($two->id);
    $this->deleteJson('/admin/notices/device', ['endpoint' => $good])->assertOk();
    expect(PushDevice::count())->toBe(0);
    $this->postJson('/admin/notices/device/test')->assertStatus(422);
});

it('reads, archives and brings back in the center and the bell', function () {
    late();
    late();
    $this->actingAs($this->boss)->getJson('/admin/notifications')->assertJsonPath('unread', 2);
    [$a, $b] = Notice::orderBy('id')->get()->all();
    $this->putJson("/admin/notices/$a->id", ['do' => 'read'])->assertOk();
    $this->getJson('/admin/notifications')->assertJsonPath('unread', 1);
    $this->get('/admin/notices?show=unread')->assertSee($b->title)->assertDontSee($a->title);
    $this->put("/admin/notices/$b->id", ['do' => 'archive']);
    $this->get('/admin/notices')->assertSee($a->title)->assertDontSee($b->title);
    $this->get('/admin/notices?show=archived')->assertSee($b->title);
    $this->put("/admin/notices/$b->id", ['do' => 'restore']);
    $this->put("/admin/notices/$b->id", ['do' => 'unread']);
    $last = $this->getJson('/admin/notifications')->assertJsonCount(2, 'items')->json('last');
    late();
    Notices::sync($this->boss);
    $this->postJson('/admin/notices/read', ['last' => $last])->assertOk();
    $this->getJson('/admin/notifications')->assertJsonPath('unread', 1); // came in later
    Document::query()->update(['status' => 'cancelled']);
    $this->get('/admin/notices?show=done&category=money')->assertSee($a->title)->assertDontSee('name="last"', false);
    $this->get('/admin/notices?category=nonsense')->assertSessionHasErrors('category');
});

it('changes rules with checks, and keeps the built-in ones', function () {
    $this->actingAs($this->boss)->get('/admin/automation/rules')->assertOk()->assertSee('An invoice is overdue');
    $form = ['type' => 'invoice.due', 'name' => 'Big ones', 'audience' => 'people', 'user_ids' => [$this->boss->id], 'days' => '14, 7,1', 'min_amount' => 5000, 'channels' => ['bell', 'push'], 'timing' => 'digest', 'repeat_days' => 3, 'repeat_max' => 5, 'up_audience' => 'roles', 'up_hours' => 12, 'up_role_ids' => [$this->boss->role_id], 'active' => 1];
    $this->post('/admin/automation/rules', $form)->assertSessionHasNoErrors();
    $r = NotifyRule::latest('id')->first();
    expect($r)->days->toBe([14, 7, 1])->audience_ids->toBe([$this->boss->id])->up_hours->toBe(12)->builtin->toBeFalse()->created_by->toBe($this->boss->id);
    foreach (['days' => '99', 'user_ids' => [], 'channels' => [], 'audience' => 'mine', 'timing' => 'x', 'type' => 'nope', 'up_role_ids' => [], 'up_hours' => ''] as $k => $bad) {
        $this->post('/admin/automation/rules', [$k => $bad] + $form)->assertSessionHasErrors();
    }
    $this->post('/admin/automation/rules', ['channels' => ['email']] + $form)->assertSessionHasErrors('channels'); // no mailbox
    $this->get('/admin/automation/rules');
    $this->get("/admin/automation/rules/$r->id/edit")->assertOk()->assertSee('Big ones')->assertSee('14, 7, 1');
    $this->put("/admin/automation/rules/$r->id", ['type' => 'bug.late', 'up_audience' => '', 'audience' => 'all'] + $form)->assertSessionHasNoErrors();
    expect($r->fresh())->type->toBe('invoice.due')->up_hours->toBeNull()->audience_ids->toBeNull();
    $b = rule('task.late');
    $this->delete("/admin/automation/rules/$b->id")->assertSessionHas('error');
    $this->put("/admin/automation/rules/$b->id/toggle");
    expect($b->fresh()->active)->toBeFalse();
    Task::create(['title' => 'Old task', 'status' => 'todo', 'due_date' => today()->subDay()]);
    expect(open($this->boss))->toBe([]);
    $this->delete("/admin/automation/rules/$r->id")->assertSessionHas('success');
    foreach (array_keys(config('notify.types')) as $t) {
        $this->get('/admin/automation/rules/create?type='.$t)->assertOk();
    }
});

it('separates looking at the system from changing it', function () {
    $this->actingAs(member(['tasks.view']));
    foreach (['rules', 'rules/create', 'health'] as $p) {
        $this->get('/admin/automation/'.$p)->assertForbidden();
    }
    $this->get('/admin/notices')->assertOk();
    $this->actingAs(member(['automation.view']))->get('/admin/automation/health')->assertOk()->assertDontSee('Run now');
    $this->get('/admin/automation/rules')->assertForbidden();
    $this->post('/admin/automation/jobs/clean-up')->assertForbidden();
    $this->actingAs($this->boss)->get('/admin/automation/health')->assertOk()->assertSee('Run now');
    DB::table('backup_plans')->update(['created_at' => now()]);
    $this->get('/admin/automation/health')->assertSee('No backup yet: Database')->assertDontSee('Up to date');
    $this->post('/admin/automation/jobs/clean-up')->assertSessionHas('success');
    $this->post('/admin/automation/jobs/rm-rf')->assertNotFound();
});

it('writes down failed jobs, warns about them and recovers', function () {
    Http::swap(new \Illuminate\Http\Client\Factory);
    DB::table('job_runs')->insert(['name' => 'backups', 'started_at' => now(), 'failed_at' => now(), 'error' => 'Disk full']);
    DB::table('job_failures')->insert(['name' => 'backups', 'error' => 'Disk full', 'created_at' => now()]);
    expect(open($this->boss))->toContain('A background job failed')->and(open(member(['tasks.view'])))->toBe([]);
    $this->actingAs($this->boss)->get('/admin/automation/health')->assertSee('Disk full')->assertSee('Failed runs');
    $this->travel(1)->minutes();
    DB::table('job_runs')->where('name', 'backups')->update(['ok_at' => now()]);
    expect(open($this->boss))->not->toContain('A background job failed');
    Cache::forget('scheduler-seen');
    expect(open($this->boss))->toContain('Background jobs are not running');
    $this->get('/admin/automation/health')->assertSee('schedule:run');
});

it('reports the website after two failed checks and says when it is back', function () {
    $answer = 500;
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(function () use (&$answer) {
        return Http::response($answer === 200 ? '<html></html>' : '', $answer);
    });
    Health::probe();
    expect(open($this->boss))->not->toContain('The website is not working');
    Health::probe();
    $this->travel(10)->minutes();
    Health::probe();
    expect(open($this->boss))->toContain('The website is not working')->and(Notice::where('type', 'system.website')->count())->toBe(1);
    $answer = 200;
    expect(Jobs::run('website-check'))->toBeTrue()->and(open($this->boss))->not->toContain('The website is not working');
    $web = fn () => collect(Health::checks())->firstWhere('label', 'Website')['ok'];
    expect($web())->toBeTrue();
    $this->travel(2)->hours();
    expect($web())->toBeNull(); // an old answer is not shown as fine
});

it('removes finished notifications after a while and keeps open ones', function () {
    late();
    $d = late();
    Notices::sync($this->boss);
    $d->update(['status' => 'cancelled']);
    Notices::sync($this->boss);
    $this->travel(130)->days();
    Notices::cleanUp();
    expect(Notice::count())->toBe(1)->and(Notice::first()->closed_at)->toBeNull();
});
