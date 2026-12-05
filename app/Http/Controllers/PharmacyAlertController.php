<?php

namespace App\Http\Controllers;

use App\Models\PharmacyAlert;
use App\Services\PharmacyAlerts;
use App\Support\HospitalSettings;
use App\Support\Permissions;
use Illuminate\Http\Request;

class PharmacyAlertController extends BaseController
{
    public function __construct(private PharmacyAlerts $alerts)
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $type = (string) $request->input('type', '');
        $status = (string) $request->input('status', 'active');

        $query = PharmacyAlert::query()
            ->with(['medicine:id,name,box,quantity,reorder_level', 'batch', 'acknowledger:id,firstname,lastname'])
            ->when(array_key_exists($type, PharmacyAlert::TYPES), fn ($q) => $q->where('type', $type))
            ->when($status === 'active', fn ($q) => $q->active())
            ->when(in_array($status, ['open', 'acknowledged', 'resolved'], true), fn ($q) => $q->where('status', $status));

        $alerts = $query
            ->orderByRaw("CASE type WHEN 'expired' THEN 0 WHEN 'expiring' THEN 1 ELSE 2 END")
            ->orderBy('expires_on')
            ->orderByDesc('last_detected_at')
            ->paginate(40)
            ->withQueryString();

        return view('app.pharmacy-alerts.index', [
            'alerts' => $alerts,
            'type' => $type,
            'status' => $status,
            'counts' => $this->alerts->counts(),
            'openCounts' => PharmacyAlert::where('status', 'open')->selectRaw('type, COUNT(*) as n')->groupBy('type')->pluck('n', 'type'),
            'warningDays' => HospitalSettings::int('pharmacy.expiry_warning_days'),
            'canAcknowledge' => Permissions::allows('pharmacy_alert_acknowledge'),
            'canAdjust' => Permissions::allows('stock_adjust'),
            'canConfigure' => Permissions::allows('medicine_batch_manage'),
            'lastScan' => PharmacyAlert::max('last_detected_at'),
        ]);
    }

    public function acknowledge(Request $request, $id)
    {
        $data = $request->validate(['note' => 'nullable|string|max:255']);
        $alert = PharmacyAlert::findOrFail($id);

        if ($alert->status !== 'open') {
            return redirect()->back()->with('error', 'Only open alerts can be acknowledged.');
        }

        $this->alerts->acknowledge($alert, $data['note'] ?? null);

        return redirect()->back()->with('success', 'Alert acknowledged. It stays listed until the stock condition clears.');
    }

    public function scan()
    {
        $stats = $this->alerts->scan();

        return redirect('/pharmacy/alerts')->with('success', sprintf(
            'Stock scanned: %d new alert(s), %d refreshed, %d resolved.',
            $stats['raised'], $stats['updated'], $stats['resolved']
        ));
    }

    public function settings(Request $request)
    {
        $data = $request->validate(['expiry_warning_days' => 'required|integer|min:1|max:730']);
        HospitalSettings::set(['pharmacy.expiry_warning_days' => $data['expiry_warning_days']], auth()->id());
        \App\Support\AuditLog::record('pharmacy', 'Set the expiry warning period to ' . $data['expiry_warning_days'] . ' days');
        $this->alerts->scan();

        return redirect('/pharmacy/alerts')->with('success', 'Expiry warning period set to ' . $data['expiry_warning_days'] . ' days and stock re-scanned.');
    }
}
