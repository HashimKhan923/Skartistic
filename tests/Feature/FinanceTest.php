<?php

use App\Models\{BusinessEvent as Event, Client, ComplianceItem, Document, Expense, FixedAsset, InvoiceAdjustment, JournalEntry, LedgerAccount, Payment, Project, Reconciliation, User, Vendor};
use App\Support\{Finance, Ledger, Period, Reports};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake();
    $this->actingAs($this->boss = boss());
});

// Whatever a test did, every entry must balance in every currency
afterEach(function () {
    expect(DB::table('journal_lines')->groupBy('entry_id', 'currency')->havingRaw('abs(sum(debit) - sum(credit)) > 0.001')->select('entry_id')->get())->toBeEmpty();
});

function bank(string $currency = 'PKR', float $opening = 0, string $name = 'Bank'): LedgerAccount
{
    return LedgerAccount::create(['name' => "$name $currency", 'group' => 'asset', 'kind' => 'bank', 'currency' => $currency, 'opening_balance' => $opening, 'opening_date' => today()->subYear()]);
}

function balance(LedgerAccount|string $account, string $currency = 'PKR'): float
{
    $account = Ledger::account($account);

    return Ledger::net(fn ($q) => $q->where('a.id', $account->id)->where('l.currency', $account->currency ?? $currency));
}

function bill(float $total, array $over = []): Document
{
    return invoiceFor(null, $over + ['client_id' => Client::firstOrCreate(['name' => 'Acme'])->id, 'data' => ['items' => [['name' => 'Work', 'qty' => 1, 'price' => $total]]]]);
}

function pay(LedgerAccount $account, float $amount, array $spread = [], array $over = []): Payment
{
    return Finance::receive($over + ['account_id' => $account->id, 'amount' => $amount, 'date' => today()->toDateString(), 'method' => 'bank', 'client_id' => Client::first()?->id], $spread);
}

function cost(float $amount, array $over = []): Expense
{
    return Expense::create($over + ['title' => 'Hosting', 'account_id' => Ledger::account('hosting')->id, 'amount' => $amount, 'date' => today()])->fresh();
}

function year(): Period
{
    return new Period('year', today()->startOfYear(), today()->endOfYear()->startOfDay());
}

/* ── Invoices and payments ── */

it('takes the 715,000 invoice through three payments and only then calls it paid', function () {
    $bank = bank();
    $invoice = bill(715000);
    expect(balance('receivable'))->toBe(715000.0)->and(balance('income'))->toBe(-715000.0);
    foreach ([[200000, 'partial', 515000], [250000, 'partial', 265000], [265000, 'paid', 0]] as [$amount, $status, $left]) {
        pay($bank, $amount, [$invoice->id => $amount]);
        expect($invoice->refresh()->status)->toBe($status)->and($invoice->balance)->toBe((float) $left);
    }
    expect(balance($bank))->toBe(715000.0)->and(balance('receivable'))->toBe(0.0)->and($invoice->paid_at)->not->toBeNull();
});

it('refuses to mark an invoice paid without a payment', function () {
    $invoice = bill(1000);
    expect(fn () => $invoice->update(['status' => 'paid']))->toThrow(DomainException::class);
    $this->patch("/admin/documents/invoice/$invoice->id/status", ['status' => 'paid'])->assertRedirect(route('admin.finance.income.create', ['invoice' => $invoice->id]));
    expect($invoice->fresh()->status)->toBe('pending');
});

it('keeps an overpayment as credit, uses it on the next invoice and can take it off again', function () {
    $bank = bank();
    $first = bill(1000);
    $payment = pay($bank, 1500, [$first->id => 1000]);
    expect($payment->fresh()->available)->toBe(500.0)->and(balance('client_credit'))->toBe(-500.0);
    $second = bill(800);
    Finance::allocate($payment, $second, 500);
    expect($second->refresh()->status)->toBe('partial')->and($second->balance)->toBe(300.0)->and(balance('client_credit'))->toBe(0.0);
    expect(fn () => Finance::allocate($payment, $second, 1))->toThrow(DomainException::class);
    Finance::release($payment->allocations()->where('document_id', $second->id)->first());
    expect($second->refresh()->status)->toBe('pending')->and($second->balance)->toBe(800.0)->and(balance('client_credit'))->toBe(-500.0);
});

