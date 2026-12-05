<?php

namespace App\Http\Controllers;

use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\StockMovement;
use App\Services\PharmacyAlerts;
use App\Services\PharmacyStock;
use App\Support\AuditLog;
use App\Support\HospitalSettings;
use App\Support\Permissions;
use Illuminate\Http\Request;

class MedicineBatchController extends BaseController
{
    public function __construct(private PharmacyStock $stock, private PharmacyAlerts $alerts)
    {
        $this->middleware('auth');
    }

    public function index($id)
    {
        $medicine = Medicine::findOrFail($id);
        $batches = MedicineBatch::where('medicine_id', $medicine->id)
            ->orderByRaw('CASE WHEN quantity_available > 0 THEN 0 ELSE 1 END')
            ->orderByRaw('CASE WHEN expires_on IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expires_on')
            ->get();

        return view('app.medicines.batches', [
            'medicine' => $medicine,
            'batches' => $batches,
            'movements' => StockMovement::with(['batch:id,batch_no', 'user:id,firstname,lastname'])
                ->where('medicine_id', $medicine->id)->orderByDesc('id')->limit(50)->get(),
            'usable' => $this->stock->dispensableQuantity($medicine->id),
            'expired' => $this->stock->expiredQuantity($medicine->id),
            'warningDays' => HospitalSettings::int('pharmacy.expiry_warning_days'),
            'canReceive' => Permissions::allows('medicine_batch_manage'),
            'canAdjust' => Permissions::allows('stock_adjust'),
        ]);
    }

    public function store(Request $request, $id)
    {
        $medicine = Medicine::findOrFail($id);
        $data = $request->validate([
            'batch_no' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9\-\/\.]+$/'],
            'quantity' => 'required|integer|min:1|max:1000000',
            'manufactured_on' => 'nullable|date|before_or_equal:today',
            'expires_on' => array_merge(['required', 'date', 'after:today'], $request->filled('manufactured_on') ? ['after:manufactured_on'] : []),
            'cost_price' => 'nullable|numeric|min:0|max:10000000',
            'supplier' => 'nullable|string|max:120',
            'received_on' => 'nullable|date|before_or_equal:today',
        ], [
            'batch_no.regex' => 'Batch numbers may contain letters, digits, dashes, slashes and dots.',
            'expires_on.after' => 'Expired or same-day stock cannot be received into the pharmacy.',
        ]);

        $batch = $this->stock->receive($medicine, $data);
        $this->alerts->refreshMedicine($medicine->id);
        AuditLog::record('pharmacy', 'Received batch ' . $batch->batch_no . ' of ' . $medicine->name . ' (' . $batch->quantity_received . ' units)', $batch);

        return redirect('/medicines/' . $medicine->id . '/batches')->with('success', 'Batch ' . $batch->batch_no . ' received: ' . $batch->quantity_received . ' unit(s).');
    }

    public function adjust(Request $request, $batchId)
    {
        $batch = MedicineBatch::findOrFail($batchId);
        $data = $request->validate([
            'type' => 'required|in:adjustment,wastage',
            'quantity' => 'required|integer|min:0|max:1000000',
            'reason' => 'required|string|min:3|max:255',
        ]);

        $movement = $this->stock->adjust($batch, (int) $data['quantity'], $data['type'], $data['reason']);
        $this->alerts->refreshMedicine($batch->medicine_id);
        AuditLog::record('pharmacy', ucfirst($data['type']) . ' on batch ' . $batch->batch_no . ': ' . $movement->quantity . ' unit(s). ' . $data['reason'], $batch);

        return redirect('/medicines/' . $batch->medicine_id . '/batches')->with('success', sprintf('Batch %s now holds %d unit(s).', $batch->batch_no, $data['quantity']));
    }

    public function expiry(Request $request)
    {
        $warning = HospitalSettings::int('pharmacy.expiry_warning_days');
        $batches = MedicineBatch::with('medicine:id,name,box,reorder_level')
            ->where('quantity_available', '>', 0)
            ->orderByRaw('CASE WHEN expires_on IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expires_on')
            ->get();

        $groups = ['expired' => collect(), 'expiring' => collect(), 'ok' => collect(), 'no-expiry' => collect()];
        foreach ($batches as $batch) {
            $groups[$batch->expiryStatus($warning)]->push($batch);
        }

        return view('app.pharmacy-alerts.expiry', [
            'groups' => $groups,
            'warningDays' => $warning,
            'canAdjust' => Permissions::allows('stock_adjust'),
        ]);
    }

    public function movements(Request $request)
    {
        $type = (string) $request->input('type', '');
        $movements = StockMovement::with(['medicine:id,name', 'batch:id,batch_no', 'user:id,firstname,lastname'])
            ->when(array_key_exists($type, StockMovement::TYPES), fn ($q) => $q->where('type', $type))
            ->orderByDesc('id')
            ->paginate(40)
            ->withQueryString();

        return view('app.pharmacy-alerts.movements', ['movements' => $movements, 'type' => $type]);
    }
}
