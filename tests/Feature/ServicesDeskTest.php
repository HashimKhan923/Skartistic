<?php

use App\Models\{Approval, AuditLog, Client, Contract, Document, Engagement, Expense, JournalEntry, LedgerAccount, Project, Renewal, Setting, Vendor};
use App\Support\{Finance, Ledger, Maintenance, Outsourcing, Reports};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Cache, DB, Http, Storage};

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake();
    $this->travelTo(Carbon::parse('2027-01-10 09:00'));
    $this->actingAs($this->boss = boss());
    $this->client = Client::create(['name' => 'Acme', 'email' => 'secret@acme.test']);
    $this->project = Project::create(['name' => 'Shop', 'client_id' => $this->client->id, 'contract_value' => 300000]);
    $this->bank = LedgerAccount::create(['name' => 'Bank', 'group' => 'asset', 'kind' => 'bank', 'currency' => 'PKR']);
});

afterEach(function () {
    expect(DB::table('journal_lines')->groupBy('entry_id', 'currency')->havingRaw('abs(sum(debit) - sum(credit)) > 0.001')->select('entry_id')->get())->toBeEmpty();
});

function contractForm(array $over = []): array
{
    return $over + ['title' => 'Website care', 'client_id' => test()->client->id, 'website' => 'acme.test', 'currency' => 'PKR', 'amount' => 10000, 'cycle' => 'monthly', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'bill_from' => '2027-01-01', 'due_days' => 7, 'lead_days' => 0, 'invoicing' => 'issue'];
}

function contract(array $over = []): Contract
{
    test()->post('/admin/maintenance', contractForm($over))->assertSessionHasNoErrors()->assertRedirect();

    return Contract::latest('id')->first();
}

function renewal(array $over = []): Renewal
{
    return Renewal::create($over + ['name' => 'acme.test', 'type' => 'domain', 'client_id' => test()->client->id, 'expires_on' => '2027-02-01', 'cost' => 4500]);
}

function confirmRenewal(Renewal $r, array $over = [])
{
    return test()->post("/admin/renewals/$r->id/confirm", $over + ['from_date' => $r->expires_on->toDateString(), 'to_date' => '2028-02-01', 'renewed_on' => '2027-01-10', 'cost' => 4800, 'confirmation' => 'provider', 'reference' => 'ORD-9', 'sure' => 1]);
}

function outside(float $cost = 100000, bool $start = true): Engagement
{
    $e = Engagement::create(['title' => 'Illustrations', 'project_id' => test()->project->id, 'vendor_id' => Vendor::firstOrCreate(['name' => 'Pixel Studio'], ['type' => 'agency'])->id, 'agreed_cost' => $cost, 'start_date' => '2027-01-05', 'deadline' => '2027-02-05']);
    $start && Outsourcing::move($e, 'started');

    return $e->fresh();
}

function payOut(Engagement $e, float $amount)
{
    return test()->post("/admin/finance/expenses/{$e->expense->id}/pay", ['account_id' => test()->bank->id, 'amount' => $amount, 'date' => '2027-01-10', 'method' => 'bank', 'request_key' => uniqid()]);
}

/* ── Contracts ── */

it('bills each month by itself, so one payment never settles the year', function () {
    $c = contract();
    expect($c->periods)->toHaveCount(12)->and((float) $c->periods->sum('amount'))->toBe(120000.0)->and($c->periods->last()->ends_on->toDateString())->toBe('2027-12-31');
    $invoice = $c->periods->first()->document;
    expect($invoice->status)->toBe('pending')->and((float) $invoice->total)->toBe(10000.0)->and($invoice->client_id)->toBe($this->client->id)->and(Document::count())->toBe(1);
    Finance::receive(['account_id' => $this->bank->id, 'amount' => 10000, 'date' => '2027-01-10'], [$invoice->id => 10000]);
    $c = $c->fresh();
    expect($c->status)->toBe('active')->and($c->periods[0]->state[0])->toBe('Paid')->and($c->periods[1]->state[0])->toBe('Scheduled')->and($c->unpaid)->toHaveCount(11);
    $this->get("/admin/maintenance/$c->id")->assertOk()->assertSee('1 of 12')->assertSee('8 Feb 2027');
});