it('refuses more than is open, another client and mixed currencies', function () {
    $bank = bank();
    $invoice = bill(1000);
    expect(fn () => pay($bank, 2000, [$invoice->id => 1500]))->toThrow(DomainException::class);
    expect(fn () => pay($bank, 100, [$invoice->id => 100], ['client_id' => Client::create(['name' => 'Other'])->id]))->toThrow(DomainException::class);
    $usd = bill(50, ['currency' => 'USD']);
    expect(fn () => pay($bank, 150, [$invoice->id => 100, $usd->id => 50]))->toThrow(DomainException::class);
    expect(fn () => pay($bank, 50, [$usd->id => 50]))->toThrow(DomainException::class, 'Enter how much PKR');
    expect(Payment::count())->toBe(0)->and($invoice->fresh()->status)->toBe('pending');
});

it('records a dollar invoice paid into a rupee account without adding the currencies up', function () {
    $bank = bank();
    $usd = bill(100, ['currency' => 'USD']);
    pay($bank, 100, [$usd->id => 100], ['account_amount' => 27800]);
    expect($usd->refresh()->status)->toBe('paid')->and(balance($bank))->toBe(27800.0)->and(balance('exchange', 'USD'))->toBe(100.0)->and(balance('exchange'))->toBe(-27800.0);
});

it('counts withheld tax as paid on the invoice but not as money received', function () {
    $bank = bank();
    $invoice = bill(1000);
    pay($bank, 900, [$invoice->id => 1000], ['withheld' => 100]);
    expect($invoice->refresh()->status)->toBe('paid')->and(balance($bank))->toBe(900.0)->and(balance('withholding'))->toBe(100.0);
});

it('separates sales tax from income and follows an edited invoice', function () {
    $invoice = bill(1000, ['data' => ['items' => [['name' => 'Work', 'qty' => 1, 'price' => 1000]], 'tax' => 10]]);
    expect(balance('receivable'))->toBe(1100.0)->and(balance('income'))->toBe(-1000.0)->and(balance('sales_tax'))->toBe(-100.0);
    $invoice->update(['data' => ['items' => [['name' => 'Work', 'qty' => 1, 'price' => 2000]], 'tax' => 10]]);
    expect(balance('receivable'))->toBe(2200.0)->and(JournalEntry::where('document_id', $invoice->id)->count())->toBe(3);
    $invoice->update(['title' => 'Only a new title']);
    expect(JournalEntry::where('document_id', $invoice->id)->count())->toBe(3);
    $invoice->update(['status' => 'draft']);
    expect(balance('receivable'))->toBe(0.0)->and(balance('sales_tax'))->toBe(0.0);
});

it('refunds an invoice, reopens it and undoes a wrong refund', function () {
    $bank = bank();
    $invoice = bill(1000);
    $payment = pay($bank, 1000, [$invoice->id => 1000]);
    $refund = Finance::refund($invoice, ['account_id' => $bank->id, 'amount' => 400, 'date' => today()]);
    expect($invoice->refresh()->balance)->toBe(400.0)->and($invoice->status)->toBe('partial')->and(balance($bank))->toBe(600.0);
    expect(fn () => Finance::refund($invoice, ['account_id' => $bank->id, 'amount' => 700, 'date' => today()]))->toThrow(DomainException::class);
    expect(fn () => Finance::void($payment, 'x'))->toThrow(DomainException::class);
    Finance::void($refund, 'Wrong client');
    expect($invoice->refresh()->status)->toBe('paid')->and(balance($bank))->toBe(1000.0);
    Finance::void($payment, 'Bounced');
    expect($invoice->refresh()->status)->toBe('pending')->and(balance($bank))->toBe(0.0)->and(balance('receivable'))->toBe(1000.0);
    expect(fn () => Finance::void($payment, 'again'))->toThrow(DomainException::class);
});

