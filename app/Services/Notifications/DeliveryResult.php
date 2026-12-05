<?php

namespace App\Services\Notifications;

class DeliveryResult
{
    private function __construct(
        public readonly string $status,
        public readonly ?string $reference = null,
        public readonly ?string $error = null
    ) {
    }

    public static function sent(?string $reference = null): self
    {
        return new self('sent', $reference);
    }

    public static function logged(string $note): self
    {
        return new self('logged', null, $note);
    }

    public static function failed(string $error): self
    {
        return new self('failed', null, $error);
    }

    public function succeeded(): bool
    {
        return $this->status !== 'failed';
    }
}
