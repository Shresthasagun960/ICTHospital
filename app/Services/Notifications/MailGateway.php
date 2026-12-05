<?php

namespace App\Services\Notifications;

use App\Models\Patient;
use Illuminate\Support\Facades\Mail;

class MailGateway implements NotificationGateway
{
    private const NON_DELIVERING = ['log', 'array'];

    public function channel(): string
    {
        return 'email';
    }

    public function label(): string
    {
        return 'Email';
    }

    public function configurationProblem(): ?string
    {
        $mailer = (string) config('mail.default');

        if ($mailer === '' || ! config('mail.mailers.' . $mailer)) {
            return 'Email is not configured: no mail transport is set in MAIL_MAILER.';
        }

        if (in_array($mailer, self::NON_DELIVERING, true)) {
            return "Email transport '{$mailer}' records messages without delivering them. Set MAIL_MAILER to smtp (or another real transport) to deliver.";
        }

        return null;
    }

    public function recipientFor(Patient $patient): ?string
    {
        $email = trim((string) $patient->email);

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    public function send(string $recipient, string $subject, string $message): DeliveryResult
    {
        $mailer = (string) config('mail.default');

        if ($mailer === '' || ! config('mail.mailers.' . $mailer)) {
            return DeliveryResult::failed('Email is not configured: no mail transport is set in MAIL_MAILER.');
        }

        try {
            Mail::raw($message, function ($mail) use ($recipient, $subject) {
                $mail->to($recipient)->subject($subject);
            });
        } catch (\Throwable $e) {
            return DeliveryResult::failed('Mail transport error: ' . mb_substr($e->getMessage(), 0, 300));
        }

        if (in_array($mailer, self::NON_DELIVERING, true)) {
            return DeliveryResult::logged("Written to the '{$mailer}' mail transport only; not delivered to the patient.");
        }

        return DeliveryResult::sent('mail:' . $mailer);
    }
}