it('handles credit notes, debit notes and write-offs with their tax', function () {
    $bank = bank();
    $invoice = bill(1000, ['data' => ['items' => [['name' => 'Work', 'qty' => 1, 'price' => 1000]], 'tax' => 10]]);
    $base = ['date' => today()->toDateString(), 'reason' => 'Agreed'];
    $note = Finance::adjustInvoice($invoice, ['kind' => 'credit', 'amount' => 110] + $base);
    expect($invoice->refresh()->balance)->toBe(990.0)->and(balance('sales_tax'))->toBe(-90.0)->and(balance('income'))->toBe(-900.0);
    Finance::adjustInvoice($invoice, ['kind' => 'debit', 'amount' => 11] + $base);
    expect($invoice->refresh()->balance)->toBe(1001.0);
    pay($bank, 1000, [$invoice->id => 1000]);
    Finance::adjustInvoice($invoice, ['kind' => 'write_off', 'amount' => 1] + $base);
    expect($invoice->refresh()->status)->toBe('paid')->and(balance('bad_debts'))->toBe(1.0)->and(balance('receivable'))->toBe(0.0);
    Finance::void($note, 'Not agreed');
    expect($invoice->refresh()->balance)->toBe(110.0)->and($invoice->status)->toBe('partial');
});

it('protects an invoice that has money on it', function () {
    $invoice = bill(1000);
    pay(bank(), 600, [$invoice->id => 600]);
    $invoice->refresh();
    foreach ([['status' => 'draft'], ['currency' => 'USD'], ['client_id' => Client::create(['name' => 'B'])->id], ['data' => ['items' => [['name' => 'W', 'qty' => 1, 'price' => 500]]]]] as $change) {
        expect(fn () => $invoice->fresh()->update($change))->toThrow(DomainException::class);
    }
    expect(fn () => $invoice->fresh()->delete())->toThrow(DomainException::class);
    expect(fn () => Client::first()->delete())->toThrow(DomainException::class);
    $invoice->fresh()->update(['data' => ['items' => [['name' => 'W', 'qty' => 1, 'price' => 600]]]]);
    expect($invoice->fresh()->status)->toBe('paid');
});

it('lets an untouched invoice be deleted and takes it out of the ledger', function () {
    $invoice = bill(1000);
    $invoice->delete();
    expect(balance('receivable'))->toBe(0.0)->and(JournalEntry::count())->toBe(2);
});

it('records a form sent twice only once', function () {
    $bank = bank();
    $invoice = bill(1000);
    $form = ['account_id' => $bank->id, 'client_id' => $invoice->client_id, 'currency' => 'PKR', 'amount' => 400, 'date' => today()->toDateString(), 'method' => 'bank', 'request_key' => 'same', 'spread' => [$invoice->id => 400]];
    $this->post('/admin/finance/income', $form)->assertSessionHasNoErrors()->assertRedirect();
    $this->post('/admin/finance/income', $form)->assertRedirect();
    expect(Payment::count())->toBe(1)->and($invoice->fresh()->balance)->toBe(600.0);
    $expense = ['title' => 'Chair', 'account_id' => (string) Ledger::account('office')->id, 'currency' => 'PKR', 'amount' => '90.00', 'date' => today()->toDateString(), 'state' => 'confirmed', 'request_key' => 'e1', 'pay_now' => 1, 'account_id_pay' => $bank->id, 'method' => 'cash'];
    $this->post('/admin/finance/expenses', $expense)->assertSessionHasNoErrors()->assertRedirect();
    $this->post('/admin/finance/expenses', $expense)->assertRedirect();
    // Ids arrive as text from a real form; that alone must not count as a change
    expect(JournalEntry::whereNotNull('expense_id')->count())->toBe(2);
    expect(Expense::count())->toBe(1)->and(Expense::first()->status[0])->toBe('Paid')->and(balance($bank))->toBe(310.0);
});

