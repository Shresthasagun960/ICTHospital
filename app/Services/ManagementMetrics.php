<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorSlot;
use App\Models\PatientDeposit;
use App\Models\PatientDepositTransaction;
use App\Models\PatientFeedback;
use App\Support\DateRange;
use App\Support\PaymentModes;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ManagementMetrics
{
    public function __construct(private DateRange $range, private ?int $branchId = null)
    {
    }

    public static function for(DateRange $range, ?int $branchId = null): self
    {
        return new self($range, $branchId);
    }

    public function range(): DateRange
    {
        return $this->range;
    }

    public function branchId(): ?int
    {
        return $this->branchId;
    }

    public function patients(): array
    {
        return [
            'total' => (int) DB::table('patient')->count(),
            'new' => (int) DB::table('patient')
                ->whereBetween('add_date', [$this->range->fromDate(), $this->range->toDate()])
                ->count(),
        ];
    }

    public function appointmentQuery()
    {
        return Appointment::query()
            ->whereBetween('date', [$this->range->fromDate(), $this->range->toDate()])
            ->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId));
    }

    public function appointments(): array
    {
        $counts = $this->appointmentQuery()
            ->selectRaw('status, COUNT(*) as n')
            ->groupBy('status')
            ->pluck('n', 'status')
            ->map(fn ($n) => (int) $n);

        $completed = (int) ($counts['completed'] ?? 0);
        $cancelled = (int) ($counts['cancelled'] ?? 0);
        $noShow = (int) ($counts['no show'] ?? 0);
        $pending = (int) ($counts['scheduled'] ?? 0) + (int) ($counts['arrived'] ?? 0) + (int) ($counts['in consultation'] ?? 0);
        $total = (int) $counts->sum();
        $attended = $completed + $noShow;

        return [
            'total' => $total,
            'completed' => $completed,
            'pending' => $pending,
            'cancelled' => $cancelled,
            'no_show' => $noShow,
            'no_show_rate' => $attended > 0 ? round($noShow / $attended * 100, 1) : 0.0,
            'online' => (int) $this->appointmentQuery()->where('source', 'portal')->count(),
            'by_status' => $counts->all(),
        ];
    }

    public function departments(): Collection
    {
        return $this->appointmentQuery()
            ->leftJoin('doctor', 'doctor.id', '=', 'appointment.doctor')
            ->selectRaw("COALESCE(NULLIF(doctor.department, ''), 'Unassigned') as department")
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN appointment.status = 'completed' THEN 1 ELSE 0 END) as completed")
            ->selectRaw("SUM(CASE WHEN appointment.status = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
            ->selectRaw("SUM(CASE WHEN appointment.status = 'no show' THEN 1 ELSE 0 END) as no_show")
            ->selectRaw('COUNT(DISTINCT appointment.doctor) as doctors')
            ->groupBy(DB::raw("COALESCE(NULLIF(doctor.department, ''), 'Unassigned')"))
            ->orderByDesc('total')
            ->get()
            ->map(fn ($r) => (object) [
                'department' => $r->department,
                'total' => (int) $r->total,
                'completed' => (int) $r->completed,
                'cancelled' => (int) $r->cancelled,
                'no_show' => (int) $r->no_show,
                'doctors' => (int) $r->doctors,
            ]);
    }

    public function doctorUtilisation(): Collection
    {
        $doctors = Doctor::orderBy('name')->get(['id', 'name', 'department']);
        $slots = DoctorSlot::where('active', true)->get()->groupBy('doctor_id');
        $today = now()->startOfDay();

        $booked = $this->appointmentQuery()
            ->where('status', '<>', 'cancelled')
            ->get(['doctor', 's_time', 'e_time', 'status'])
            ->groupBy('doctor');

        $all = $this->appointmentQuery()
            ->selectRaw('doctor, COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed")
            ->selectRaw("SUM(CASE WHEN status = 'no show' THEN 1 ELSE 0 END) as no_show")
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
            ->groupBy('doctor')
            ->get()
            ->keyBy('doctor');

        $weekdays = [];
        foreach (CarbonPeriod::create($this->range->from->copy()->startOfDay(), $this->range->to->copy()->startOfDay()) as $day) {
            $weekdays[$day->dayOfWeek] = ($weekdays[$day->dayOfWeek] ?? 0) + 1;
        }

        return $doctors->map(function ($doctor) use ($slots, $booked, $all, $weekdays, $today) {
            $capacity = 0;
            foreach ($slots->get($doctor->id, collect()) as $slot) {
                $minutes = (int) max(0, Carbon::parse($slot->start_time)->diffInMinutes(Carbon::parse($slot->end_time)));
                $capacity += $minutes * ($weekdays[(int) $slot->weekday] ?? 0);
            }

            $bookedMinutes = $booked->get($doctor->id, collect())->sum(function ($a) {
                return ($a->s_time && $a->e_time) ? max(0, Carbon::parse($a->s_time)->diffInMinutes(Carbon::parse($a->e_time))) : 0;
            });

            $row = $all->get($doctor->id);

            return (object) [
                'id' => $doctor->id,
                'name' => $doctor->name,
                'department' => $doctor->department ?: 'Unassigned',
                'appointments' => (int) ($row->total ?? 0),
                'completed' => (int) ($row->completed ?? 0),
                'no_show' => (int) ($row->no_show ?? 0),
                'cancelled' => (int) ($row->cancelled ?? 0),
                'booked_minutes' => (int) $bookedMinutes,
                'capacity_minutes' => $capacity,
                'utilisation' => $capacity > 0 ? round(min(999, $bookedMinutes / $capacity * 100), 1) : null,
                'has_schedule' => $slots->has($doctor->id),
                'today_free_slots' => $slots->has($doctor->id) ? count(\App\Support\DoctorSchedule::freeSlots($doctor->id, $today->toDateString())) : null,
            ];
        })->sortByDesc('appointments')->values();
    }

    public function beds(): array
    {
        $total = Schema::hasTable('bed') ? (int) DB::table('bed')->count() : 0;
        $occupied = Schema::hasTable('alloted_bed') ? (int) DB::table('alloted_bed')->whereNull('d_time')->count() : 0;

        return [
            'total' => $total,
            'occupied' => $occupied,
            'available' => max(0, $total - $occupied),
            'occupancy' => $total > 0 ? round($occupied / $total * 100, 1) : 0.0,
            'admitted_in_range' => Schema::hasTable('alloted_bed') ? (int) DB::table('alloted_bed')
                ->whereBetween('a_time', [$this->range->from->toDateTimeString(), $this->range->to->toDateTimeString()])->count() : 0,
            'discharged_in_range' => Schema::hasTable('alloted_bed') ? (int) DB::table('alloted_bed')
                ->whereBetween('d_time', [$this->range->from->toDateTimeString(), $this->range->to->toDateTimeString()])->count() : 0,
        ];
    }

    public function wards(): Collection
    {
        if (! Schema::hasTable('bed')) {
            return collect();
        }

        $categories = Schema::hasTable('bed_category') ? DB::table('bed_category')->pluck('category', 'id') : collect();
        $openByBed = DB::table('alloted_bed')->whereNull('d_time')->pluck('bed_id')->filter()->flip();

        return DB::table('bed')->get(['id', 'category'])
            ->groupBy(fn ($bed) => $categories[$bed->category] ?? ($bed->category ?: 'Unassigned'))
            ->map(function ($beds, $ward) use ($openByBed) {
                $occupied = $beds->filter(fn ($b) => isset($openByBed[$b->id]))->count();
                $total = $beds->count();

                return (object) [
                    'ward' => $ward,
                    'total' => $total,
                    'occupied' => $occupied,
                    'available' => $total - $occupied,
                    'occupancy' => $total > 0 ? round($occupied / $total * 100, 1) : 0.0,
                ];
            })->sortBy('ward')->values();
    }

    public function revenue(): array
    {
        $payments = DB::table('invoice_payment')
            ->join('payment', 'payment.id', '=', 'invoice_payment.payment_id')
            ->whereBetween('invoice_payment.paid_at', [$this->range->from->toDateTimeString(), $this->range->to->toDateTimeString()])
            ->when($this->branchId, fn ($q) => $q->where('payment.branch_id', $this->branchId))
            ->get(['invoice_payment.amount', 'invoice_payment.method', 'invoice_payment.paid_at']);

        $collected = 0.0;
        $writeOffs = 0.0;
        $fromDeposits = 0.0;
        $byMode = [];
        foreach ($payments as $p) {
            if (PaymentModes::isWriteOff($p->method)) {
                $writeOffs += (float) $p->amount;
                continue;
            }
            $collected += (float) $p->amount;
            if (PaymentModes::isDeposit($p->method)) {
                $fromDeposits += (float) $p->amount;
                $byMode['Patient deposit'] = ($byMode['Patient deposit'] ?? 0) + (float) $p->amount;
                continue;
            }
            $label = PaymentModes::labels()[PaymentModes::bucket($p->method)];
            $byMode[$label] = ($byMode[$label] ?? 0) + (float) $p->amount;
        }

        $invoiced = (float) DB::table('payment')
            ->whereBetween('date', [$this->range->fromDate(), $this->range->toDate()])
            ->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId))
            ->sum(DB::raw('CAST(gross_total AS DECIMAL(15,2))'));

        return [
            'collected' => round($collected, 2),
            'invoiced' => round($invoiced, 2),
            'write_offs' => round($writeOffs, 2),
            'from_deposits' => round($fromDeposits, 2),
            'by_mode' => array_map(fn ($v) => round($v, 2), $byMode),
            'outstanding' => $this->outstanding(),
        ];
    }

    public function outstanding(): array
    {
        $paid = DB::table('invoice_payment')->selectRaw('payment_id, SUM(amount) as paid')->groupBy('payment_id');

        $rows = DB::table('payment')
            ->leftJoinSub($paid, 'p', 'p.payment_id', '=', 'payment.id')
            ->when($this->branchId, fn ($q) => $q->where('payment.branch_id', $this->branchId))
            ->whereRaw('CAST(payment.gross_total AS DECIMAL(15,2)) - COALESCE(p.paid, 0) > 0.004')
            ->selectRaw('COUNT(*) as invoices, COALESCE(SUM(CAST(payment.gross_total AS DECIMAL(15,2)) - COALESCE(p.paid, 0)), 0) as owed')
            ->first();

        return ['invoices' => (int) ($rows->invoices ?? 0), 'amount' => round((float) ($rows->owed ?? 0), 2)];
    }

    public function deposits(): array
    {
        $base = PatientDeposit::query()->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId));
        $held = (clone $base)->selectRaw('COALESCE(SUM(amount - applied_amount - refunded_amount), 0) as held, COUNT(DISTINCT patient_id) as patients')
            ->whereRaw('amount - applied_amount - refunded_amount > 0.004')
            ->first();

        $tx = PatientDepositTransaction::query()
            ->whereBetween('created_at', [$this->range->from, $this->range->to])
            ->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId))
            ->selectRaw('type, COALESCE(SUM(amount), 0) as total, COUNT(*) as n')
            ->groupBy('type')
            ->get()
            ->keyBy('type');

        return [
            'held' => round((float) ($held->held ?? 0), 2),
            'patients' => (int) ($held->patients ?? 0),
            'received' => round((float) ($tx['deposit']->total ?? 0), 2),
            'received_count' => (int) ($tx['deposit']->n ?? 0),
            'applied' => round((float) ($tx['application']->total ?? 0), 2),
            'refunded' => round((float) ($tx['refund']->total ?? 0), 2),
        ];
    }

    public function feedbackQuery()
    {
        return PatientFeedback::query()
            ->where('is_hidden', false)
            ->whereBetween('created_at', [$this->range->from, $this->range->to])
            ->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId));
    }

    public function feedback(): array
    {
        $row = $this->feedbackQuery()
            ->selectRaw('COUNT(*) as n, AVG(overall_rating) as overall, AVG(doctor_rating) as doctor, AVG(staff_rating) as staff, AVG(waiting_rating) as waiting')
            ->selectRaw('SUM(CASE WHEN needs_attention = 1 THEN 1 ELSE 0 END) as attention')
            ->first();

        $distribution = array_fill_keys([5, 4, 3, 2, 1], 0);
        foreach ($this->feedbackQuery()->selectRaw('overall_rating, COUNT(*) as n')->groupBy('overall_rating')->pluck('n', 'overall_rating') as $rating => $n) {
            $distribution[(int) $rating] = (int) $n;
        }

        $round = fn ($v) => $v === null ? null : round((float) $v, 2);

        return [
            'count' => (int) ($row->n ?? 0),
            'overall' => $round($row->overall ?? null),
            'doctor' => $round($row->doctor ?? null),
            'staff' => $round($row->staff ?? null),
            'waiting' => $round($row->waiting ?? null),
            'attention' => (int) ($row->attention ?? 0),
            'distribution' => $distribution,
            'unreviewed' => (int) PatientFeedback::where('status', 'new')->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId))->count(),
        ];
    }

    public function dailySeries(): array
    {
        $labels = [];
        $appointments = [];
        $revenue = [];
        $satisfaction = [];

        $apptByDay = $this->appointmentQuery()->selectRaw('date as d, COUNT(*) as n')->groupBy('date')->pluck('n', 'd')
            ->mapWithKeys(fn ($n, $d) => [Carbon::parse($d)->toDateString() => (int) $n]);

        $revByDay = [];
        DB::table('invoice_payment')
            ->join('payment', 'payment.id', '=', 'invoice_payment.payment_id')
            ->whereBetween('invoice_payment.paid_at', [$this->range->from->toDateTimeString(), $this->range->to->toDateTimeString()])
            ->when($this->branchId, fn ($q) => $q->where('payment.branch_id', $this->branchId))
            ->get(['invoice_payment.amount', 'invoice_payment.method', 'invoice_payment.paid_at'])
            ->each(function ($p) use (&$revByDay) {
                if (! PaymentModes::isWriteOff($p->method)) {
                    $d = substr((string) $p->paid_at, 0, 10);
                    $revByDay[$d] = ($revByDay[$d] ?? 0) + (float) $p->amount;
                }
            });

        $fbByDay = $this->feedbackQuery()->get(['created_at', 'overall_rating'])
            ->groupBy(fn ($f) => $f->created_at->toDateString())
            ->map(fn ($g) => round($g->avg('overall_rating'), 2));

        foreach (CarbonPeriod::create($this->range->from->copy()->startOfDay(), $this->range->to->copy()->startOfDay()) as $day) {
            $d = $day->toDateString();
            $labels[] = $day->format('j M');
            $appointments[] = $apptByDay[$d] ?? 0;
            $revenue[] = round($revByDay[$d] ?? 0, 2);
            $satisfaction[] = $fbByDay[$d] ?? null;
        }

        return compact('labels', 'appointments', 'revenue', 'satisfaction');
    }
}
