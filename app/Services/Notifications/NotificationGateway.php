<?php

namespace App\Services\Notifications;

use App\Models\Patient;

interface NotificationGateway
{
    public function channel(): string;

    public function label(): string;

    public function configurationProblem(): ?string;

    public function recipientFor(Patient $patient): ?string;

    public function send(string $recipient, string $subject, string $message): DeliveryResult;
}