/* ── The ledger ── */

it('does not repost an invoice whose ids arrive as text', function () {
    $invoice = bill(100);
    $invoice->fill(['client_id' => (string) $invoice->client_id, 'title' => 'New'])->save();
    expect(JournalEntry::where('document_id', $invoice->id)->count())->toBe(1);
});

it('never changes or deletes an entry, and reverses it once', function () {
    $entry = Finance::journal(['date' => today(), 'type' => 'income', 'description' => 'Interest', 'currency' => 'PKR', 'lines' => [['account_id' => bank()->id, 'debit' => 50], ['account_id' => Ledger::account('other_income')->id, 'credit' => 50]]]);
    expect(fn () => $entry->update(['description' => 'x']))->toThrow(LogicException::class)->and(fn () => $entry->delete())->toThrow(LogicException::class)->and(fn () => $entry->lines->first()->update(['debit' => 1]))->toThrow(LogicException::class);
    Finance::void($entry, 'Typing mistake');
    expect(balance('other_income'))->toBe(0.0)->and($entry->fresh()->reversal->notes)->toBe('Typing mistake');
    expect(fn () => Finance::void($entry->fresh(), 'again'))->toThrow(DomainException::class);
    $linked = JournalEntry::where('document_id', bill(10)->id)->first();
    expect(fn () => Finance::void($linked, 'x'))->toThrow(DomainException::class);
});

it('refuses entries that do not balance', function () {
    expect(fn () => Ledger::post(['date' => today(), 'type' => 'other', 'description' => 'x', 'currency' => 'PKR'], [['income', 0, 10], [bank(), 9, 0]]))->toThrow(LogicException::class);
    $line = fn ($d, $c, $k) => ['account_id' => Ledger::account($k)->id, 'debit' => $d, 'credit' => $c];
    $form = ['type' => 'other', 'date' => today()->toDateString(), 'description' => 'x', 'currency' => 'PKR', 'request_key' => 'j'];
    $this->post('/admin/finance/manual-entry', $form + ['lines' => [$line(10, 0, 'office'), $line(0, 9, 'capital')]])->assertSessionHas('error');
    $this->post('/admin/finance/manual-entry', $form + ['lines' => [$line(10, 0, 'office'), $line(0, 10, 'receivable')]])->assertSessionHasErrors();
    $this->post('/admin/finance/manual-entry', $form + ['lines' => [$line(10, 0, 'office'), $line(0, 10, 'capital')]])->assertSessionHas('success');
    expect(balance('office'))->toBe(10.0);
});

it('moves money between accounts without calling it income or a cost', function () {
    [$a, $b, $usd] = [bank('PKR', 1000), bank('PKR', 0, 'Cash'), bank('USD')];
    Finance::transfer(['from' => $a->id, 'to' => $b->id, 'amount' => 300, 'fee' => 10, 'date' => today()]);
    Finance::transfer(['from' => $a->id, 'to' => $usd->id, 'amount' => 280, 'arrives' => 1, 'date' => today()]);
    expect(balance($a))->toBe(410.0)->and(balance($b))->toBe(300.0)->and(balance($usd))->toBe(1.0);
    $t = Reports::totals(year(), 'PKR');
    expect($t['income'])->toBe(0.0)->and($t['expenses'])->toBe(10.0)->and($t['received'])->toBe(0.0);
});

it('follows a changed opening balance and refuses to post to a closed account', function () {
    $bank = bank('PKR', 500);
    $bank->update(['opening_balance' => 750]);
    expect(balance($bank))->toBe(750.0);
    $bank->update(['opening_balance' => -20]);
    expect(balance($bank))->toBe(-20.0)->and(balance('opening'))->toBe(20.0);
    $bank->update(['is_active' => false]);
    $invoice = bill(10);
    expect(fn () => pay($bank, 10, [$invoice->id => 10]))->toThrow(DomainException::class);
});

