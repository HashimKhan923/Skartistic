<?php

use App\Models\{AiChat, AiDraft, AiMessage, AiUsage, Backup, Bug, Client, Contact, Document, Expense, Integration, KnowledgeFolder, KnowledgeItem, Project, Setting, Task, User};
use App\Support\{Ai, AiTalk, AiTools, Health, Integrations, Jobs};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\{Artisan, Cache, DB, Http, Schema};

uses(RefreshDatabase::class);

const API = 'api.anthropic.com/v1/*';

function connected(): void
{
    Integration::for('assistant')->forceFill(['active' => true, 'config' => ['token' => 'sk-ant-pretend-key-9876']])->save();
}

/** One answer of the AI service. */
function reply(array|string $content, string $stop = 'end_turn', array $usage = []): array
{
    return ['id' => 'msg_'.uniqid(), 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6', 'stop_reason' => $stop, 'content' => is_string($content) ? [['type' => 'text', 'text' => $content]] : $content, 'usage' => $usage + ['input_tokens' => 1000, 'output_tokens' => 100]];
}

function look(string $tool, array|object $input = new stdClass, string $id = 'toolu_1'): array
{
    return ['type' => 'tool_use', 'id' => $id, 'name' => $tool, 'input' => $input];
}

function tools(User $u): array
{
    return array_column((new AiTools($u))->list(), 'name');
}

/** What the AI service would get back. */
function found(User $u, string $tool, array $in = []): array
{
    [$text, $bad] = (new AiTools($u))->run($tool, $in, AiChat::firstOrCreate(['user_id' => $u->id, 'model' => 'x', 'shape' => 'x', 'rights' => 'x'], ['title' => 't']));

    return ['bad' => $bad, 'text' => $text] + (json_decode($text, true) ?: []);
}

/** Asks and goes on until the answer is there, like the page does. */
function talk(User $u, string $q, ?int $chat = null)
{
    $r = test()->actingAs($u)->postJson('/admin/assistant/ask', ['text' => $q, 'chat' => $chat])->assertOk();
    while ($r->json('more')) {
        $r = test()->postJson('/admin/assistant/'.$r->json('chat').'/step', ['after' => 0]);
        if (! $r->isOk()) {
            break;
        }
    }

    return $r;
}

function sent(): array
{
    return Http::recorded()->map(fn ($p) => json_decode($p[0]->body()))->all();
}

beforeEach(fn () => Http::preventStrayRequests());

/* ── What a person's assistant can reach ── */

test('the tools and kinds follow the rights of the person', function () {
    expect(tools(boss()))->toContain('find_records', 'financial_report', 'search_knowledge', 'team_activity', 'system_health', 'draft_task', 'draft_email', 'draft_document', 'draft_article');
    $m = member(['assistant.view', 'tasks.view']);
    expect(tools($m))->toBe(['find_records', 'read_record', 'search'])
        ->and((new AiTools($m))->list()[0]['input_schema']['properties']['kind']['enum'])->toBe(['task']);
    expect(tools(member(['assistant.view'])))->toBe(['search']);
    foreach (['financial_report' => ['report' => 'overview', 'currency' => 'PKR'], 'team_activity' => [], 'system_health' => [], 'draft_task' => ['title' => 'x'], 'pay_invoice' => []] as $t => $in) {
        expect(found($m, $t, $in)['bad'])->toBeTrue();
    }
    expect(found($m, 'find_records', ['kind' => 'invoice'])['bad'])->toBeTrue()->and(AiDraft::count())->toBe(0);
});

test('no tool can change anything', function () {
    foreach (tools(boss()) as $t) {
        expect($t)->toMatch('/^(find_|read_|search|financial_report|team_activity|system_health|draft_)/');
    }
});

test('every kind of record can be listed and read by the owner', function () {
    $u = boss();
    $kinds = (new AiTools($u))->list()[0]['input_schema']['properties']['kind']['enum'];
    expect(count($kinds))->toBeGreaterThan(17);
    foreach ($kinds as $k) {
        foreach (['all', 'open', 'overdue', 'upcoming', 'closed'] as $s) {
            $r = found($u, 'find_records', ['kind' => $k, 'state' => $s, 'search' => 'zzz', 'from' => '2026-01-01', 'to' => '2026-12-31']);
            expect($r['bad'] ? $r['text'] : $r['matches'])->toBeIn([0, 'Records of this kind have no such state. Ask without it.', 'Records of this kind have no due date. Ask without it.'], "$k $s");
        }
    }
});

test('people with a limited scope find only their own work', function () {
    $m = member(['assistant.view', 'projects.view', 'tasks.view', 'bugs.view'], ['projects' => 'assigned', 'tasks' => 'assigned', 'bugs' => 'assigned']);
    $mine = Project::create(['name' => 'My shop', 'status' => 'active']);
    $mine->members()->attach($m);
    $other = Project::create(['name' => 'Hidden bank', 'status' => 'active']);
    Task::create(['title' => 'Hidden task', 'project_id' => $other->id, 'status' => 'todo']);
    $r = found($m, 'find_records', ['kind' => 'project']);
    expect($r['bad'])->toBeFalse($r['text']);
    expect($r['matches'])->toBe(1)->and($r['text'])->toContain('My shop')->not->toContain('Hidden')
        ->and(found($m, 'find_records', ['kind' => 'task'])['text'])->not->toContain('Hidden')
        ->and(found($m, 'read_record', ['kind' => 'project', 'id' => $other->id])['bad'])->toBeTrue()
        ->and(found($m, 'search', ['words' => 'Hidden'])['text'])->not->toContain('Hidden bank');
});

test('amounts stay hidden without the right to see them', function () {
    invoiceFor();
    $m = member(['assistant.view', 'invoice.view']);
    $all = found($m, 'find_records', ['kind' => 'invoice']);
    expect($all['text'])->toContain('hidden, no permission')->not->toContain('98765')->and($all)->not->toHaveKey('sum_of_all_matches')->and($all)->not->toHaveKey('still_owed_of_all_matches')
        ->and(found($m, 'read_record', ['kind' => 'invoice', 'id' => Document::first()->id])['text'])->not->toContain('98765');
});

test('sums cover all matches, each currency apart', function () {
    $u = boss();
    foreach (range(1, 20) as $i) {
        invoiceFor(null, ['due_date' => today()->subDays(3)]);
    }
    invoiceFor(null, ['currency' => 'USD', 'due_date' => today()->subDay()]);
    $r = found($u, 'find_records', ['kind' => 'invoice', 'state' => 'overdue', 'limit' => 5]);
    expect($r['matches'])->toBe(21)->and($r['shown'])->toBe(5)->and($r['still_owed_of_all_matches'])->toEqual(['PKR' => 1975300, 'USD' => 98765]);
});

test('contact and bank details never leave', function () {
    $u = boss();
    $c = Client::create(['name' => 'Acme', 'email' => 'owner@acme.test', 'phone' => '+92 300 1234567', 'address' => 'Street 99', 'notes' => 'Call Bob on 0300-1234567 or bob@acme.test, 2026-12-28, invoice of 1500000']);
    invoiceFor(null, ['client_id' => $c->id]);
    $m = Contact::create(['name' => 'Eva', 'email' => 'eva@home.test', 'phone' => '03001234567', 'message' => 'Write to eva@home.test or +49 170 1234567']);
    $all = found($u, 'read_record', ['kind' => 'client', 'id' => $c->id])['text'].found($u, 'read_record', ['kind' => 'invoice', 'id' => Document::first()->id])['text'].found($u, 'read_record', ['kind' => 'website_message', 'id' => $m->id])['text'].found($u, 'search', ['words' => 'Acme'])['text'];
    expect($all)->not->toContain('@acme')->not->toContain('@home')->not->toContain('1234567')->not->toContain('Street 99')->not->toContain('BANK-SECRET')->toContain('2026-12-28')->toContain('1500000')->toContain('(number left out)');
});

test('knowledge, health and team lookups work', function () {
    $u = boss();
    $f = KnowledgeFolder::firstOrFail();
    KnowledgeItem::create(['kind' => 'color', 'title' => 'Testfarbe', 'hex' => '#6756E8', 'folder_id' => $f->id, 'status' => 'official']);
    expect(found($u, 'search_knowledge', ['words' => 'testfarbe'])['found'][0]['colour'])->toMatch('~#6756e8~i')
        ->and(found($u, 'system_health')['checks'])->not->toBeEmpty()
        ->and(found($u, 'team_activity')['people'][0])->toHaveKeys(['name', 'open_tasks'])
        ->and(found($u, 'financial_report', ['report' => 'overview', 'currency' => 'PKR'])['bad'])->toBeFalse();
    foreach (array_keys(App\Support\Reports::LIST) as $r) {
        expect(found($u, 'financial_report', ['report' => $r, 'currency' => 'PKR', 'from' => '2026-01-01', 'to' => '2026-12-31'])['bad'])->toBeFalse($r);
    }
});

test('wrong input is explained, not a crash', function () {
    $u = boss();
    foreach ([['kind' => 'nothing'], ['kind' => 'task', 'from' => 'soon'], ['kind' => 'task', 'limit' => 'many'], ['kind' => ['task']], []] as $in) {
        $r = found($u, 'find_records', $in);
        expect($r['bad'])->toBeTrue()->and($r['text'])->not->toContain('technical');
    }
});

/* ── The conversation ── */

test('it looks up, answers, and shows what it looked at', function () {
    connected();
    $u = boss();
    Task::create(['title' => 'Fix the menu', 'status' => 'todo', 'due_date' => today()->subDay()]);
    $think = ['type' => 'thinking', 'thinking' => '', 'signature' => 'abc/+=='];
    Http::fake([API => Http::sequence()->push(reply([$think, look('find_records', ['kind' => 'task', 'state' => 'overdue'])], 'tool_use'))->push(reply('One task is late: **Fix the menu**.'))->push(reply('You are welcome.'))]);
    $r = talk($u, 'Which tasks are overdue?');
    expect($r->json('html'))->toContain('Which tasks are overdue?')->toContain('Looked at 1 record')->toContain('<strong>Fix the menu</strong>')->and($r->json('more'))->toBeFalse();
    talk($u, 'Thank you', $r->json('chat'));
    [$a, $b, $c] = sent();
    expect($a->model)->toBe('claude-opus-5-6')->and($a->output_config->effort)->toBe('medium')->and($a)->not->toHaveProperty('temperature')->and($a)->not->toHaveProperty('thinking')->and($a->fallbacks)->toBe('default')
        ->and($b->messages[2]->content[0]->content)->toContain('Fix the menu')
        ->and(json_encode($b->messages[1]->content[0]))->toBe(json_encode($think));
    // Only added to, never changed
    expect(json_encode(array_slice($b->messages, 0, 1)))->toBe(json_encode($a->messages))->and(json_encode(array_slice($c->messages, 0, 3)))->toBe(json_encode($b->messages))
        ->and(json_encode([$c->system, $c->tools]))->toBe(json_encode([$a->system, $a->tools]));
    Http::assertSent(fn ($q) => $q->hasHeader('x-api-key', 'sk-ant-pretend-key-9876') && $q->hasHeader('anthropic-version', '2026-10-21'));
    expect(AiUsage::where('question', true)->count())->toBe(2)->and(AiUsage::first()->looked)->toBe('find_records: task');
});

test('empty input goes back as an object', function () {
    connected();
    Http::fake([API => Http::sequence()->push(reply([look('system_health')], 'tool_use'))->push(reply('All fine.'))]);
    talk(boss(), 'Is everything fine?');
    expect(Http::recorded()[1][0]->body())->toContain('"input":{}');
});

test('several look-ups are answered together, and a failed one says so', function () {
    connected();
    Http::fake([API => Http::sequence()->push(reply([look('system_health'), look('read_record', ['kind' => 'task', 'id' => 99], 'toolu_2')], 'tool_use'))->push(reply('Done.'))]);
    talk(boss(), 'Look');
    $back = sent()[1]->messages[2]->content;
    expect(array_column($back, 'tool_use_id'))->toBe(['toolu_1', 'toolu_2'])->and($back[0])->not->toHaveProperty('is_error')->and($back[1]->is_error)->toBeTrue();
});

test('it cannot look things up forever', function () {
    connected();
    Http::fake([API => Http::response(reply([look('system_health')], 'tool_use'))]);
    $u = boss();
    $id = $this->actingAs($u)->postJson('/admin/assistant/ask', ['text' => 'Loop'])->json('chat');
    foreach (range(1, 8) as $i) {
        $this->postJson("/admin/assistant/$id/step")->assertOk();
    }
    expect(sent()[6])->not->toHaveProperty('tool_choice')->and(sent()[7]->tool_choice->type)->toBe('none');
});

test('declined and cut answers are told and leave the conversation usable', function () {
    connected();
    Http::fake([API => Http::sequence()->push(reply([], 'refusal'))->push(reply('Part', 'max_tokens'))->push(reply('Fine'))]);
    $u = boss();
    $r = talk($u, 'One');
    expect($r->json('html'))->toContain('declined to answer');
    $r = talk($u, 'Two', $r->json('chat'));
    expect($r->json('html'))->toContain('too long and stops here');
    expect(talk($u, 'Three', $r->json('chat'))->json('html'))->toContain('Fine')->and(AiMessage::where('role', 'assistant')->count())->toBe(2);
});

test('a look-up in a cut answer is not run, and is closed before the next question', function () {
    connected();
    Http::fake([API => Http::sequence()->push(reply([look('draft_task', ['title' => 'Half'])], 'max_tokens'))->push(reply('Fine'))]);
    $u = boss();
    $r = talk($u, 'One');
    talk($u, 'Two', $r->json('chat'));
    $m = sent()[1]->messages;
    expect(AiDraft::count())->toBe(0)->and($m[2]->content[0]->type)->toBe('tool_result')->and($m[2]->content[0]->is_error)->toBeTrue()->and($m[2]->content[2]->text)->toBe('Two');
});

test('text of outsiders cannot lead anyone away', function () {
    $html = AiTalk::html("[bad](https://evil.test/x) ![p](https://evil.test/p.png) <script>alert(1)</script> [js](javascript:alert(1)) [ok](/admin/work/tasks/4/edit) [two](//evil.test) https://evil.test/auto\n\n| a | b |\n|---|---|\n| 1 | 2 |");
    expect($html)->not->toContain('href="http')->not->toContain('href="//')->not->toContain('<img')->not->toContain('<script')->not->toContain('javascript:')->toContain('<a href="/admin/work/tasks/4/edit"')->toContain('<table>');
});

/* ── Cost ── */

test('the cost is worked out from what was really used', function () {
    connected();
    Http::fake([API => Http::response(reply('Hi', 'end_turn', ['input_tokens' => 1000, 'cache_creation_input_tokens' => 2000, 'cache_read_input_tokens' => 10000, 'output_tokens' => 500]))]);
    talk(boss(), 'Hi');
    // 1000 x 4 + 2000 x 5 + 10000 x 0.2 + 500 x 20, per million
    expect(AiUsage::first()->cost)->toBe(0.026)->and(AiUsage::first()->state)->toBe('done');
});

test('nothing is sent when it could go past the monthly limit', function () {
    connected();
    Http::fake([API => Http::response(reply('Hi'))]);
    Setting::set('assistant_budget', '1');
    AiUsage::create(['user_name' => 'x', 'model' => 'x', 'cost' => 0.8, 'state' => 'done']);
    $u = boss();
    talk($u, 'Hi')->assertStatus(422)->assertJsonFragment(['message' => 'The monthly limit for the assistant is reached. It works again next month, or when an administrator raises the limit.']);
    Http::assertNothingSent();
    $this->travel(1)->months();
    expect(Ai::spent())->toBe(0.0);
});

test('calls that are still running count with the most they can cost', function () {
    connected();
    $during = null;
    Http::fake([API => function () use (&$during) {
        $during = Ai::spent();

        return Http::response(reply('Hi'));
    }]);
    talk(boss(), 'Hi');
    expect($during)->toBeGreaterThan(0.32)->and(Ai::spent())->toBeLessThan(0.01);
});

test('questions per day are limited for each person, and unanswered ones do not count', function () {
    connected();
    Setting::set('assistant_daily', '1');
    Http::fake([API => Http::sequence()->push(['error' => ['type' => 'overloaded_error']], 529)->push(['error' => ['type' => 'overloaded_error']], 529)->push(reply('Hi'))->push(reply('Hi'))]);
    $u = boss();
    $r = talk($u, 'Hi')->assertStatus(422);
    $id = AiChat::first()->id;
    $this->postJson("/admin/assistant/$id/step")->assertOk();
    $this->postJson('/admin/assistant/ask', ['text' => 'More'])->assertStatus(422);
    $this->actingAs($u)->get('/admin/assistant')->assertOk()->assertSee('used all your questions');
    talk(boss(), 'Hi')->assertOk();
});

test('problems of the AI service are told in plain words', function (int $status, string $type, string $say, string $note) {
    connected();
    Http::fake([API => Http::response(['error' => ['type' => $type, 'message' => 'Raw text']], $status)]);
    $r = talk(boss(), 'Hi')->assertStatus(422);
    expect($r->json('message'))->toContain($say)->not->toContain('Raw text')->and(Integration::for('assistant')->last_error)->toContain($note)->and(Ai::spent())->toBe(0.0)->and(AiChat::first()->open)->toBeTrue();
})->with([[401, 'authentication_error', 'could not answer', 'does not accept the key'], [402, 'billing_error', 'could not answer', 'no credit'], [429, 'rate_limit_error', 'busy', 'Too many'], [500, 'api_error', 'busy', 'problem'], [400, 'invalid_request_error', 'could not answer', 'error 400']]);

test('a lost answer counts as paid, a failed connection does not', function () {
    connected();
    $say = 'cURL error 28: Operation timed out after 170001 milliseconds';
    Http::fake([API => function () use (&$say) {
        throw new ConnectionException($say);
    }]);
    talk(boss(), 'Hi')->assertStatus(422);
    $lost = Ai::spent();
    $say = 'cURL error 6: Could not resolve host';
    talk(boss(), 'Hi')->assertStatus(422);
    expect($lost)->toBeGreaterThan(0.3)->and(Ai::spent())->toBe($lost);
});

test('two steps of one conversation do not run at once', function () {
    connected();
    $u = boss();
    $id = $this->actingAs($u)->postJson('/admin/assistant/ask', ['text' => 'Hi'])->json('chat');
    Cache::lock("assistant-$id", 60)->get();
    $this->postJson("/admin/assistant/$id/step")->assertStatus(422);
    Http::assertNothingSent();
});

/* ── Drafts ── */

function draftOf(User $u, string $tool, array $in): AiDraft
{
    $r = found($u, $tool, $in);
    expect($r['bad'])->toBeFalse($r['text']);

    return AiDraft::latest('id')->first();
}

test('a task draft becomes a task only by the button, once', function () {
    $u = boss();
    $p = Project::create(['name' => 'Shop', 'status' => 'active']);
    $d = draftOf($u, 'draft_task', ['title' => 'Call the printer', 'project_id' => $p->id, 'priority' => 'high', 'due_date' => '2027-01-15', 'person' => $u->name]);
    expect(Task::count())->toBe(0);
    $this->actingAs($u)->put("/admin/assistant/drafts/$d->id", ['do' => 'accept'])->assertRedirect(Task::first()->activityUrl());
    $t = Task::first();
    expect([$t->title, $t->project_id, $t->priority, $t->assigned_to])->toBe(['Call the printer', $p->id, 'high', $u->id])->and($d->fresh()->status)->toBe('done');
    $this->put("/admin/assistant/drafts/$d->id", ['do' => 'accept']);
    expect(Task::count())->toBe(1);
    $this->assertDatabaseHas('audit_logs', ['action' => 'ai_draft_accepted']);
});

test('documents are created as drafts', function () {
    $u = boss();
    $c = Client::create(['name' => 'Acme', 'email' => 'a@acme.test']);
    $d = draftOf($u, 'draft_document', ['type' => 'proposal', 'title' => 'New site', 'client_id' => $c->id, 'client_name' => 'acme', 'currency' => 'PKR', 'items' => [['name' => 'Design', 'qty' => 2, 'price' => 500]], 'sections' => [['heading' => 'Scope', 'body' => 'All']]]);
    $this->actingAs($u)->put("/admin/assistant/drafts/$d->id", ['do' => 'accept'])->assertRedirect();
    $doc = Document::first();
    expect([$doc->status, $doc->type, $doc->client_id, (float) $doc->total])->toBe(['draft', 'proposal', $c->id, 1000.0]);
    $this->get($doc->activityUrl())->assertOk()->assertSee('Scope');
});

test('emails and pages open in their form and are not sent or saved', function () {
    Illuminate\Support\Facades\Mail::fake();
    $u = boss();
    $c = Client::create(['name' => 'Acme', 'email' => 'a@acme.test']);
    $d = draftOf($u, 'draft_email', ['client_id' => $c->id, 'subject' => 'Your new site', 'message' => "Hello,\n\nit is ready."]);
    $this->actingAs($u)->followingRedirects()->put("/admin/assistant/drafts/$d->id", ['do' => 'accept'])->assertOk()->assertSee('Your new site')->assertSee('it is ready.');
    Illuminate\Support\Facades\Mail::assertNothingOutgoing();
    $d = draftOf($u, 'draft_article', ['type' => 'page', 'title' => 'Meeting of Monday', 'body' => 'We agreed on blue.']);
    $n = KnowledgeItem::count();
    $this->actingAs($u)->followingRedirects()->put("/admin/assistant/drafts/$d->id", ['do' => 'accept'])->assertOk()->assertSee('Meeting of Monday')->assertSee('We agreed on blue.');
    expect(KnowledgeItem::count())->toBe($n);
});

test('drafts are checked again with the rights of the moment, and belong to one person', function () {
    $m = member(['assistant.view', 'tasks.view', 'tasks.create']);
    $d = draftOf($m, 'draft_task', ['title' => 'Mine']);
    $this->actingAs(boss())->put("/admin/assistant/drafts/$d->id", ['do' => 'accept'])->assertNotFound();
    $m->accessRole->update(['permissions' => ['assistant.view', 'tasks.view']]);
    $this->actingAs($m->fresh())->put("/admin/assistant/drafts/$d->id", ['do' => 'accept'])->assertForbidden();
    expect(Task::count())->toBe(0)->and($d->fresh()->status)->toBe('waiting');
    $this->put("/admin/assistant/drafts/$d->id", ['do' => 'drop'])->assertRedirect();
    expect($d->fresh()->status)->toBe('dropped');
});

test('a draft cannot point to work the person may not see', function () {
    $m = member(['assistant.view', 'tasks.view', 'tasks.create', 'projects.view'], ['projects' => 'assigned', 'tasks' => 'assigned']);
    $p = Project::create(['name' => 'Hidden', 'status' => 'active']);
    expect(found($m, 'draft_task', ['title' => 'x', 'project_id' => $p->id])['bad'])->toBeTrue()->and(AiDraft::count())->toBe(0);
});

test('drafts are shown with a button', function () {
    connected();
    Http::fake([API => Http::sequence()->push(reply([look('draft_task', ['title' => 'Call <b>Bob</b>'])], 'tool_use'))->push(reply('The draft is ready.'))]);
    $r = talk($u = boss(), 'Make a task');
    expect($r->json('html'))->toContain('Create this task')->toContain('Call &lt;b&gt;Bob');
    $this->get($r->json('url'))->assertOk()->assertSee('Draft, not saved');
});

/* ── Privacy ── */

test('conversations are private and saved encrypted', function () {
    connected();
    Http::fake([API => Http::response(reply('Secret answer'))]);
    $u = member(['assistant.view']);
    $id = talk($u, 'Private question')->json('chat');
    $this->get("/admin/assistant/$id")->assertOk()->assertSee('Secret answer');
    $this->actingAs(boss());
    $this->get("/admin/assistant/$id")->assertNotFound();
    $this->postJson("/admin/assistant/$id/step")->assertNotFound();
    $this->postJson('/admin/assistant/ask', ['text' => 'x', 'chat' => $id])->assertNotFound();
    $this->delete("/admin/assistant/$id")->assertNotFound();
    $this->get('/admin/assistant/settings')->assertOk()->assertDontSee('Private question')->assertSee($u->name);
    $raw = json_encode([DB::table('ai_chats')->get(), DB::table('ai_messages')->get()]);
    expect($raw)->not->toContain('Private question')->not->toContain('Secret answer');
    $this->actingAs($u)->delete("/admin/assistant/$id")->assertRedirect();
    expect(AiMessage::count())->toBe(0)->and(AiUsage::count())->toBe(1);
});

test('changed rights close a conversation and hide it', function () {
    connected();
    Http::fake([API => Http::response(reply('Tasks answer'))]);
    $m = member(['assistant.view', 'tasks.view']);
    $id = talk($m, 'My tasks please')->json('chat');
    $m->accessRole->update(['permissions' => ['assistant.view']]);
    $this->actingAs($m->fresh())->get("/admin/assistant/$id")->assertOk()->assertDontSee('Tasks answer')->assertDontSee('My tasks please')->assertSee('so it is closed');
    $this->postJson('/admin/assistant/ask', ['text' => 'More', 'chat' => $id])->assertStatus(422);
});

test('a very long conversation has to start again', function () {
    connected();
    Http::fake([API => Http::response(reply('Hi', 'end_turn', ['input_tokens' => 95000]))]);
    $id = talk($u = boss(), 'Hi')->json('chat');
    $this->postJson('/admin/assistant/ask', ['text' => 'More', 'chat' => $id])->assertStatus(422);
    $this->get("/admin/assistant/$id")->assertOk()->assertSee('very long');
});

/* ── Settings ── */

test('the key is tried first, saved encrypted and never shown', function () {
    $u = boss();
    Http::fake([API => Http::sequence()->push(['error' => ['type' => 'authentication_error']], 401)->push(['id' => 'claude-opus-5-6'])]);
    $data = ['token' => 'sk-ant-brand-new-1234', 'model' => 'claude-opus-5-6', 'budget' => 25, 'daily' => 30];
    $this->actingAs($u)->from('/admin/assistant/settings')->put('/admin/assistant/settings', $data)->assertSessionHas('error')->assertSessionMissing('_old_input.token');
    expect(Ai::ready())->toBeFalse();
    $this->put('/admin/assistant/settings', $data)->assertSessionHas('success');
    expect(Ai::ready())->toBeTrue()->and(Ai::budget())->toBe(25.0)->and(Ai::daily())->toBe(30);
    $this->get('/admin/assistant/settings')->assertOk()->assertDontSee('sk-ant-brand-new')->assertSee('ends in 1234');
    expect(json_encode([DB::table('integrations')->get(), DB::table('audit_logs')->get(), DB::table('settings')->get()]))->not->toContain('brand-new');
    $this->get('/admin/integrations')->assertOk()->assertSee('AI assistant');
    $this->delete('/admin/assistant/settings');
    expect(Ai::ready())->toBeFalse()->and(Integration::for('assistant')->get('token'))->toBeNull();
});

test('wrong limits are refused', function (array $bad) {
    $this->actingAs(boss())->put('/admin/assistant/settings', $bad + ['model' => 'claude-opus-5-6', 'budget' => 10, 'daily' => 10])->assertSessionHasErrors(array_key_first($bad));
})->with([[['budget' => 0]], [['budget' => 5000]], [['daily' => 0]], [['model' => 'gpt']]]);

test('only people with the right reach it', function () {
    $this->get('/admin/assistant')->assertRedirect();
    $this->actingAs(member(['tasks.view']))->get('/admin/assistant')->assertForbidden();
    $m = member(['assistant.view']);
    $this->actingAs($m)->get('/admin/assistant')->assertOk()->assertSee('An administrator has to connect it first');
    $this->get('/admin/assistant/settings')->assertForbidden();
    $this->put('/admin/assistant/settings', [])->assertForbidden();
    $this->delete('/admin/assistant/settings')->assertForbidden();
    $this->postJson('/admin/assistant/ask', ['text' => 'Hi'])->assertStatus(422);
});

test('old conversations are deleted, the cost log stays', function () {
    $u = boss();
    $old = AiChat::create(['user_id' => $u->id, 'title' => 'a', 'model' => 'x', 'shape' => 'x', 'rights' => 'x']);
    $new = AiChat::create(['user_id' => $u->id, 'title' => 'b', 'model' => 'x', 'shape' => 'x', 'rights' => 'x']);
    AiUsage::create(['user_name' => 'x', 'model' => 'x', 'chat_id' => $old->id, 'cost' => 1]);
    DB::table('ai_chats')->where('id', $old->id)->update(['updated_at' => now()->subDays(91)]);
    Jobs::run('clean-up');
    expect(AiChat::pluck('id')->all())->toBe([$new->id])->and(AiUsage::count())->toBe(1);
});

test('the change of the database can be taken back', function () {
    connected();
    Setting::set('assistant_budget', '5');
    $m = require database_path('migrations/2027_01_08_000000_create_assistant_tables.php');
    $m->down();
    expect(Schema::hasTable('ai_chats'))->toBeFalse()->and(Integration::where('key', 'assistant')->exists())->toBeFalse()->and(Setting::where('key', 'like', 'assistant_%')->exists())->toBeFalse();
    $m->up();
    expect(Schema::hasTable('ai_usages'))->toBeTrue();
});
