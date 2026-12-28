<?php

use App\Models\{Approval, AuditLog, Client, ComplianceItem, Document, Expense, JournalEntry, LedgerAccount, Payment, Project, Role, User, Vendor};
use App\Support\{Finance, Ledger, Reports};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Http, Storage};

uses(RefreshDatabase::class);

beforeEach(fn () => Http::fake());

/** A small company with something on every page. */
function books(): array
{
    test()->actingAs($boss = boss());
    $bank = LedgerAccount::create(['name' => 'Main bank', 'group' => 'asset', 'kind' => 'bank', 'currency' => 'PKR', 'opening_balance' => 987654, 'opening_date' => today()->subMonths(2)]);
    $client = Client::create(['name' => 'Acme']);
    $project = Project::create(['name' => 'Shop', 'client_id' => $client->id, 'contract_value' => 300000]);
    $invoice = invoiceFor($project, ['client_id' => $client->id, 'due_date' => today()->subDays(3), 'issue_date' => today()->subDays(9)]);
    $payment = Finance::receive(['account_id' => $bank->id, 'amount' => 50000, 'date' => today()->toDateString(), 'client_id' => $client->id, 'reference' => 'WIRE-77'], [$invoice->id => 40000]);
    Finance::adjustInvoice($invoice, ['kind' => 'credit', 'amount' => 65, 'date' => today()->toDateString(), 'reason' => 'Rounding']);
    $vendor = Vendor::create(['name' => 'Pixel Studio']);
    $expense = Expense::create(['title' => 'Server bill', 'account_id' => Ledger::account('hosting')->id, 'vendor_id' => $vendor->id, 'project_id' => $project->id, 'amount' => 500, 'date' => today()->subDay(), 'due_date' => today()->subDay(), 'repeat_every' => 'monthly']);
    $person = User::factory()->create(['name' => 'Private Person']);
    $salary = Expense::create(['kind' => 'team', 'title' => 'Secret salary', 'account_id' => Ledger::account('team')->id, 'user_id' => $person->id, 'pay_type' => 'salary', 'amount' => 61234, 'date' => today()]);
    Finance::payExpense($salary, ['account_id' => $bank->id, 'amount' => 61234, 'date' => today()->toDateString()]);
    $asset = Finance::addAsset(['how' => 'owned', 'name' => 'Laptop', 'condition' => 'good', 'currency' => 'PKR', 'price' => 900, 'purchased_on' => today()->subMonths(3), 'life_months' => 9, 'salvage' => 0]);
    $item = ComplianceItem::create(['title' => 'Tax return', 'category' => 'income_tax', 'due_date' => today()]);

    return compact('boss', 'bank', 'client', 'project', 'invoice', 'payment', 'vendor', 'expense', 'salary', 'asset', 'item');
}

it('opens every finance page', function () {
    $b = books();
    $f = '/admin/finance';
    $entry = JournalEntry::first()->id;
    foreach ([$f, "$f?period=today", "$f?period=custom&from=2026-01-01&to=2026-12-31", "$f/accounts", "$f/accounts/{$b['bank']->id}?period=year", "$f/accounts/{$b['bank']->id}/reconcile", "$f/ledger", "$f/ledger?q=TXN-000001&type=opening&account={$b['bank']->id}", "$f/ledger/$entry", "$f/transfer", "$f/manual-entry",
        "$f/income", "$f/income?show=credit", "$f/income?show=refunds", "$f/income?show=void", "$f/income?q=INV", "$f/income/{$b['payment']->id}", "$f/income/create", "$f/income/create?client={$b['client']->id}", "$f/income/create?invoice={$b['invoice']->id}", "$f/receivables", "$f/receivables?due=week&q=a", "$f/invoices/{$b['invoice']->id}",
        "$f/expenses", "$f/expenses?status=owed&q=server", "$f/expenses?status=paid", "$f/expenses?status=repeating", "$f/expenses/create", "$f/expenses/create?compliance={$b['item']->id}", "$f/expenses/{$b['expense']->id}", "$f/expenses/{$b['expense']->id}/edit", "$f/payables", "$f/payables?status=overdue",
        "$f/team", "$f/team/create", "$f/team/{$b['salary']->id}", "$f/team/{$b['salary']->id}/edit", "$f/vendors", "$f/vendors/create", "$f/vendors/{$b['vendor']->id}/edit", "$f/budgets", "$f/assets", "$f/assets?show=gone", "$f/assets/create", "$f/assets/{$b['asset']->id}",
        "$f/compliance", "$f/compliance?status=overdue&month=2026-02", "$f/compliance/create", "$f/compliance/{$b['item']->id}", "$f/compliance/{$b['item']->id}/edit", "$f/reports",
        '/admin/dashboard', '/admin/documents/invoice', "/admin/documents/invoice/{$b['invoice']->id}/edit", "/admin/work/projects/{$b['project']->id}/edit", "/admin/work/clients/{$b['client']->id}/edit", '/admin/access/roles/create', '/admin/audit-log'] as $url) {
        expect($this->get($url)->status())->toBe(200, $url);
    }
    $this->get("$f/income?show=credit")->assertSee('RCP-0001');
    $this->get("/admin/work/projects/{$b['project']->id}/edit")->assertSee('Estimated profit')->assertSee('299,500.00');
    // Kinds of record do not open under each other's address
    $this->get("$f/expenses/{$b['salary']->id}")->assertNotFound();
    $this->get("$f/team/{$b['expense']->id}")->assertNotFound();
    $this->get("$f/accounts/".Ledger::account('receivable')->id)->assertNotFound();
});

