<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\AppointmentNotification;
use App\Models\PatientDeposit;
use App\Models\PatientDepositTransaction;
use App\Models\PatientFeedback;
use App\Models\PharmacyAlert;
use App\Support\HospitalSettings;
use App\Support\Permissions;
use Illuminate\Support\Facades\DB;

class AlertCentre
{
    public function alerts(): array
    {
        $alerts = [];

        if (Permissions::allows('pharmacy_alert_view')) {
            $alerts = array_merge($alerts, $this->pharmacy());
        }
        if (Permissions::allows('notification_log_view')) {
            $alerts = array_merge($alerts, $this->notifications());
        }
        if (Permissions::allows('appointment_view')) {
            $alerts = array_merge($alerts, $this->appointments());
        }
        if (Permissions::allows('patient_deposit') || Permissions::allows('view_payment_reports')) {
            $alerts = array_merge($alerts, $this->money());
        }
        if (Permissions::allows('feedback_view')) {
            $alerts = array_merge($alerts, $this->feedback());
        }
        if (Permissions::allows('bed_view')) {
            $alerts = array_merge($alerts, $this->beds());
        }

        $order = ['danger' => 0, 'warning' => 1, 'info' => 2];
        usort($alerts, fn ($a, $b) => [$order[$a['level']], -$a['count']] <=> [$order[$b['level']], -$b['count']]);

        return $alerts;
    }

    public function summary(): array
    {
        $alerts = $this->alerts();

        return [
            'danger' => count(array_filter($alerts, fn ($a) => $a['level'] === 'danger')),
            'warning' => count(array_filter($alerts, fn ($a) => $a['level'] === 'warning')),
            'info' => count(array_filter($alerts, fn ($a) => $a['level'] === 'info')),
            'total' => count($alerts),
        ];
    }

    private function pharmacy(): array
    {
        $out = [];
        $counts = PharmacyAlert::where('status', 'open')->selectRaw('type, COUNT(*) as n')->groupBy('type')->pluck('n', 'type');
        $acknowledged = PharmacyAlert::where('status', 'acknowledged')->count();

        if (($counts['expired'] ?? 0) > 0) {
            $out[] = $this->make('danger', 'pharmacy', 'Expired medicine in stock', (int) $counts['expired'],
                'Batches past their expiry date still hold stock. They cannot be dispensed and should be written off.',
                url('/pharmacy/alerts?type=expired'));
        }
        if (($counts['low_stock'] ?? 0) > 0) {
            $out[] = $this->make('warning', 'pharmacy', 'Medicines at or below minimum stock', (int) $counts['low_stock'],
                'Usable stock has reached the minimum level set on the medicine. Reorder needed.',
                url('/pharmacy/alerts?type=low_stock'));
        }
        if (($counts['expiring'] ?? 0) > 0) {
            $out[] = $this->make('warning', 'pharmacy', 'Medicine batches expiring soon', (int) $counts['expiring'],
                'Batches that expire within ' . HospitalSettings::int('pharmacy.expiry_warning_days') . ' days.',
                url('/pharmacy/alerts?type=expiring'));
        }
        if ($acknowledged > 0) {
            $out[] = $this->make('info', 'pharmacy', 'Acknowledged pharmacy alerts still active', $acknowledged,
                'Someone has seen these, but the stock condition has not cleared yet.',
                url('/pharmacy/alerts?status=acknowledged'));
        }

        return $out;
    }

    private function notifications(): array
    {
        $out = [];
        $max = max(1, HospitalSettings::int('reminders.max_attempts'));
        $final = AppointmentNotification::where('status', 'failed')->where('attempts', '>=', $max)->where('created_at', '>=', now()->subDays(7))->count();
        $retrying = AppointmentNotification::where('status', 'failed')->where('attempts', '<', $max)->count();
        $skipped = AppointmentNotification::where('status', 'skipped')->where('created_at', '>=', now()->subDays(7))->count();

        if ($final > 0) {
            $out[] = $this->make('danger', 'notifications', 'Appointment notifications that failed permanently', $final,
                'Delivery failed after ' . $max . ' attempt(s) in the last 7 days. Check the provider settings and retry.',
                url('/notifications?status=failed'));
        }
        if ($retrying > 0) {
            $out[] = $this->make('warning', 'notifications', 'Appointment notifications waiting to retry', $retrying,
                'These failed once and will be retried automatically.', url('/notifications?status=failed'));
        }
        if ($skipped > 0) {
            $out[] = $this->make('info', 'notifications', 'Patients without contact details for reminders', $skipped,
                'Reminders were skipped in the last 7 days because the patient has no phone number or email.',
                url('/notifications?status=skipped'));
        }

        return $out;
    }

