<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Document;
use App\Models\InvoiceAdjustment;
use App\Models\LedgerAccount;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Support\Approvals;
use App\Support\Finance;
use App\Support\Reports;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Payments from clients, what they still owe, refunds and notes. */
class IncomeController extends Controller
{
    public static function paymentRules(): array
    {
        return ['account_id' => ['required', Rule::exists('ledger_accounts', 'id')->whereNotNull('kind')], 'amount' => 'required|numeric|min:0.01|max:9999999999', 'account_amount' => 'nullable|numeric|min:0|max:9999999999', 'date' => 'required|date|before_or_equal:today', 'method' => ['required', Rule::in(array_keys(config('finance.methods')))], 'reference' => 'nullable|string|max:120', 'notes' => 'nullable|string|max:2000', 'request_key' => 'required|string|max:80'];
    }

    public static function accounts()
    {
        return LedgerAccount::money()->where('is_active', true)->orderBy('name')->get();
    }

    public function index(Request $request)
    {
        $f = $request->validate(['q' => 'nullable|string|max:100', 'client' => 'nullable|integer', 'show' => 'nullable|in:credit,refunds,void', 'from' => 'nullable|date', 'to' => 'nullable|date']);
        $payments = Payment::with(['client', 'account', 'allocations.document', 'refunds'])->whereIn('kind', ['receipt', 'refund'])
            ->when($f['q'] ?? null, function ($q, $v) {
                $like = '%'.addcslashes($v, '%_\\').'%';
                $q->where(fn ($w) => $w->where('reference', 'like', $like)->orWhere('notes', 'like', $like)->orWhereHas('client', fn ($c) => $c->where('name', 'like', $like)->orWhere('company', 'like', $like))->orWhereHas('allocations.document', fn ($d) => $d->where('number', 'like', $like)->orWhere('client_name', 'like', $like)));
            })
            ->when($f['client'] ?? null, fn ($q, $v) => $q->where('client_id', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('date', '>=', $v))->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('date', '<=', $v));
        match ($f['show'] ?? '') {
            'refunds' => $payments->where('kind', 'refund'),
            'void'    => $payments->whereNotNull('voided_at'),
            'credit'  => $payments->where('kind', 'receipt')->whereNull('voided_at')->whereRaw('amount + withheld - (select coalesce(sum(a.amount), 0) from payment_allocations a where a.payment_id = payments.id and a.removed_at is null) - (select coalesce(sum(r.amount), 0) from payments r where r.refund_of = payments.id and r.voided_at is null) > 0.004'),
            default   => null,
        };

        return view('admin.finance.income', ['payments' => $payments->latest('date')->latest('id')->paginate(30)->withQueryString(), 'filters' => $f, 'hasAccounts' => LedgerAccount::money()->exists()]);
    }

    public function receivables(Request $request)
    {
        $f = $request->validate(['q' => 'nullable|string|max:100', 'due' => 'nullable|in:overdue,week,month']);
        $open = Document::with('project:id,name')->where('type', 'invoice')->whereIn('status', Document::OPEN);
        $totals = (clone $open)->groupBy('currency')->selectRaw('currency, count(*) as n, sum(total + adjusted - received) as open, sum(case when due_date < ? then total + adjusted - received else 0 end) as late', [today()->toDateString()])->toBase()->get();
        $list = $open->when($f['q'] ?? null, function ($q, $v) {
            $like = '%'.addcslashes($v, '%_\\').'%';
            $q->where(fn ($w) => $w->where('number', 'like', $like)->orWhere('client_name', 'like', $like));
        })
            ->when(($f['due'] ?? '') === 'overdue', fn ($q) => $q->whereDate('due_date', '<', today()))
            ->when(($f['due'] ?? '') === 'week', fn ($q) => $q->whereBetween('due_date', [today()->toDateString(), today()->addDays(7)->toDateString().' 23:59:59']))
            ->when(($f['due'] ?? '') === 'month', fn ($q) => $q->whereBetween('due_date', [today()->toDateString(), today()->addDays(30)->toDateString().' 23:59:59']))
            ->orderByRaw('due_date is null')->orderBy('due_date')->paginate(30)->withQueryString();

        return view('admin.finance.receivables', ['invoices' => $list, 'totals' => $totals, 'filters' => $f]);
    }