it('makes the next invoice once, however often the job runs', function () {
    contract();
    $this->travelTo(Carbon::parse('2027-02-01 00:20'));
    auth()->logout();
    foreach (range(1, 3) as $i) {
        $this->artisan('business:daily')->assertSuccessful();
    }
    expect(Document::count())->toBe(2)->and(Document::latest('id')->first()->issue_date->toDateString())->toBe('2027-02-01')->and(Document::latest('id')->first()->created_by)->toBe($this->boss->id)
        ->and(AuditLog::where('subject_type', 'document')->latest('id')->first()->user_name)->toBe('System');
    $this->travelTo(Carbon::parse('2027-04-15 00:20')); // the job was off for a while
    Finance::daily();
    expect(Document::count())->toBe(4);
});

it('supports every cycle and keeps the end of the month', function (string $cycle, array $more, int $count, string $second) {
    $c = contract(['cycle' => $cycle, 'invoicing' => 'draft', 'start_date' => '2027-01-31', 'bill_from' => '2027-01-31', 'end_date' => '2028-01-30'] + $more);
    expect($c->periods)->toHaveCount($count)->and($c->periods[1]->starts_on->toDateString() ?? '')->toBe($second);
})->with([['monthly', [], 12, '2027-02-28'], ['quarterly', [], 4, '2027-04-30'], ['half', [], 2, '2027-07-31'], ['custom', ['every' => 2, 'unit' => 'month'], 6, '2027-03-31'], ['custom', ['every' => 6, 'unit' => 'week'], 9, '2027-03-14']]);

it('starts a running contract at the first period that was not billed yet, with an early draft', function () {
    $c = contract(['start_date' => '2026-03-01', 'bill_from' => '2027-02-01', 'end_date' => null, 'invoicing' => 'draft', 'lead_days' => 25, 'tax' => 10]);
    expect($c->periods->first()->starts_on->toDateString())->toBe('2027-02-01')->and($c->periods->count())->toBeGreaterThan(10);
    $doc = $c->periods->first()->document;
    expect($doc->status)->toBe('draft')->and((float) $doc->total)->toBe(11000.0)->and($doc->due_date->toDateString())->toBe('2027-02-08')->and(JournalEntry::where('type', 'invoice')->count())->toBe(0);
    expect(collect($this->getJson('/admin/notifications')->json('items'))->pluck('key'))->toContain("draft-$doc->id");
});

it('applies a new amount or cycle only to periods without an invoice', function () {
    $c = contract();
    $this->put("/admin/maintenance/$c->id", contractForm(['amount' => 12000]))->assertSessionHasNoErrors();
    $c = $c->fresh();
    expect((float) $c->periods[0]->amount)->toBe(10000.0)->and((float) $c->periods[1]->amount)->toBe(12000.0)->and($c->periods)->toHaveCount(12);
    $this->put("/admin/maintenance/$c->id", contractForm(['amount' => 36000, 'cycle' => 'quarterly']));
    $c = $c->fresh();
    expect($c->periods->map(fn ($p) => $p->starts_on->toDateString())->all())->toBe(['2027-01-01', '2027-02-01', '2027-05-01', '2027-08-01', '2027-11-01'])->and($c->periods->last()->ends_on->toDateString())->toBe('2027-12-31');
    $this->put("/admin/maintenance/$c->id", contractForm(['start_date' => '2026-12-01']))->assertSessionHas('error');
    $this->put("/admin/maintenance/$c->id", contractForm(['currency' => 'USD']))->assertSessionHas('error');
    expect($c->fresh()->currency)->toBe('PKR');
});

it('does not bill a pause, ends cleanly and can be extended', function () {
    $c = contract();
    $go = fn ($s) => $this->post("/admin/maintenance/$c->id/status", ['status' => $s]);
    $go('paused');
    $this->travelTo(Carbon::parse('2027-03-15'));
    Finance::daily();
    expect(Document::count())->toBe(1);
    $go('active');
    expect($c->fresh()->periods[1]->skipped)->toBe('The contract was paused')->and($c->fresh()->periods[2]->skipped)->not->toBeNull()->and(Document::count())->toBe(1);
    $go('ended');
    $c = $c->fresh();
    expect($c->status)->toBe('ended')->and($c->periods)->toHaveCount(3)->and($c->end_date->toDateString())->toBe('2027-03-15');
    $go('active')->assertSessionHasNoErrors();
    $this->put("/admin/maintenance/$c->id", contractForm(['end_date' => '2027-12-31']));
    expect($c->fresh()->status)->toBe('active')->and($c->fresh()->periods->last()->ends_on->toDateString())->toBe('2027-12-31');
    $this->travelTo(Carbon::parse('2028-01-02'));
    Finance::daily();
    expect($c->fresh()->status)->toBe('ended');
});