it('shows and exports every report', function () {
    $b = books();
    foreach (array_keys(Reports::LIST) as $key) {
        $this->get("/admin/finance/reports/$key?period=year")->assertOk()->assertSee(Reports::LIST[$key][0]);
        $pdf = $this->get("/admin/finance/reports/$key/pdf?period=year")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        expect($pdf)->toStartWith('%PDF-')->toContain('%%EOF');
        file_put_contents($file = tempnam(sys_get_temp_dir(), 'x'), $this->get("/admin/finance/reports/$key/xlsx?period=year")->assertOk()->getContent());
        $zip = new ZipArchive;
        expect($zip->open($file, ZipArchive::CHECKCONS))->toBeTrue();
        for ($i = 0; $i < $zip->numFiles; $i++) {
            expect(simplexml_load_string($zip->getFromIndex($i)))->not->toBeFalse();
        }
        $zip->close();
        unlink($file);
    }
    expect(AuditLog::where('action', 'exported')->count())->toBe(count(Reports::LIST) * 2);
    $this->get('/admin/finance/reports/nothing')->assertNotFound();
});

it('keeps finance away from people without the permission', function () {
    $b = books();
    $this->actingAs(member(['clients.view', 'projects.view', 'projects.edit']));
    foreach (['', '/accounts', '/ledger', '/income', '/receivables', '/expenses', '/payables', '/team', '/vendors', '/budgets', '/assets', '/compliance', '/reports', '/reports/profit-loss/pdf', "/invoices/{$b['invoice']->id}"] as $path) {
        expect($this->get('/admin/finance'.$path)->status())->toBe(403, $path);
    }
    $this->post('/admin/finance/transfer', [])->assertForbidden();
    $this->get('/admin/dashboard')->assertOk()->assertDontSee('Finance Overview');
    $this->get("/admin/work/projects/{$b['project']->id}/edit")->assertOk()->assertDontSee('Contract value')->assertDontSee('Estimated profit');
    $this->put("/admin/work/projects/{$b['project']->id}", ['name' => 'Shop', 'status' => 'active', 'contract_value' => 1])->assertRedirect();
    expect((float) $b['project']->fresh()->contract_value)->toBe(300000.0);
});

it('keeps pay private from people who only see finance', function () {
    $b = books();
    $this->actingAs(member(['finance.view', 'finance.export', 'expenses.view', 'income.view', 'audit.view']));
    $f = '/admin/finance';
    $entry = JournalEntry::where('expense_id', $b['salary']->id)->first();
    foreach ([$f, "$f/ledger?period=year", "$f/accounts/{$b['bank']->id}", "$f/payables", "$f/expenses", "$f/reports/expenses", "$f/reports/payable", "$f/reports", '/admin/dashboard'] as $url) {
        $this->get($url)->assertOk()->assertDontSee('Secret salary')->assertDontSee('Private Person');
    }
    foreach (["$f/team", "$f/team/{$b['salary']->id}", "$f/reports/team", "$f/reports/team/pdf"] as $url) {
        $this->get($url)->assertForbidden();
    }
    $this->get("$f/ledger/$entry->id")->assertNotFound();
    expect(json_encode($this->getJson('/admin/search?q=secret')->json()).json_encode($this->getJson('/admin/notifications')->json()))->not->toContain('Secret salary');
});