it('checks an account against a statement and protects what was checked', function () {
    $bank = bank('PKR', 100);
    $invoice = bill(50);
    $payment = pay($bank, 50, [$invoice->id => 50]);
    $lines = DB::table('journal_lines')->where('account_id', $bank->id)->pluck('id')->all();
    $form = ['statement_date' => today()->toDateString(), 'lines' => $lines];
    $url = "/admin/finance/accounts/$bank->id/reconcile";
    $this->post($url, $form + ['statement_balance' => 149])->assertSessionHas('error');
    $this->post($url, $form + ['statement_balance' => 150])->assertSessionHas('success');
    $this->post($url, $form + ['statement_balance' => 150])->assertSessionHas('error');
    expect(fn () => Finance::void($payment, 'x'))->toThrow(DomainException::class)->and($invoice->fresh()->status)->toBe('paid');
    $this->delete('/admin/finance/accounts/reconciliations/'.Reconciliation::first()->id)->assertSessionHas('success');
    Finance::void($payment, 'x');
    expect(balance($bank))->toBe(100.0);
});

/* ── Money out ── */

it('pays an expense in parts and never more than it costs', function () {
    $bank = bank('PKR', 1000);
    $e = cost(500);
    expect($e->status[0])->toBe('Unpaid')->and(balance('payable'))->toBe(-500.0);
    $out = fn ($n) => Finance::payExpense($e, ['account_id' => $bank->id, 'amount' => $n, 'date' => today()]);
    $first = $out(200);
    expect($e->refresh()->status[0])->toBe('Partly paid')->and($e->balance)->toBe(300.0);
    expect(fn () => $out(301))->toThrow(DomainException::class)->and(fn () => $e->fresh()->update(['amount' => 100]))->toThrow(DomainException::class);
    $out(300);
    expect($e->refresh()->status[0])->toBe('Paid')->and(balance($bank))->toBe(500.0)->and(balance('payable'))->toBe(0.0);
    expect(fn () => Finance::void($e->fresh(), 'x'))->toThrow(DomainException::class);
    Finance::void($first, 'Wrong account');
    expect($e->refresh()->balance)->toBe(200.0);
    expect(fn () => $e->fresh()->delete())->toThrow(DomainException::class);
});

it('keeps drafts out of the ledger and follows an edited expense', function () {
    $e = cost(100, ['state' => 'draft']);
    expect(JournalEntry::count())->toBe(0);
    $e->update(['state' => 'confirmed']);
    $e->update(['amount' => 120, 'account_id' => Ledger::account('cloud')->id]);
    expect(balance('hosting'))->toBe(0.0)->and(balance('cloud'))->toBe(120.0);
    Finance::void($e, 'Double');
    expect(balance('cloud'))->toBe(0.0)->and($e->fresh()->state)->toBe('void');
});

it('creates each repeating expense once, however often it runs', function () {
    $this->travelTo('2026-05-10 09:00');
    $e = cost(100, ['date' => '2026-01-31', 'due_date' => '2026-02-05', 'repeat_every' => 'monthly']);
    Finance::daily();
    Finance::daily();
    expect(Expense::where('series_id', $e->id)->orderBy('date')->get()->map(fn ($x) => $x->date->toDateString())->all())->toBe(['2026-02-28', '2026-03-31', '2026-04-30'])->and(balance('hosting'))->toBe(400.0);
    $this->travelTo('2026-05-31 09:00');
    $this->artisan('business:daily')->assertSuccessful();
    expect(Expense::where('series_id', $e->id)->count())->toBe(4);
    Finance::void($e->fresh(), 'Stopped');
    $this->travelTo('2026-09-30 09:00');
    Finance::daily();
    expect(Expense::where('series_id', $e->id)->count())->toBe(4);
});

