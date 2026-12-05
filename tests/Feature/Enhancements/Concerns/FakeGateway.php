<?php

namespace Tests\Feature\Enhancements\Concerns;

use App\Models\Patient;
use App\Services\Notifications\DeliveryResult;
use App\Services\Notifications\NotificationGateway;

class FakeGateway implements NotificationGateway
{
    public array $sent = [];

    public function __construct(private string $channelName = 'sms', private bool $succeed = true)
    {
    }

    public function channel(): string
    {
        return $this->channelName;
    }

    public function label(): string
    {
        return 'Fake ' . $this->channelName;
    }

    public function configurationProblem(): ?string
    {
        return null;
    }

    public function recipientFor(Patient $patient): ?string
    {
        return $this->channelName === 'sms' ? (preg_replace('/\D/', '', (string) $patient->phone) ?: null) : ($patient->email ?: null);
    }

    public function send(string $recipient, string $subject, string $message): DeliveryResult
    {
        $this->sent[] = compact('recipient', 'subject', 'message');

        return $this->succeed ? DeliveryResult::sent('fake-' . count($this->sent)) : DeliveryResult::failed('Provider rejected the message');
    }
}