it('shows account names but no balances to someone who only records payments', function () {
    $b = books();
    $this->actingAs(member(['income.view', 'income.create']));
    $this->get("/admin/finance/income/create?invoice={$b['invoice']->id}")->assertOk()->assertSee('Main bank')->assertDontSee('987,654')->assertDontSee('987654');
    $this->get("/admin/finance/accounts/{$b['bank']->id}")->assertForbidden();
    $this->delete("/admin/finance/income/{$b['payment']->id}", ['reason' => 'x'])->assertForbidden();
});

it('sends payouts, refunds, notes, manual entries and cancellations for approval', function () {
    $b = books();
    $finance = member(['finance.view', 'finance.create', 'finance.edit', 'income.view', 'income.edit', 'expenses.view', 'expenses.create', 'expenses.edit']);
    $this->actingAs($finance);
    $f = '/admin/finance';
    $money = ['account_id' => $b['bank']->id, 'date' => today()->toDateString(), 'method' => 'bank'];
    $this->post("$f/expenses/{$b['expense']->id}/pay", $money + ['amount' => 200, 'request_key' => 'a'])->assertSessionHas('success');
    $this->post("$f/invoices/{$b['invoice']->id}/refund", $money + ['amount' => 100, 'request_key' => 'b', 'reason' => 'Asked'])->assertSessionHas('success');
    $this->post("$f/invoices/{$b['invoice']->id}/notes", ['kind' => 'write_off', 'amount' => 5, 'date' => today()->toDateString(), 'reason' => 'Small'])->assertSessionHas('success');
    $this->post("$f/manual-entry", ['type' => 'other', 'date' => today()->toDateString(), 'description' => 'Owner', 'currency' => 'PKR', 'request_key' => 'c', 'lines' => [['account_id' => $b['bank']->id, 'debit' => 10], ['account_id' => Ledger::account('capital')->id, 'credit' => 10]]])->assertSessionHas('success');
    $this->delete("$f/income/{$b['payment']->id}", ['reason' => 'Bounced'])->assertSessionHas('success');
    expect(Approval::where('status', 'pending')->count())->toBe(5)->and((float) $b['expense']->fresh()->paid)->toBe(0.0)->and(JournalEntry::where('type', 'other')->count())->toBe(0);

    // Someone who may approve, but not finance, cannot; a finance approver can
    $payout = Approval::where('action', 'payout')->first();
    $this->actingAs(member(['approvals.view', 'approvals.approve']))->post("/admin/approvals/$payout->id", ['decision' => 'approve']);
    expect($payout->fresh()->status)->toBe('pending');
    $this->actingAs($b['boss']);
    foreach (Approval::where('status', 'pending')->orderBy('id')->get() as $a) {
        App\Support\Approvals::decide($a, $b['boss'], true, null);
    }
    expect((float) $b['expense']->fresh()->paid)->toBe(200.0)->and(Payment::where('kind', 'refund')->count())->toBe(1)->and(JournalEntry::where('type', 'other')->count())->toBe(1);
    // The payment has a refund on it now, so cancelling it fails and says why
    expect(Approval::where('action', 'void')->first())->status->toBe('failed')->outcome->toContain('refunded');
    expect(Approval::where('action', 'payout')->first()->status)->toBe('approved')->and(Payment::where('kind', 'out')->latest('id')->first()->created_by)->toBe($finance->id);
});

