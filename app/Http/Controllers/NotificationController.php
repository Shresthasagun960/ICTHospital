<?php

namespace App\Http\Controllers;

use App\Models\AppointmentNotification;
use App\Models\Patient;
use App\Services\Notifications\AppointmentNotifier;
use App\Support\AuditLog;
use App\Support\HospitalSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\ValidationException;

class NotificationController extends BaseController
{
    public function __construct(private AppointmentNotifier $notifier)
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $filters = [
            'status' => (string) $request->input('status', ''),
            'type' => (string) $request->input('type', ''),
            'channel' => (string) $request->input('channel', ''),
            'from' => (string) $request->input('from', now()->subDays(13)->toDateString()),
            'to' => (string) $request->input('to', now()->toDateString()),
        ];

        $query = AppointmentNotification::query()
            ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['type'] !== '', fn ($q) => $q->where('type', $filters['type']))
            ->when($filters['channel'] !== '', fn ($q) => $q->where('channel', $filters['channel']))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['from']), fn ($q) => $q->where('created_at', '>=', $filters['from'] . ' 00:00:00'))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['to']), fn ($q) => $q->where('created_at', '<=', $filters['to'] . ' 23:59:59'));

        $summary = (clone $query)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $logs = $query->orderByDesc('id')->paginate(30)->withQueryString();

        return view('app.notifications.index', [
            'logs' => $logs,
            'filters' => $filters,
            'summary' => $summary,
            'patients' => Patient::whereIn('id', $logs->pluck('patient_id')->filter()->unique())->pluck('name', 'id'),
            'statuses' => AppointmentNotification::STATUSES,
            'types' => AppointmentNotification::TYPES,
            'gateways' => $this->notifier->gateways(),
            'channels' => $this->notifier->channels(),
            'maxAttempts' => HospitalSettings::int('reminders.max_attempts'),
        ]);
    }

    public function settings()
    {
        return view('app.notifications.settings', [
            'settings' => HospitalSettings::all(),
            'gateways' => $this->notifier->gateways(),
            'offsets' => $this->notifier->offsets(),
            'channels' => $this->notifier->channels(),
            'due' => count($this->notifier->dueReminders()),
        ]);
    }

    public function saveSettings(Request $request)
    {
        $data = $request->validate([
            'enabled' => 'nullable|boolean',
            'confirmations' => 'nullable|boolean',
            'cancellations' => 'nullable|boolean',
            'offsets' => 'nullable|array',
            'offsets.*' => 'nullable|integer|min:15|max:20160',
            'channels' => 'nullable|array',
            'channels.*' => 'in:' . implode(',', array_keys($this->notifier->gateways())),
            'max_attempts' => 'required|integer|min:1|max:10',
            'retry_minutes' => 'required|integer|min:1|max:1440',
            'country_code' => ['required', 'regex:/^\d{1,4}$/'],
        ], [
            'offsets.*.min' => 'A reminder interval must be at least 15 minutes.',
            'offsets.*.max' => 'A reminder interval can be at most 14 days (20160 minutes).',
        ]);

        $offsets = array_values(array_unique(array_filter(array_map('intval', $data['offsets'] ?? []), fn ($v) => $v > 0)));
        rsort($offsets);

        if (! empty($data['enabled']) && empty($offsets)) {
            throw ValidationException::withMessages(['offsets' => 'Add at least one reminder interval, or switch reminders off.']);
        }

        HospitalSettings::set([
            'reminders.enabled' => ! empty($data['enabled']) ? '1' : '0',
            'reminders.confirmations' => ! empty($data['confirmations']) ? '1' : '0',
            'reminders.cancellations' => ! empty($data['cancellations']) ? '1' : '0',
            'reminders.offsets' => implode(',', $offsets),
            'reminders.channels' => implode(',', $data['channels'] ?? []),
            'reminders.max_attempts' => $data['max_attempts'],
            'reminders.retry_minutes' => $data['retry_minutes'],
            'reminders.country_code' => $data['country_code'],
        ], auth()->id());

        AuditLog::record('notifications', 'Updated appointment notification settings', null, ['offsets' => $offsets, 'channels' => $data['channels'] ?? []]);

        return redirect('/notifications/settings')->with('success', 'Notification settings saved.');
    }

    public function retry($id)
    {
        $log = AppointmentNotification::findOrFail($id);

        if (! in_array($log->status, ['failed', 'skipped'], true)) {
            return redirect()->back()->with('error', 'Only failed or skipped notifications can be retried.');
        }

        $log = $this->notifier->retry($log);
        AuditLog::record('notifications', 'Manually retried notification #' . $log->id, $log);

        $message = 'Retry finished: ' . (AppointmentNotification::STATUSES[$log->status] ?? $log->status) . ($log->last_error ? ' (' . $log->last_error . ')' : '') . '.';

        return redirect()->back()->with($log->status === 'sent' ? 'success' : 'error', $message);
    }

    public function run()
    {
        Artisan::call('hospital:appointment-reminder');
        AuditLog::record('notifications', 'Ran the appointment reminder job manually');

        return redirect('/notifications')->with('success', trim(Artisan::output()));
    }
}