it('never brings a deleted invoice back by itself', function () {
    $c = contract(['invoicing' => 'draft']);
    $doc = $c->periods->first()->document;
    $this->delete("/admin/documents/invoice/$doc->id")->assertRedirect();
    Finance::daily();
    $first = $c->fresh()->periods->first();
    expect(Document::count())->toBe(0)->and($first->skipped)->toContain('was deleted');
    $url = "/admin/maintenance/$c->id/periods/$first->id";
    $this->post($url, ['do' => 'restore']);
    $this->post($url, ['do' => 'invoice'])->assertSessionHas('success');
    $this->post($url, ['do' => 'invoice'])->assertSessionHas('error');
    $this->post($url, ['do' => 'skip', 'reason' => 'x'])->assertSessionHas('error');
    expect(Document::count())->toBe(1);
    $this->delete("/admin/maintenance/$c->id")->assertSessionHas('error');
    $this->delete("/admin/work/clients/{$this->client->id}")->assertSessionHas('error');
});

/* ── Renewals ── */

it('reminds at each step, once, and starts over after the renewal', function () {
    $r = renewal();
    $keys = fn () => collect($this->getJson('/admin/notifications')->json('items'))->pluck('key')->filter(fn ($k) => str_starts_with($k, 'renewal-'))->values()->all();
    $seen = [];
    foreach (['2026-12-31', '2027-01-02', '2027-01-10', '2027-01-18', '2027-01-25', '2027-01-29', '2027-02-01', '2027-02-02', '2027-02-05', '2027-02-09'] as $day) {
        $this->travelTo(Carbon::parse("$day 10:00"));
        $seen[$day] = str_replace("renewal-$r->id-20270201-", '', $keys()[0] ?? '');
    }
    expect($seen)->toBe(['2026-12-31' => '', '2027-01-02' => 'd30', '2027-01-10' => 'd30', '2027-01-18' => 'd14', '2027-01-25' => 'd7', '2027-01-29' => 'd3', '2027-02-01' => 'd0', '2027-02-02' => 'late0', '2027-02-05' => 'late0', '2027-02-09' => 'late1']);
    confirmRenewal($r, ['renewed_on' => '2027-02-09'])->assertSessionHasNoErrors();
    expect($keys())->toBe([]);
    $this->travelTo(Carbon::parse('2028-01-05'));
    expect($keys())->toBe(["renewal-$r->id-20280201-d30"]);
});

it('uses the general reminder days unless a service has its own', function () {
    $this->travelTo(Carbon::parse('2026-12-10'));
    [$a, $b] = [renewal(), renewal(['name' => 'own', 'reminders' => [3]])];
    $this->put('/admin/renewals/reminders', ['reminders' => [60, -1]])->assertSessionHas('success');
    expect(Setting::get('renewal_reminders'))->toBe('[60,-1]')->and($a->fresh()->reminder)->toBe('d60')->and($b->fresh()->reminder)->toBeNull();
    $this->put('/admin/renewals/reminders', []);
    expect($a->fresh()->reminder)->toBeNull();
    $this->put('/admin/renewals/reminders', ['reminders' => [5]])->assertSessionHasErrors();
});