it('gives an advance and takes it back from the next salary', function () {
    $bank = bank('PKR', 1000);
    $person = User::factory()->create();
    $form = fn ($over) => $over + ['title' => 'Pay', 'user_id' => $person->id, 'currency' => 'PKR', 'date' => today()->toDateString(), 'state' => 'confirmed', 'request_key' => uniqid('', true), 'pay_now' => 1, 'account_id_pay' => $bank->id, 'method' => 'cash'];
    $this->post('/admin/finance/team', $form(['pay_type' => 'advance', 'amount' => 200]))->assertSessionHasNoErrors();
    expect(balance('team'))->toBe(0.0)->and(balance('team_advances'))->toBe(200.0);
    $this->post('/admin/finance/team', $form(['pay_type' => 'salary', 'amount' => 500, 'deduction' => 201, 'deduction_type' => 'advance']))->assertSessionHasErrors('deduction');
    $this->post('/admin/finance/team', $form(['pay_type' => 'salary', 'amount' => 500, 'deduction' => 200, 'deduction_type' => 'advance']))->assertSessionHasNoErrors();
    expect(balance('team_advances'))->toBe(0.0)->and(balance('team'))->toBe(500.0)->and(balance($bank))->toBe(500.0)->and(balance('team_payable'))->toBe(0.0);
    $salary = Expense::where('pay_type', 'salary')->first();
    // Editing it must not count its own deduction against the limit
    $this->put("/admin/finance/team/$salary->id", $form(['title' => 'Salary May', 'pay_type' => 'salary', 'amount' => 500, 'deduction' => 200, 'deduction_type' => 'advance']))->assertSessionHasNoErrors();
});

it('works out 200,000 profit on a 300,000 contract with 100,000 outsourcing', function () {
    $bank = bank('PKR', 500000);
    $project = Project::create(['name' => 'Shop', 'client_id' => Client::create(['name' => 'Acme'])->id, 'contract_value' => 300000, 'contract_currency' => 'PKR']);
    $e = cost(100000, ['account_id' => Ledger::account('outsourcing')->id, 'project_id' => $project->id, 'vendor_id' => Vendor::create(['name' => 'Studio'])->id]);
    $p = Reports::profitability($project->id)->first();
    expect($p['estimated'])->toBe(200000.0)->and($p['outsourcing'])->toBe(100000.0)->and($p['margin'])->toBe(66.7)->and($p['actual'])->toBe(0.0);
    $invoice = invoiceFor($project, ['client_id' => $project->client_id, 'data' => ['items' => [['name' => 'W', 'qty' => 1, 'price' => 150000]]]]);
    pay($bank, 150000, [$invoice->id => 150000]);
    Finance::payExpense($e, ['account_id' => $bank->id, 'amount' => 40000, 'date' => today()]);
    $p = Reports::profitability($project->id)->first();
    expect($p['received'])->toBe(150000.0)->and($p['actual'])->toBe(110000.0)->and($p['estimated'])->toBe(200000.0);
    expect(fn () => $project->delete())->toThrow(DomainException::class);
});

/* ── Assets, budgets, compliance ── */

it('buys, depreciates and sells an asset', function () {
    $this->travelTo('2026-04-15 09:00');
    $bank = bank('PKR', 200000);
    $this->post('/admin/finance/assets', ['how' => 'purchase', 'name' => 'Laptop', 'condition' => 'new', 'currency' => 'PKR', 'price' => 120000, 'purchased_on' => '2026-01-10', 'life_months' => 12, 'salvage' => 0])->assertSessionHasNoErrors();
    $asset = FixedAsset::first();
    expect($asset->depreciated)->toBe(30000.0)->and(balance('payable'))->toBe(-120000.0)->and(balance('fixed_assets'))->toBe(120000.0);
    Finance::daily();
    expect(FixedAsset::first()->depreciated)->toBe(30000.0);
    Finance::disposeAsset($asset, ['date' => '2026-04-15', 'amount' => 100000, 'account_id' => $bank->id]);
    expect(balance('fixed_assets'))->toBe(0.0)->and(balance('depreciation_total'))->toBe(0.0)->and(balance('asset_gain'))->toBe(-10000.0)->and(balance($bank))->toBe(300000.0);
    expect(fn () => Finance::disposeAsset($asset, ['date' => '2026-04-15']))->toThrow(DomainException::class);
});