it('keeps bills and certificates private to their section', function () {
    Storage::fake('local');
    $b = books();
    $file = fn () => ['file' => UploadedFile::fake()->create('bill.pdf', 20, 'application/pdf'), 'category' => 'other'];
    foreach (['expense' => $b['expense'], 'compliance' => $b['item']] as $type => $record) {
        $this->post("/admin/files/$type/$record->id", $file())->assertSessionHasNoErrors();
        $id = $record->files()->first()->uuid;
        $this->actingAs(member(['clients.view', 'clients.download']))->get("/admin/files/$id")->assertNotFound();
        $this->actingAs(member([$record->accessSection().'.view']))->get("/admin/files/$id")->assertForbidden();
        $this->actingAs(member([$record->accessSection().'.view', $record->accessSection().'.download']))->get("/admin/files/$id")->assertOk();
        $this->actingAs($b['boss']);
    }
    $this->actingAs(member(['expenses.view', 'expenses.upload']))->post("/admin/files/expense/{$b['salary']->id}", $file())->assertNotFound();
});

it('answers the invoice editor with the reason when a change is refused', function () {
    $b = books();
    $this->putJson("/admin/documents/invoice/{$b['invoice']->id}", ['number' => $b['invoice']->number, 'client_id' => $b['client']->id, 'project_id' => $b['project']->id, 'client_name' => 'Acme', 'status' => 'draft', 'issue_date' => today()->toDateString(), 'currency' => 'PKR', 'data' => ['items' => [['name' => 'x', 'qty' => 1, 'price' => 98765]]]])
        ->assertStatus(422)->assertJsonPath('errors.rule.0', 'This invoice has payments or notes, so it cannot go back to draft or change its client or currency.');
    $this->post("/admin/documents/invoice/{$b['invoice']->id}/duplicate")->assertRedirect();
    $copy = Document::latest('id')->first();
    expect((float) $copy->received)->toBe(0.0)->and((float) $copy->adjusted)->toBe(0.0)->and($copy->status)->toBe('draft');
});

it('counts money really received on the dashboard', function () {
    $b = books();
    $money = $this->getJson('/admin/dashboard/data')->json('money.0');
    expect($money['revenue'])->toEqual(40000)->and($money['paid'])->toEqual(40000)->and($money['outstanding'])->toEqual(58700)->and($money['overdue'])->toEqual(58700);
    expect(collect($this->getJson('/admin/notifications')->json('items'))->pluck('title')->all())->toContain('Server bill', 'Tax return', $b['invoice']->number.' is overdue');
    expect(collect($this->getJson('/admin/search?q=WIRE')->json('results'))->pluck('type')->all())->toContain('Payment');
});

it('brings invoices from before the ledger along', function () {
    $this->actingAs(boss());
    $row = fn ($n, $status, $total, $cur, $paid = null) => DB::table('documents')->insert(['type' => 'invoice', 'number' => $n, 'client_name' => 'Old', 'status' => $status, 'issue_date' => '2026-03-01', 'currency' => $cur, 'total' => $total, 'paid_at' => $paid, 'data' => json_encode(['items' => [['name' => 'x', 'qty' => 1, 'price' => $total]]]), 'created_at' => now(), 'updated_at' => now()]);
    $row('OLD-1', 'paid', 1000, 'PKR', '2026-03-20 10:00:00');
    $row('OLD-2', 'pending', 700, 'PKR');
    $row('OLD-3', 'draft', 50, 'PKR');
    $row('OLD-4', 'paid', 20, 'USD', '2026-04-02 10:00:00');
    Finance::adoptExistingInvoices();
    Finance::adoptExistingInvoices();
    $open = Document::where('type', 'invoice')->pluck('status', 'number')->all();
    expect($open)->toEqual(['OLD-1' => 'paid', 'OLD-2' => 'pending', 'OLD-3' => 'draft', 'OLD-4' => 'paid']);
    expect(Payment::count())->toBe(2)->and(Payment::first()->date->toDateString())->toBe('2026-03-20')->and(LedgerAccount::money()->count())->toBe(2);
    expect(Ledger::net(fn ($q) => $q->where('a.key', 'receivable')->where('l.currency', 'PKR')))->toBe(700.0);
});

it('gives the Finance role what it needs and nothing about pay', function () {
    $role = Role::where('name', 'Finance')->firstOrFail();
    expect($role->permissions)->toContain('finance.view', 'income.create', 'expenses.edit', 'compliance.view')->not->toContain('teampay.view', 'finance.approve');
});