it('renews only on confirmation and puts the cost in the books once', function () {
    $r = renewal(['auto_renew' => true, 'project_id' => $this->project->id]);
    $this->travelTo(Carbon::parse('2027-02-03'));
    Finance::daily();
    expect($r->fresh()->expires_on->toDateString())->toBe('2027-02-01')->and($r->fresh()->badge[0])->toBe('Check the renewal');
    confirmRenewal($r, ['reference' => ''])->assertSessionHasErrors('reference');
    confirmRenewal($r, ['sure' => null])->assertSessionHasErrors('sure');
    confirmRenewal($r, ['to_date' => '2027-01-01'])->assertSessionHas('error');
    expect(Expense::count())->toBe(0);
    confirmRenewal($r)->assertSessionHasNoErrors()->assertSessionHas('success');
    confirmRenewal($r)->assertSessionHas('error'); // the same form sent twice
    $r = $r->fresh();
    $bill = Expense::sole();
    expect($r->expires_on->toDateString())->toBe('2028-02-01')->and((float) $r->cost)->toBe(4800.0)->and($r->records)->toHaveCount(1)->and($r->payment[0])->toBe('Overdue')
        ->and($bill->account->key)->toBe('domains')->and((float) $bill->balance)->toBe(4800.0)->and(JournalEntry::live()->where('expense_id', $bill->id)->count())->toBe(1);
    Finance::payExpense($bill, ['account_id' => $this->bank->id, 'amount' => 4800, 'date' => '2027-02-03']);
    expect($r->fresh()->payment[0])->toBe('Paid');
    $this->post("/admin/renewals/$r->id/undo")->assertSessionHas('error');
    Finance::void($bill->payments()->first(), 'x');
    Finance::void($bill->fresh(), 'x');
    $this->post("/admin/renewals/$r->id/undo")->assertSessionHas('success');
    expect($r->fresh()->expires_on->toDateString())->toBe('2027-02-01')->and($r->records()->count())->toBe(0);
});

it('adds no expense when the client pays the provider', function () {
    confirmRenewal($r = renewal(['paid_by' => 'client']))->assertSessionHasNoErrors();
    expect(Expense::count())->toBe(0)->and($r->fresh()->payment[0])->toBe('Client pays');
});

it('adds a provider typed by name once', function () {
    $form = ['name' => 'a.test', 'type' => 'domain', 'expires_on' => '2027-05-01', 'currency' => 'PKR', 'paid_by' => 'company', 'status' => 'active', 'cycle' => 'yearly', 'new_vendor' => 'Name Shop'];
    $this->post('/admin/renewals', $form)->assertSessionHasNoErrors();
    $this->post('/admin/renewals', ['name' => 'b.test'] + $form)->assertSessionHasNoErrors();
    expect(Vendor::where('name', 'Name Shop')->count())->toBe(1)->and(Renewal::whereNotNull('vendor_id')->count())->toBe(2)->and(Renewal::first()->unit)->toBe('year');
});

/* ── Outsourcing ── */

it('leaves 200,000 of a 300,000 contract after a 100,000 agency cost', function () {
    $e = outside();
    expect(Reports::profitability($this->project->id)[0])->toMatchArray(['contract' => 300000.0, 'outsourcing' => 100000.0, 'team' => 0.0, 'estimated' => 200000.0]);
    payOut($e, 30000)->assertSessionHas('success');
    payOut($e, 50000);
    $x = $e->fresh()->expense;
    expect((float) $x->paid)->toBe(80000.0)->and((float) $x->balance)->toBe(20000.0)->and($x->status[0])->toBe('Partly paid')->and(Expense::owed()->count())->toBe(1);
    payOut($e, 20001)->assertSessionHas('error');
    payOut($e, 20000);
    expect($e->fresh()->expense->balance)->toBe(0.0)->and($x->kind)->toBe('expense');
    $this->get("/admin/finance/vendors/$e->vendor_id/edit")->assertOk()->assertSee('100,000.00')->assertSee('Illustrations');
});

it('keeps planned work out of the books and follows changes of the agreed cost', function () {
    $e = outside(100000, false);
    expect(Expense::count())->toBe(0);
    Outsourcing::move($e, 'started');
    $form = ['title' => 'Illustrations', 'project_id' => $e->project_id, 'vendor_id' => $e->vendor_id, 'currency' => 'PKR', 'agreed_cost' => 120000, 'start_date' => '2027-01-05'];
    $this->put("/admin/outsourcing/$e->id", $form)->assertSessionHasNoErrors();
    expect((float) $e->fresh()->expense->amount)->toBe(120000.0)->and(Ledger::net(fn ($q) => $q->where('a.key', 'outsourcing')))->toBe(120000.0);
    payOut($e->fresh(), 50000);
    $this->put("/admin/outsourcing/$e->id", ['agreed_cost' => 40000] + $form)->assertSessionHas('error');
    $this->put("/admin/outsourcing/$e->id", ['vendor_id' => Vendor::create(['name' => 'Other'])->id] + $form)->assertSessionHas('error');
    expect((float) $e->fresh()->agreed_cost)->toBe(120000.0);
    // The expense follows the work, so it is not changed or cancelled by itself
    $x = $e->fresh()->expense;
    $this->get("/admin/finance/expenses/$x->id/edit")->assertRedirect();
    $this->post("/admin/finance/expenses/$x->id/void", ['reason' => 'x'])->assertSessionHas('error');
    expect($x->fresh()->state)->toBe('confirmed');
});