it('removes an asset entered by mistake', function () {
    $asset = Finance::addAsset(['how' => 'purchase', 'name' => 'Camera', 'condition' => 'new', 'currency' => 'PKR', 'price' => 900, 'purchased_on' => today()->subMonths(3), 'life_months' => 9, 'salvage' => 0]);
    Finance::removeAsset($asset->fresh(), 'Typed twice');
    foreach (['fixed_assets', 'payable', 'depreciation', 'depreciation_total'] as $key) {
        expect(balance($key))->toBe(0.0);
    }
    expect(Expense::first()->state)->toBe('void');
});

it('compares a budget with what was really spent, subcategories included', function () {
    $sub = LedgerAccount::create(['name' => 'Servers', 'group' => 'expense', 'parent_id' => Ledger::account('hosting')->id]);
    cost(70);
    cost(50, ['account_id' => $sub->id]);
    $form = ['month' => today()->format('Y-m'), 'account_id' => Ledger::account('hosting')->id, 'currency' => 'PKR', 'amount' => 100];
    $this->post('/admin/finance/budgets', $form)->assertSessionHasNoErrors();
    $this->post('/admin/finance/budgets', $form)->assertSessionHasErrors('amount');
    expect(App\Models\Budget::first()->spent)->toBe(120.0);
    $this->get('/admin/finance')->assertSee('is over budget');
    expect(collect($this->getJson('/admin/notifications')->json('items'))->pluck('title'))->toContain('Hosting is over budget');
    $this->travelTo(today()->addMonthNoOverflow());
    $this->post('/admin/finance/budgets/copy', ['month' => today()->format('Y-m')]);
    $this->post('/admin/finance/budgets/copy', ['month' => today()->format('Y-m')]);
    expect(App\Models\Budget::count())->toBe(2)->and(App\Models\Budget::latest('id')->first()->spent)->toBe(0.0);
});

it('opens the next deadline once when a repeating filing is completed', function () {
    $item = ComplianceItem::create(['title' => 'Annual return', 'category' => 'corporate', 'due_date' => '2026-10-31', 'repeat_every' => 'yearly']);
    foreach (['completed', 'upcoming', 'completed'] as $status) {
        $item->update(['status' => $status]);
    }
    expect(ComplianceItem::count())->toBe(2)->and(ComplianceItem::latest('id')->first()->due_date->toDateString())->toBe('2027-10-31');
});

/* ── Reports ── */

it('shows the same totals in the reports as in the ledger', function () {
    $bank = bank('PKR', 1000);
    $invoice = bill(5000, ['data' => ['items' => [['name' => 'W', 'qty' => 1, 'price' => 5000]], 'tax' => 10]]);
    pay($bank, 2000, [$invoice->id => 2000]);
    Finance::payExpense(cost(700), ['account_id' => $bank->id, 'amount' => 300, 'date' => today()]);
    $t = Reports::totals(year(), 'PKR');
    expect($t)->toMatchArray(['invoiced' => 5500.0, 'received' => 2000.0, 'income' => 5000.0, 'expenses' => 700.0, 'paid_out' => 300.0, 'estimated' => 4300.0, 'actual' => 1700.0]);
    $last = fn ($key) => last(Reports::build($key, year(), 'PKR', $this->boss)['rows'])['cells'];
    expect((float) last($last('profit-loss')))->toBe(4300.0)->and((float) last($last('cash-flow')))->toBe(2700.0)->and((float) last($last('receivable')))->toBe(3500.0)->and((float) last($last('payable')))->toBe(400.0);
    $month = last(Reports::months('PKR'));
    expect($month['in'])->toBe(2000.0)->and($month['out'])->toBe(300.0);
});
