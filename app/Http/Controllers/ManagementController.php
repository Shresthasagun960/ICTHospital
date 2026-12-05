<?php

namespace App\Http\Controllers;

use App\Models\HospitalBranch;
use App\Services\AlertCentre;
use App\Services\ManagementMetrics;
use App\Services\PharmacyAlerts;
use App\Support\DateRange;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class ManagementController extends BaseController
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function dashboard(Request $request, PharmacyAlerts $pharmacy, AlertCentre $centre)
    {
        $metrics = $this->metrics($request);

        return view('app.management.dashboard', $this->common($request, $metrics) + [
            'patients' => $metrics->patients(),
            'appointments' => $metrics->appointments(),
            'departments' => $metrics->departments(),
            'doctors' => $metrics->doctorUtilisation()->take(10),
            'beds' => $metrics->beds(),
            'revenue' => $metrics->revenue(),
            'deposits' => $metrics->deposits(),
            'feedback' => $metrics->feedback(),
            'series' => $metrics->dailySeries(),
            'pharmacy' => $pharmacy->counts(),
            'alerts' => array_slice($centre->alerts(), 0, 6),
        ]);
    }

    public function operations(Request $request)
    {
        $metrics = $this->metrics($request);

        return view('app.management.operations', $this->common($request, $metrics) + [
            'appointments' => $metrics->appointments(),
            'departments' => $metrics->departments(),
            'doctors' => $metrics->doctorUtilisation(),
            'beds' => $metrics->beds(),
            'wards' => $metrics->wards(),
            'revenue' => $metrics->revenue(),
            'deposits' => $metrics->deposits(),
        ]);
    }

    public function alerts(AlertCentre $centre)
    {
        return view('app.management.alerts', ['alerts' => $centre->alerts()]);
    }

    public static function branchFilter(Request $request): ?int
    {
        $user = auth()->user();
        if ($user && ! empty($user->branch_id)) {
            return (int) $user->branch_id;
        }

        $branch = $request->input('branch');
        if ($branch === null || $branch === '' || ! Schema::hasTable('hospital_branch')) {
            return null;
        }

        return HospitalBranch::whereKey((int) $branch)->exists() ? (int) $branch : null;
    }

    private function metrics(Request $request): ManagementMetrics
    {
        return ManagementMetrics::for(DateRange::fromRequest($request, 'month'), self::branchFilter($request));
    }

    private function common(Request $request, ManagementMetrics $metrics): array
    {
        $user = auth()->user();

        return [
            'range' => $metrics->range(),
            'branchId' => $metrics->branchId(),
            'branches' => Schema::hasTable('hospital_branch') ? HospitalBranch::orderBy('name')->get(['id', 'name']) : collect(),
            'branchLocked' => $user && ! empty($user->branch_id),
        ];
    }
}