it('tracks reviews, revisions, progress, deliverables and the final approval', function () {
    $e = outside();
    $url = "/admin/outsourcing/$e->id";
    $this->post("$url/deliverable", ['do' => 'add', 'title' => 'Hero art']);
    $this->post("$url/deliverable", ['do' => 'tick', 'item' => $e->deliverables()->first()->id]);
    $this->post("$url/progress", ['progress' => 60, 'note' => 'Drafts in']);
    $this->post("$url/move", ['kind' => 'submitted']);
    $this->post("$url/move", ['kind' => 'started'])->assertSessionHas('error');
    $this->post("$url/move", ['kind' => 'revision'])->assertSessionHasErrors('note');
    $this->post("$url/move", ['kind' => 'revision', 'note' => 'Softer colours']);
    expect($e->fresh()->status)->toBe('revision');
    $this->post("$url/move", ['kind' => 'submitted']);
    $this->post("$url/move", ['kind' => 'approved'])->assertSessionHasErrors('kind');
    $this->post("$url/approve", ['kind' => 'approved']);
    $e = $e->fresh();
    expect($e->status)->toBe('approved')->and($e->progress)->toBe(100)->and($e->approved_by)->toBe($this->boss->id)->and($e->deliverables->first()->done_at)->not->toBeNull()
        ->and($e->updates->pluck('kind')->all())->toBe(['approved', 'submitted', 'revision', 'submitted', 'progress', 'started']);
    $this->get($url)->assertOk()->assertSee('Softer colours')->assertSee('1 revision');
});

it('cancels work at the cost that was really kept, after approval', function () {
    $e = outside();
    payOut($e, 30000);
    $this->post("/admin/outsourcing/$e->id/cancel", ['reason' => 'Stopped', 'final' => 10000])->assertSessionHas('error');
    $lead = member(['engagements.view', 'engagements.edit', 'engagements.sensitive', 'projects.view']);
    $this->actingAs($lead)->post("/admin/outsourcing/$e->id/cancel", ['reason' => 'Stopped', 'final' => 40000])->assertSessionHas('success');
    expect($e->fresh()->status)->toBe('active');
    $this->actingAs($this->boss)->post('/admin/approvals/'.Approval::sole()->id.'/decide', ['decision' => 'approve']);
    $e = $e->fresh();
    expect(Approval::sole()->status)->toBe('approved')->and($e->status)->toBe('cancelled')->and((float) $e->expense->amount)->toBe(40000.0)->and((float) $e->expense->balance)->toBe(10000.0);
    $other = outside(5000);
    $this->post("/admin/outsourcing/$other->id/cancel", ['reason' => 'Not needed']);
    expect($other->fresh()->expense->state)->toBe('void');
    $this->delete("/admin/outsourcing/$other->id")->assertSessionHas('error');
});

/* ── Pages and access ── */

