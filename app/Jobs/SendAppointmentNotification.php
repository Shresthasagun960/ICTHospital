<?php

namespace App\Jobs;

use App\Models\AppointmentNotification;
use App\Services\Notifications\AppointmentNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendAppointmentNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $notificationId)
    {
    }

    public function handle(AppointmentNotifier $notifier): void
    {
        $notifier->deliver(AppointmentNotification::find($this->notificationId));
    }
}