    public function create(Request $request)
    {
        $invoice = $request->integer('invoice') ? Document::where('type', 'invoice')->whereIn('status', Document::OPEN)->find($request->integer('invoice')) : null;
        $client = Client::find($invoice?->client_id ?? $request->integer('client'));
        $open = Document::where('type', 'invoice')->whereIn('status', Document::OPEN)
            ->when($client, fn ($q) => $q->where('client_id', $client->id), fn ($q) => $q->whereKey($invoice?->id ?? 0))->orderByRaw('due_date is null')->orderBy('due_date')->get();
        $currency = $invoice?->currency ?? $open->first()?->currency;

        return view('admin.finance.receive', [
            'invoice' => $invoice, 'client' => $client, 'open' => $open->where('currency', $currency)->values(), 'others' => $open->where('currency', '!=', $currency)->values(), 'currency' => $currency,
            'clients' => Client::orderBy('name')->get(['id', 'name', 'company']), 'accounts' => self::accounts(),
            'unlinked' => Document::where('type', 'invoice')->whereIn('status', Document::OPEN)->whereNull('client_id')->orderBy('due_date')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(self::paymentRules() + ['client_id' => 'nullable|exists:clients,id', 'currency' => ['nullable', Rule::in(config('documents.currencies'))], 'withheld' => 'nullable|numeric|min:0|max:9999999999', 'spread' => 'nullable|array', 'spread.*' => 'nullable|numeric|min:0']);
        $payment = Finance::receive($data, array_filter($data['spread'] ?? []));

        return redirect()->route('admin.finance.income.show', $payment)->with('success', $payment->number.' recorded.');
    }

    public function show(int $payment)
    {
        $payment = Payment::with(['client', 'project', 'account', 'creator', 'allocations.document', 'refunds', 'expense'])->whereIn('kind', ['receipt', 'refund'])->findOrFail($payment);

        return view('admin.finance.payment', [
            'payment' => $payment, 'accounts' => self::accounts(),
            'open' => $payment->available > 0 && $payment->client_id ? Document::where('type', 'invoice')->whereIn('status', Document::OPEN)->where('client_id', $payment->client_id)->where('currency', $payment->currency)->orderBy('due_date')->get() : collect(),
        ]);
    }

    public function allocate(Request $request, Payment $payment)
    {
        $data = $request->validate(['document_id' => 'required|integer', 'amount' => 'required|numeric|min:0.01']);
        Finance::allocate($payment, Document::where('type', 'invoice')->findOrFail($data['document_id']), $data['amount']);

        return back()->with('success', 'The credit was used on the invoice.');
    }

    public function release(PaymentAllocation $allocation)
    {
        Finance::release($allocation);

        return back()->with('success', 'Taken off the invoice. The money is now the client\'s credit.');
    }

    public function refundPayment(Request $request, Payment $payment)
    {
        abort_unless($payment->kind === 'receipt', 404);

        return $this->refund($request, $payment, $payment->currency, $payment->available);
    }

    public function refundInvoice(Request $request, int $document)
    {
        $document = Document::where('type', 'invoice')->findOrFail($document);

        return $this->refund($request, $document, $document->currency, (float) $document->received);
    }

    private function refund(Request $request, $from, string $currency, float $most)
    {
        $data = $request->validate(self::paymentRules() + ['reason' => 'required|string|max:255']);
        if ($data['amount'] > $most + 0.004) {
            throw new \DomainException('Up to '.Finance::show($currency, $most).' can be refunded.');
        }
        $data['notes'] = trim($data['reason'].' '.($data['notes'] ?? ''));

        return back()->with('success', Approvals::run('refund', $from, 'Refund '.Finance::show($currency, $data['amount']).' on '.$from->number, $data + ['by' => $request->user()->id], $data['reason']));
    }

    public function void(Request $request, Payment $payment)
    {
        abort_if($payment->kind === 'out', 404);
        $reason = $request->validate(['reason' => 'required|string|max:255'])['reason'];

        return back()->with('success', Approvals::run('void', $payment, 'Cancel '.$payment->number.' of '.Finance::show($payment->currency, $payment->amount), ['reason' => $reason], $reason));
    }

    /* ── One invoice: what was paid, and its notes ── */

    public function invoice(int $document)
    {
        $document = Document::with(['client', 'project', 'allocations.payment.account', 'adjustments'])->where('type', 'invoice')->findOrFail($document);

        return view('admin.finance.invoice', ['invoice' => $document, 'accounts' => self::accounts(), 'tax' => Document::totals($document->data ?? [])['tax']]);
    }

    public function note(Request $request, int $document)
    {
        $document = Document::where('type', 'invoice')->findOrFail($document);
        $data = $request->validate(['kind' => ['required', Rule::in(array_keys(InvoiceAdjustment::KINDS))], 'amount' => 'required|numeric|min:0.01|max:9999999999', 'date' => 'required|date|before_or_equal:today', 'reason' => 'required|string|max:255']);
        if ($data['kind'] !== 'debit' && $data['amount'] > $document->balance + 0.004) {
            throw new \DomainException('Only '.Finance::show($document->currency, $document->balance).' is still open. Refund the client first to credit more.');
        }

        return back()->with('success', Approvals::run('note', $document, InvoiceAdjustment::KINDS[$data['kind']].' of '.Finance::show($document->currency, $data['amount']).' on '.$document->number, $data + ['by' => $request->user()->id], $data['reason']));
    }

    public function voidNote(Request $request, InvoiceAdjustment $note)
    {
        $reason = $request->validate(['reason' => 'required|string|max:255'])['reason'];

        return back()->with('success', Approvals::run('void', $note, 'Cancel '.$note->number, ['reason' => $reason], $reason));
    }
}
