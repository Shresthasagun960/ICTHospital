<?php

namespace App\Http\Controllers;

use App\Models\HospitalBranch;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Services\ManagementMetrics;
use App\Support\CsvExport;
use App\Support\DateRange;
use App\Support\HospitalSettings;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class AnalyticsController extends BaseController
{
    public const REPORTS = [
        'appointments' => ['Appointment performance', 'Bookings by day and status, online share and the no-show rate.'],
        'departments' => ['Department activity', 'Appointments, completions, cancellations and no-shows per department.'],
        'doctors' => ['Doctor utilisation', 'Booked clinic minutes against the weekly schedule for each doctor.'],
        'occupancy' => ['Ward and bed occupancy', 'Current occupancy by ward with admissions and discharges in the range.'],
        'stock' => ['Pharmacy stock', 'Usable, expired and minimum stock per medicine, with replenishment flags.'],
        'expiry' => ['Medicine expiry', 'Every batch with stock, grouped as expired, expiring soon or in date.'],
        'revenue' => ['Revenue and payments', 'Money collected per day and by payment mode, against what was invoiced.'],
        'feedback' => ['Patient satisfaction', 'Average ratings, distribution and the satisfaction trend.'],
    ];

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        return view('app.analytics.index', ['reports' => self::REPORTS]);
    }

    public function show(Request $request, string $report)
    {
        abort_unless(array_key_exists($report, self::REPORTS), 404);

        $range = DateRange::fromRequest($request, 'month');
        $branchId = ManagementController::branchFilter($request);
        $metrics = ManagementMetrics::for($range, $branchId);
        $data = $this->{'build' . ucfirst($report)}($metrics);

        if ($request->input('format') === 'csv') {
            return CsvExport::download($report . '-report-' . $range->fromDate() . '-to-' . $range->toDate() . '.csv', $data['headings'], $data['rows']);
        }

        return view('app.analytics.report', $data + [
            'key' => $report,
            'title' => self::REPORTS[$report][0],
            'description' => self::REPORTS[$report][1],
            'range' => $range,
            'branchId' => $branchId,
            'branches' => Schema::hasTable('hospital_branch') ? HospitalBranch::orderBy('name')->get(['id', 'name']) : collect(),
            'branchLocked' => ! empty(optional(auth()->user())->branch_id),
        ]);
    }

    private function buildAppointments(ManagementMetrics $m): array
    {
        $a = $m->appointments();
        $byDay = $m->appointmentQuery()
            ->selectRaw('date as d, COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed")
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
            ->selectRaw("SUM(CASE WHEN status = 'no show' THEN 1 ELSE 0 END) as no_show")
            ->selectRaw("SUM(CASE WHEN source = 'portal' THEN 1 ELSE 0 END) as online")
            ->groupBy('date')->orderBy('date')->get();

        return [
            'summary' => [
                ['Total', $a['total']], ['Completed', $a['completed']], ['Pending', $a['pending']],
                ['Cancelled', $a['cancelled']], ['No-show', $a['no_show']], ['No-show rate', $a['no_show_rate'] . '%'], ['Booked online', $a['online']],
            ],
            'headings' => ['Date', 'Total', 'Completed', 'Cancelled', 'No-show', 'Booked online'],
            'rows' => $byDay->map(fn ($r) => [Carbon::parse($r->d)->toDateString(), (int) $r->total, (int) $r->completed, (int) $r->cancelled, (int) $r->no_show, (int) $r->online])->all(),
            'chart' => ['type' => 'bar', 'label' => 'Appointments', 'labels' => $byDay->map(fn ($r) => Carbon::parse($r->d)->format('j M'))->all(), 'values' => $byDay->pluck('total')->map(fn ($v) => (int) $v)->all()],
            'links' => [['Open the appointment list', url('/appointments')]],
        ];
    }

    private function buildDepartments(ManagementMetrics $m): array
    {
        $rows = $m->departments();

        return [
            'summary' => [['Departments with activity', $rows->count()], ['Appointments', $rows->sum('total')]],
            'headings' => ['Department', 'Doctors seen', 'Appointments', 'Completed', 'Cancelled', 'No-show', 'Completion rate'],
            'rows' => $rows->map(fn ($r) => [$r->department, $r->doctors, $r->total, $r->completed, $r->cancelled, $r->no_show, $r->total > 0 ? round($r->completed / $r->total * 100, 1) . '%' : '-'])->all(),
            'chart' => ['type' => 'bar', 'label' => 'Appointments', 'labels' => $rows->pluck('department')->all(), 'values' => $rows->pluck('total')->all()],
            'links' => [['Manage departments', url('/departments')]],
        ];
    }

    private function buildDoctors(ManagementMetrics $m): array
    {
        $rows = $m->doctorUtilisation();

        return [
            'summary' => [['Doctors', $rows->count()], ['With a weekly schedule', $rows->where('has_schedule', true)->count()], ['Booked hours', round($rows->sum('booked_minutes') / 60, 1)]],
            'headings' => ['Doctor', 'Department', 'Appointments', 'Completed', 'No-show', 'Cancelled', 'Booked minutes', 'Clinic minutes', 'Utilisation'],
            'rows' => $rows->map(fn ($r) => [$r->name, $r->department, $r->appointments, $r->completed, $r->no_show, $r->cancelled, $r->booked_minutes, $r->capacity_minutes, $r->utilisation === null ? 'No schedule' : $r->utilisation . '%'])->all(),
            'chart' => ['type' => 'bar', 'label' => 'Utilisation %', 'labels' => $rows->where('has_schedule', true)->pluck('name')->values()->all(), 'values' => $rows->where('has_schedule', true)->pluck('utilisation')->values()->all()],
            'links' => [['Doctor register', url('/doctors')]],
        ];
    }

    private function buildOccupancy(ManagementMetrics $m): array
    {
        $beds = $m->beds();
        $wards = $m->wards();

        return [
            'summary' => [['Beds', $beds['total']], ['Occupied', $beds['occupied']], ['Available', $beds['available']], ['Occupancy', $beds['occupancy'] . '%'], ['Admitted in range', $beds['admitted_in_range']], ['Discharged in range', $beds['discharged_in_range']]],
            'headings' => ['Ward', 'Beds', 'Occupied', 'Available', 'Occupancy'],
            'rows' => $wards->map(fn ($w) => [$w->ward, $w->total, $w->occupied, $w->available, $w->occupancy . '%'])->all(),
            'chart' => ['type' => 'bar', 'label' => 'Occupancy %', 'labels' => $wards->pluck('ward')->all(), 'values' => $wards->pluck('occupancy')->all()],
            'links' => [['Ward board', url('/beds')], ['Daily occupancy and length of stay', url('/reports/occupancy')]],
        ];
    }

    private function buildStock(ManagementMetrics $m): array
    {
        $today = now()->toDateString();
        $batches = MedicineBatch::where('quantity_available', '>', 0)->get()->groupBy('medicine_id');
        $rows = Medicine::orderBy('name')->get()->map(function ($medicine) use ($batches, $today) {
            $group = $batches->get($medicine->id, collect());
            $expired = $group->filter(fn ($b) => $b->expires_on && $b->expires_on->toDateString() < $today)->sum('quantity_available');
            $usable = $group->sum('quantity_available') - $expired;
            $next = $group->filter(fn ($b) => $b->expires_on && $b->expires_on->toDateString() >= $today)->min(fn ($b) => $b->expires_on->toDateString());
            $low = (int) $medicine->reorder_level > 0 && $usable <= (int) $medicine->reorder_level;

            return [$medicine->name, $medicine->box, (int) $medicine->quantity, (int) $usable, (int) $expired, (int) $medicine->reorder_level, $next ?: '-', $low ? 'Reorder' : ($usable === 0 ? 'Out of stock' : 'OK')];
        });

        return [
            'summary' => [['Medicines', $rows->count()], ['Need reordering', $rows->where(7, 'Reorder')->count()], ['Out of stock', $rows->where(7, 'Out of stock')->count()], ['Units expired in stock', $rows->sum(4)]],
            'headings' => ['Medicine', 'Pack', 'Total units', 'Usable', 'Expired', 'Minimum', 'Next expiry', 'Status'],
            'rows' => $rows->all(),
            'chart' => null,
            'links' => [['Pharmacy alerts', url('/pharmacy/alerts')], ['Stock movement history', url('/pharmacy/movements')]],
            'dateless' => true,
        ];
    }

    private function buildExpiry(ManagementMetrics $m): array
    {
        $warning = HospitalSettings::int('pharmacy.expiry_warning_days');
        $labels = ['expired' => 'Expired', 'expiring' => 'Expiring within ' . $warning . ' days', 'ok' => 'In date', 'no-expiry' => 'No expiry recorded'];
        $batches = MedicineBatch::with('medicine:id,name')->where('quantity_available', '>', 0)
            ->orderByRaw('CASE WHEN expires_on IS NULL THEN 1 ELSE 0 END')->orderBy('expires_on')->get();
        $rows = $batches->map(fn ($b) => [
            optional($b->medicine)->name, $b->batch_no, optional($b->expires_on)->toDateString() ?: '-',
            $b->expires_on ? (int) now()->startOfDay()->diffInDays($b->expires_on, false) : '-', (int) $b->quantity_available,
            $b->cost_price !== null ? round((float) $b->cost_price * (int) $b->quantity_available, 2) : '-', $labels[$b->expiryStatus($warning)],
        ]);

        return [
            'summary' => [['Batches in stock', $rows->count()], ['Expired', $rows->where(6, 'Expired')->count()], ['Expiring soon', $rows->where(6, $labels['expiring'])->count()]],
            'headings' => ['Medicine', 'Batch', 'Expires', 'Days left', 'Units', 'Value at cost', 'Status'],
            'rows' => $rows->all(),
            'chart' => null,
            'links' => [['Medicines grouped by expiry', url('/pharmacy/expiry')]],
            'dateless' => true,
        ];
    }

    private function buildRevenue(ManagementMetrics $m): array
    {
        $r = $m->revenue();
        $s = $m->dailySeries();
        $rows = [];
        foreach ($s['labels'] as $i => $label) {
            $rows[] = [$m->range()->from->copy()->addDays($i)->toDateString(), $s['revenue'][$i]];
        }

        $summary = [['Collected', number_format($r['collected'], 2)], ['Invoiced', number_format($r['invoiced'], 2)], ['From deposits', number_format($r['from_deposits'], 2)], ['Written off', number_format($r['write_offs'], 2)], ['Outstanding now', number_format($r['outstanding']['amount'], 2)]];
        foreach ($r['by_mode'] as $mode => $amount) {
            $summary[] = [$mode, number_format($amount, 2)];
        }

        return [
            'summary' => $summary,
            'headings' => ['Date', 'Collected'],
            'rows' => $rows,
            'chart' => ['type' => 'line', 'label' => 'Collected', 'labels' => $s['labels'], 'values' => $s['revenue']],
            'links' => [['Invoices', url('/invoices')], ['Aged debtors', url('/reports/debtors')], ['Day book', url('/day-book')]],
        ];
    }

    private function buildFeedback(ManagementMetrics $m): array
    {
        $f = $m->feedback();
        $s = $m->dailySeries();
        $rows = [];
        foreach ($f['distribution'] as $stars => $n) {
            $rows[] = [$stars . ' star' . ($stars > 1 ? 's' : ''), $n, $f['count'] > 0 ? round($n / $f['count'] * 100, 1) . '%' : '-'];
        }

        return [
            'summary' => [['Responses', $f['count']], ['Overall average', $f['overall'] ?? '-'], ['Doctor', $f['doctor'] ?? '-'], ['Staff', $f['staff'] ?? '-'], ['Waiting time', $f['waiting'] ?? '-'], ['Needing attention', $f['attention']]],
            'headings' => ['Rating', 'Responses', 'Share'],
            'rows' => $rows,
            'chart' => ['type' => 'line', 'label' => 'Average rating', 'labels' => $s['labels'], 'values' => $s['satisfaction']],
            'links' => [['Feedback management', url('/feedback')]],
        ];
    }
}