it('opens every page and links the records to clients, projects, search and the dashboard', function () {
    [$c, $r, $e] = [contract(), renewal(), outside()];
    foreach (['/admin/maintenance', '/admin/maintenance?status=overdue&q=acme', '/admin/maintenance/create', "/admin/maintenance/$c->id", "/admin/maintenance/$c->id/edit", '/admin/renewals', '/admin/renewals?show=soon&type=domain&q=a', '/admin/renewals?show=expired', '/admin/renewals?show=cancelled', '/admin/renewals/create', "/admin/renewals/$r->id", "/admin/renewals/$r->id/edit",
        '/admin/outsourcing', '/admin/outsourcing?status=late&q=x', '/admin/outsourcing/create', "/admin/outsourcing/$e->id", "/admin/outsourcing/$e->id/edit", '/admin/finance/vendors', '/admin/finance/vendors/create', "/admin/finance/expenses/{$e->expense->id}", '/admin/dashboard', '/admin/access/roles/create'] as $url) {
        expect($this->get($url)->status())->toBe(200, $url);
    }
    $this->get("/admin/work/clients/{$this->client->id}/edit")->assertOk()->assertSee('Website care')->assertSee('acme.test')->assertSee('Illustrations');
    $this->get("/admin/work/projects/{$this->project->id}/edit")->assertOk()->assertSee('Illustrations');
    expect(collect($this->getJson('/admin/search?q=Website care')->json('results'))->pluck('type'))->toContain('Maintenance')->and(collect($this->getJson('/admin/search?q=illus')->json('results'))->pluck('type'))->toContain('Outsourced work')
        ->and(collect($this->getJson('/admin/search?q=acme.test')->json('results'))->pluck('type'))->toContain('Renewal');
    expect(collect($this->getJson('/admin/dashboard/data')->json('deadlines'))->pluck('kind'))->toContain('Renewal', 'Outsourced');
    $e->update(['agreed_cost' => 1]);
    expect(AuditLog::where('subject_type', 'engagement')->where('action', 'updated')->exists())->toBeTrue();
});

it('refuses people without the permission, on every address', function () {
    [$c, $r, $e] = [contract(), renewal(), outside()];
    $this->actingAs(member(['clients.view', 'projects.view', 'expenses.view', 'invoice.view']));
    foreach (['maintenance' => $c->id, 'renewals' => $r->id, 'outsourcing' => $e->id] as $path => $id) {
        foreach (["/admin/$path", "/admin/$path/create", "/admin/$path/$id", "/admin/$path/$id/edit"] as $url) {
            expect($this->get($url)->status())->toBe(403, $url);
        }
        $this->post("/admin/$path", [])->assertForbidden();
        $this->put("/admin/$path/$id", [])->assertForbidden();
        $this->delete("/admin/$path/$id")->assertForbidden();
    }
    $this->get('/admin/finance/vendors')->assertForbidden();
    confirmRenewal($r)->assertForbidden();
    $this->get("/admin/work/clients/{$this->client->id}/edit")->assertOk()->assertDontSee('Website care')->assertDontSee('Illustrations');
    expect(collect($this->getJson('/admin/search?q=illus')->json('results'))->pluck('type')->all())->toBe(['Expense'])->and(collect($this->getJson('/admin/notifications')->json('items'))->pluck('key')->reject(fn ($k) => str_starts_with($k, 'due-'))->all())->toBe([])->and($this->getJson('/admin/dashboard/data')->json('deadlines'))->toBe([]);
    // Seeing is not changing, and editing is not approving
    $this->actingAs(member(['contracts.view', 'renewals.view', 'engagements.view', 'engagements.edit', 'contracts.edit', 'contracts.sensitive']));
    confirmRenewal($r)->assertForbidden();
    $this->put('/admin/renewals/reminders', ['reminders' => [3]])->assertForbidden();
    $this->post("/admin/outsourcing/$e->id/approve", ['kind' => 'approved'])->assertForbidden();
    $this->post("/admin/maintenance/$c->id/periods/{$c->periods[1]->id}", ['do' => 'invoice'])->assertForbidden();
});

it('hides amounts from people without the sensitive permission and keeps them on save', function () {
    [$c, $r, $e] = [contract(['amount' => 13579]), renewal(['cost' => 24680]), outside(97531)];
    $this->actingAs(member(['contracts.view', 'contracts.create', 'contracts.edit', 'renewals.view', 'renewals.edit', 'engagements.view', 'engagements.edit', 'projects.view', 'vendors.view']));
    foreach (['/admin/maintenance', "/admin/maintenance/$c->id", '/admin/renewals', "/admin/renewals/$r->id", "/admin/renewals/$r->id/edit", '/admin/outsourcing', "/admin/outsourcing/$e->id", "/admin/outsourcing/$e->id/edit", "/admin/finance/vendors/$e->vendor_id/edit"] as $url) {
        $html = $this->get($url)->getContent();
        foreach (['13,579', '13579', '24,680', '24680', '97,531', '97531', 'secret@acme.test'] as $secret) {
            expect(str_contains($html, $secret))->toBeFalse("$url shows $secret");
        }
    }
    $this->get('/admin/maintenance/create')->assertForbidden();
    $this->get("/admin/maintenance/$c->id/edit")->assertForbidden();
    $this->put("/admin/outsourcing/$e->id", ['title' => 'New name', 'project_id' => $e->project_id, 'vendor_id' => $e->vendor_id, 'agreed_cost' => 1, 'start_date' => '2027-01-05'])->assertSessionHasNoErrors();
    expect((float) $e->fresh()->agreed_cost)->toBe(97531.0)->and($e->fresh()->title)->toBe('New name');
    confirmRenewal($r, ['cost' => 1])->assertSessionHasNoErrors();
    expect((float) Expense::latest('id')->first()->amount)->toBe(24680.0);
});