    private function appointments(): array
    {
        $out = [];
        $today = now()->toDateString();

        $online = Appointment::where('source', 'portal')->where('registration_time', '>=', now()->subDay()->toDateTimeString())->count();
        if ($online > 0) {
            $out[] = $this->make('info', 'appointments', 'New online bookings in the last 24 hours', $online,
                'Appointments the patients booked themselves through the portal.', url('/appointments?source=portal&date=' . $today));
        }

        $cancelled = Appointment::where('status', 'cancelled')->where('cancelled_at', '>=', now()->subDay())->count();
        if ($cancelled > 0) {
            $out[] = $this->make('info', 'appointments', 'Appointments cancelled in the last 24 hours', $cancelled,
                'Freed slots can be offered to other patients.', url('/appointments?status=cancelled&date=' . $today));
        }

        $overdue = Appointment::whereDate('date', $today)->where('status', 'scheduled')->where('s_time', '<', now()->subMinutes(30)->toDateTimeString())->count();
        if ($overdue > 0) {
            $out[] = $this->make('warning', 'appointments', 'Patients more than 30 minutes late today', $overdue,
                'Still marked as scheduled. Check them in or mark as no show.', url('/appointments?status=scheduled&date=' . $today));
        }

        return $out;
    }

    private function money(): array
    {
        $out = [];

        $paid = DB::table('invoice_payment')->selectRaw('payment_id, SUM(amount) as paid')->groupBy('payment_id');
        $aged = DB::table('payment')
            ->leftJoinSub($paid, 'p', 'p.payment_id', '=', 'payment.id')
            ->where('payment.date', '<', now()->subDays(30)->toDateString())
            ->whereRaw('CAST(payment.gross_total AS DECIMAL(15,2)) - COALESCE(p.paid, 0) > 0.004')
            ->count();
        if ($aged > 0 && \App\Support\Permissions::allows('view_payment_reports')) {
            $out[] = $this->make('warning', 'payments', 'Invoices unpaid for more than 30 days', $aged,
                'See the aged debtors report.', url('/reports/debtors'));
        }

        $withBalance = PatientDeposit::whereRaw('amount - applied_amount - refunded_amount > 0.004')->distinct()->pluck('patient_id')->filter();
        if ($withBalance->isNotEmpty()) {
            $applicable = DB::table('payment')
                ->leftJoinSub($paid, 'p', 'p.payment_id', '=', 'payment.id')
                ->whereIn('payment.patient', $withBalance)
                ->whereRaw('CAST(payment.gross_total AS DECIMAL(15,2)) - COALESCE(p.paid, 0) > 0.004')
                ->distinct()
                ->count('payment.patient');
            if ($applicable > 0) {
                $out[] = $this->make('info', 'deposits', 'Patients with unused deposits and unpaid invoices', $applicable,
                    'Their deposit could be applied to the outstanding balance.', url('/deposits?with=outstanding'));
            }
        }

        $refunds = PatientDepositTransaction::where('type', 'refund')->where('created_at', '>=', now()->subDays(7))->count();
        if ($refunds > 0) {
            $out[] = $this->make('info', 'deposits', 'Deposit refunds in the last 7 days', $refunds,
                'Each refund is recorded with its reason and the member of staff who made it.', url('/deposits/report?range=custom&from=' . now()->subDays(6)->toDateString() . '&to=' . now()->toDateString()));
        }

        return $out;
    }

    private function feedback(): array
    {
        $count = PatientFeedback::where('needs_attention', true)->where('status', 'new')->count();
        if ($count === 0) {
            return [];
        }

        return [$this->make('danger', 'feedback', 'Negative patient feedback waiting for review', $count,
            'Ratings at or below ' . HospitalSettings::int('feedback.attention_threshold') . ' stars that nobody has reviewed yet.',
            url('/feedback?attention=1&status=new'))];
    }

    private function beds(): array
    {
        $total = (int) DB::table('bed')->count();
        if ($total === 0) {
            return [];
        }
        $occupied = (int) DB::table('alloted_bed')->whereNull('d_time')->count();
        $rate = $occupied / $total * 100;
        if ($rate < 90) {
            return [];
        }

        return [$this->make($rate >= 100 ? 'danger' : 'warning', 'beds', 'Bed occupancy at ' . round($rate) . '%', $total - $occupied,
            ($total - $occupied) . ' bed(s) free out of ' . $total . '.', url('/beds'))];
    }

    private function make(string $level, string $area, string $title, int $count, string $detail, string $link): array
    {
        return compact('level', 'area', 'title', 'count', 'detail', 'link');
    }
}
