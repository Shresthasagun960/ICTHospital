<?php

namespace App\Http\Controllers;

use App\Models\Institute;
use App\Models\Patient;
use App\Models\PatientDeposit;
use App\Models\PatientDepositTransaction;
use App\Models\Payment;
use App\Services\DepositLedger;
use App\Support\CsvExport;
use App\Support\DateRange;
use App\Support\PaymentModes;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DepositController extends BaseController
{
    public function __construct(private DepositLedger $ledger)
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $filters = [
            'q' => trim((string) $request->input('q', '')),
            'method' => (string) $request->input('method', ''),
            'from' => (string) $request->input('from', ''),
            'to' => (string) $request->input('to', ''),
            'state' => (string) $request->input('state', ''),
            'with' => (string) $request->input('with', ''),
        ];

        $query = PatientDeposit::query()
            ->with('patientRecord:id,name,patient_id,phone')
            ->whereNotNull('patient_id')
            ->when($filters['q'] !== '', function ($q) use ($filters) {
                $like = '%' . $filters['q'] . '%';
                $q->where(fn ($w) => $w->where('reference', 'like', $like)
                    ->orWhereIn('patient_id', Patient::where('name', 'like', $like)->orWhere('patient_id', 'like', $like)->orWhere('phone', 'like', $like)->pluck('id')));
            })
            ->when($filters['method'] !== '', fn ($q) => $q->where('method', $filters['method']))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['from']), fn ($q) => $q->where('received_at', '>=', $filters['from'] . ' 00:00:00'))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['to']), fn ($q) => $q->where('received_at', '<=', $filters['to'] . ' 23:59:59'))
            ->when($filters['state'] === 'available', fn ($q) => $q->whereRaw('amount - applied_amount - refunded_amount > 0.004'))
            ->when($filters['state'] === 'used', fn ($q) => $q->whereRaw('amount - applied_amount - refunded_amount <= 0.004'));

        if ($filters['with'] === 'outstanding') {
            $paid = DB::table('invoice_payment')->selectRaw('payment_id, SUM(amount) as paid')->groupBy('payment_id');
            $owing = DB::table('payment')->leftJoinSub($paid, 'p', 'p.payment_id', '=', 'payment.id')
                ->whereRaw('CAST(payment.gross_total AS DECIMAL(15,2)) - COALESCE(p.paid, 0) > 0.004')
                ->distinct()->pluck('payment.patient');
            $query->whereIn('patient_id', $owing)->whereRaw('amount - applied_amount - refunded_amount > 0.004');
        }

        $totals = (clone $query)->selectRaw('COALESCE(SUM(amount),0) as deposited, COALESCE(SUM(applied_amount),0) as applied, COALESCE(SUM(refunded_amount),0) as refunded')->first();

        return view('app.deposits.index', [
            'deposits' => $query->orderByDesc('received_at')->orderByDesc('id')->paginate(25)->withQueryString(),
            'filters' => $filters,
            'totals' => $totals,
            'methods' => PaymentModes::MODES,
            'canRefund' => Permissions::allows('deposit_refund'),
        ]);
    }

    public function create(Request $request)
    {
        $patient = $request->filled('patient') ? Patient::find($request->input('patient')) : null;

        return view('app.deposits.create', [
            'patient' => $patient,
            'balance' => $patient ? $this->ledger->balance($patient->id) : null,
            'patients' => Patient::orderBy('name')->limit(1000)->get(['id', 'name', 'patient_id', 'phone']),
            'methods' => PaymentModes::MODES,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'patient' => 'required|integer|exists:patient,id',
            'amount' => 'required|numeric|min:0.01|max:100000000',
            'method' => 'required|in:' . implode(',', PaymentModes::MODES),
            'transaction_reference' => 'nullable|string|max:120',
            'received_at' => 'nullable|date|before_or_equal:now',
            'notes' => 'nullable|string|max:500',
        ]);

        $deposit = $this->ledger->record(Patient::findOrFail($data['patient']), $data);

        return redirect('/deposits/' . $deposit->id)->with('success', 'Deposit ' . $deposit->reference . ' recorded.');
    }

    public function show($id)
    {
        $deposit = PatientDeposit::with(['patientRecord', 'receiver:id,firstname,lastname', 'transactions.user:id,firstname,lastname'])->findOrFail($id);
        abort_unless($deposit->patient_id, 404);

        return view('app.deposits.show', [
            'deposit' => $deposit,
            'patientBalance' => $this->ledger->balance((int) $deposit->patient_id),
            'canRefund' => Permissions::allows('deposit_refund'),
            'methods' => PaymentModes::MODES,
        ]);
    }

    public function receipt($id)
    {
        $deposit = PatientDeposit::with(['patientRecord', 'receiver:id,firstname,lastname'])->findOrFail($id);
        abort_unless($deposit->patient_id, 404);

        return view('app.deposits.receipt', [
            'deposit' => $deposit,
            'hospital' => Institute::query()->first(),
            'patientBalance' => $this->ledger->balance((int) $deposit->patient_id),
        ]);
    }

    public function statement(Request $request, $patientId)
    {
        $patient = Patient::findOrFail($patientId);
        $transactions = PatientDepositTransaction::with(['deposit:id,reference', 'user:id,firstname,lastname'])
            ->where('patient_id', $patient->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        if ($request->input('format') === 'csv') {
            return CsvExport::download('deposit-statement-' . $patient->patient_id . '.csv',
                ['Date', 'Reference', 'Deposit', 'Type', 'Amount', 'Balance after', 'Invoice', 'Method', 'Note'],
                $transactions->map(fn ($t) => [
                    $t->created_at->toDateTimeString(), $t->reference, optional($t->deposit)->reference,
                    PatientDepositTransaction::TYPES[$t->type] ?? $t->type, $t->amount, $t->balance_after,
                    $t->payment_id, $t->method, $t->reason,
                ]));
        }

        $paid = DB::table('invoice_payment')->selectRaw('payment_id, SUM(amount) as paid')->groupBy('payment_id');
        $openInvoices = Payment::query()
            ->leftJoinSub($paid, 'p', 'p.payment_id', '=', 'payment.id')
            ->where('payment.patient', $patient->id)
            ->whereRaw('CAST(payment.gross_total AS DECIMAL(15,2)) - COALESCE(p.paid, 0) > 0.004')
            ->orderBy('payment.date')
            ->get(['payment.id', 'payment.date', 'payment.gross_total', DB::raw('COALESCE(p.paid, 0) as paid_so_far')]);

        return view('app.deposits.statement', [
            'patient' => $patient,
            'transactions' => $transactions,
            'deposits' => PatientDeposit::where('patient_id', $patient->id)->orderBy('received_at')->get(),
            'totals' => $this->ledger->totals($patient->id),
            'openInvoices' => $openInvoices,
            'canApply' => Permissions::allows('patient_deposit'),
        ]);
    }

    public function refund(Request $request, $id)
    {
        $deposit = PatientDeposit::findOrFail($id);
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'method' => 'required|in:' . implode(',', PaymentModes::MODES),
            'reason' => 'required|string|min:5|max:500',
            'confirm' => 'accepted',
        ], [
            'confirm.accepted' => 'Tick the box to confirm the refund has been authorised.',
        ]);

        $this->ledger->refund($deposit, (float) $data['amount'], $data['method'], $data['reason']);

        return redirect('/deposits/' . $deposit->id)->with('success', 'Refund of ' . number_format((float) $data['amount'], 2) . ' recorded.');
    }

    public function apply(Request $request, $invoiceId)
    {
        $invoice = Payment::findOrFail($invoiceId);
        $data = $request->validate(['amount' => 'required|numeric|min:0.01']);

        $this->ledger->applyToInvoice($invoice, (float) $data['amount']);

        return redirect('/invoices/' . $invoice->id)->with('success', number_format((float) $data['amount'], 2) . ' applied from the patient\'s deposit.');
    }

    public function report(Request $request)
    {
        $range = DateRange::fromRequest($request, 'month');
        $method = (string) $request->input('method', '');

        $transactions = PatientDepositTransaction::with(['deposit:id,reference,method', 'user:id,firstname,lastname'])
            ->whereBetween('created_at', [$range->from, $range->to])
            ->when($method !== '', fn ($q) => $q->where('method', $method))
            ->orderBy('created_at')
            ->get();

        $patients = Patient::whereIn('id', $transactions->pluck('patient_id')->unique())->get(['id', 'name', 'patient_id'])->keyBy('id');

        if ($request->input('format') === 'csv') {
            return CsvExport::download('deposit-report-' . $range->fromDate() . '-to-' . $range->toDate() . '.csv',
                ['Date', 'Reference', 'Patient', 'MR number', 'Type', 'Amount', 'Method', 'Invoice', 'Staff', 'Note'],
                $transactions->map(fn ($t) => [
                    $t->created_at->toDateTimeString(), $t->reference, optional($patients->get($t->patient_id))->name,
                    optional($patients->get($t->patient_id))->patient_id, PatientDepositTransaction::TYPES[$t->type] ?? $t->type,
                    $t->amount, $t->method, $t->payment_id, trim(optional($t->user)->firstname . ' ' . optional($t->user)->lastname), $t->reason,
                ]));
        }

        $byType = $transactions->groupBy('type')->map(fn ($g) => ['n' => $g->count(), 'total' => round($g->sum('amount'), 2)]);
        $byMethod = $transactions->where('type', 'deposit')->groupBy(fn ($t) => $t->method ?: 'Unknown')->map(fn ($g) => round($g->sum('amount'), 2));

        return view('app.deposits.report', [
            'range' => $range,
            'method' => $method,
            'methods' => PaymentModes::MODES,
            'transactions' => $transactions,
            'patients' => $patients,
            'byType' => $byType,
            'byMethod' => $byMethod,
            'held' => round((float) PatientDeposit::selectRaw('COALESCE(SUM(amount - applied_amount - refunded_amount),0) as h')->value('h'), 2),
        ]);
    }
}
