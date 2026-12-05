<?php

namespace App\Console\Commands;

use App\Services\Notifications\AppointmentNotifier;
use App\Support\HospitalSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class AppointmentReminder extends Command
{
    protected $signature = 'hospital:appointment-reminder
                            {--dry-run : list the reminders that are due without sending anything}
                            {--no-retry : do not retry failed or pending notifications in this run}';

    protected $description = 'Send interval appointment reminders (for example 24h, 12h and 2h before) and retry failed notifications';

    public function handle(AppointmentNotifier $notifier)
    {
        foreach (['appointment', 'patient', 'appointment_notification'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->warn('Skipped: table ' . $table . ' is missing. Run php artisan migrate.');

                return self::SUCCESS;
            }
        }

        $channels = $notifier->channels();
        $offsets = $notifier->offsets();

        $this->line('Channels: ' . ($channels ? implode(', ', $channels) : 'none') . ' | Intervals (minutes): ' . ($offsets ? implode(', ', $offsets) : 'none'));

        foreach ($notifier->gateways() as $channel => $gateway) {
            if (in_array($channel, $channels, true) && ($problem = $gateway->configurationProblem())) {
                $this->warn($gateway->label() . ': ' . $problem);
            }
        }

        if ($this->option('dry-run')) {
            $due = $notifier->dueReminders();
            $this->info(count($due) . ' appointment(s) have a reminder due now.');
            foreach ($due as $item) {
                $this->line(sprintf(
                    '  #%d at %s, %s reminder',
                    $item['appointment']->id,
                    $item['appointment']->s_time,
                    \App\Models\AppointmentNotification::offsetLabel($item['offset'])
                ));
            }

            return self::SUCCESS;
        }

        if (! HospitalSettings::bool('reminders.enabled')) {
            $this->warn('Appointment reminders are switched off in Notification Settings. No new reminders were queued.');
        }

        $stats = $notifier->queueDueReminders();
        $this->info(sprintf(
            'Reminders: %d appointment(s) due, %d notification(s) created, %d already handled earlier.',
            $stats['due'], $stats['queued'], $stats['already']
        ));

        if (! $this->option('no-retry')) {
            $retry = $notifier->dispatchPending();
            $this->info('Retries and pending deliveries attempted: ' . $retry['attempted'] . '.');
        }

        return self::SUCCESS;
    }
}