it('limits people with assigned access to their own projects', function () {
    [$c, $r, $e] = [contract(['project_id' => $this->project->id]), renewal(['project_id' => $this->project->id]), outside()];
    $other = Project::create(['name' => 'Hidden project']);
    $far = Engagement::create(['title' => 'Far', 'project_id' => $other->id, 'vendor_id' => $e->vendor_id, 'start_date' => '2027-01-05']);
    $who = member(['projects.view', 'contracts.view', 'renewals.view', 'engagements.view', 'engagements.create', 'engagements.edit', 'vendors.view'], array_fill_keys(['projects', 'contracts', 'renewals', 'engagements'], 'assigned'));
    $this->actingAs($who);
    $this->get("/admin/outsourcing/$e->id")->assertNotFound();
    $this->actingAs($this->boss);
    $this->project->members()->attach($who->id);
    $this->actingAs($who->fresh());
    foreach (["/admin/outsourcing/$e->id", "/admin/maintenance/$c->id", "/admin/renewals/$r->id"] as $url) {
        $this->get($url)->assertOk();
    }
    $this->get("/admin/outsourcing/$far->id")->assertNotFound();
    $this->get('/admin/outsourcing')->assertDontSee('Far<', false);
    $this->post('/admin/outsourcing', ['title' => 'x', 'project_id' => $other->id, 'vendor_id' => $e->vendor_id, 'start_date' => '2027-01-05'])->assertSessionHasErrors('project_id');
});

it('protects files on contracts, renewals, outsourced work and third parties', function () {
    Storage::fake('local');
    $e = outside();
    foreach (['contract' => contract()->id, 'renewal' => renewal()->id, 'engagement' => $e->id, 'vendor' => $e->vendor_id] as $type => $id) {
        $this->actingAs($this->boss)->post("/admin/files/$type/$id", ['file' => UploadedFile::fake()->create('deal.pdf', 5, 'application/pdf'), 'category' => 'contract'])->assertSessionHasNoErrors();
        $file = App\Models\File::latest('id')->first();
        $this->get("/admin/files/$file->uuid")->assertOk();
        $this->actingAs(member([$type.'s.view']))->get("/admin/files/$file->uuid")->assertForbidden();
        $this->actingAs(member(['clients.view']))->get("/admin/files/$file->uuid")->assertNotFound();
    }
});

it('reports whether scheduled jobs really run', function () {
    $note = fn () => collect($this->getJson('/admin/dashboard/data')->json('system'))->firstWhere('label', 'Scheduled jobs');
    expect($note()['ok'])->toBeFalse()->and($note()['note'])->toContain('add the cron job');
    contract();
    $this->travelTo(Carbon::parse('2027-02-01 00:15:00'));
    $this->artisan('schedule:run')->assertSuccessful();
    expect($note()['ok'])->toBeTrue()->and($note()['note'])->toContain('00:15')->and(Document::count())->toBe(2);
    $this->travel(2)->hours();
    expect($note()['ok'])->toBeFalse()->and($note()['note'])->toContain('Stopped');
});

it('gives existing roles their share when the update runs', function () {
    $migration = require database_path('migrations/2026_12_30_000000_create_services_tables.php');
    $migration->down();
    $role = App\Models\Role::create(['name' => 'Buyer', 'permissions' => ['expenses.view', 'expenses.create'], 'scopes' => []]);
    $migration->up();
    expect($role->fresh()->permissions)->toBe(['expenses.view', 'expenses.create', 'vendors.view', 'vendors.create'])
        ->and(App\Models\Role::where('name', 'Finance')->first()->permissions)->toContain('contracts.create', 'vendors.edit')->and(App\Models\Role::where('name', 'Developer')->first()->permissions)->not->toContain('contracts.view', 'engagements.view');
});
