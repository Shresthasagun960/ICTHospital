<?php

namespace App\Services\Notifications;

use App\Http\Controllers\ICTCoreController;
use App\Models\Patient;
use App\Support\HospitalSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class IctcoreSmsGateway implements NotificationGateway
{
    public function channel(): string
    {
        return 'sms';
    }

    public function label(): string
    {
        return 'SMS (ICTCore)';
    }

    public function configurationProblem(): ?string
    {
        if (! Schema::hasTable('ictcore_integration')) {
            return 'SMS provider is not configured: the ICTCore integration table is missing.';
        }

        $integration = DB::table('ictcore_integration')->where('method', 'ictcore')->first();

        if (! $integration || empty($integration->ictcore_url) || empty($integration->ictcore_user) || empty($integration->ictcore_password)) {
            return 'SMS provider is not configured: add the ICTCore URL, user and password under ICTCore, Integration.';
        }

        return null;
    }

    public function recipientFor(Patient $patient): ?string
    {
        $phone = trim((string) $patient->phone);
        if ($phone === '') {
            return null;
        }

        if (preg_match('~^0\d+$~', $phone)) {
            $phone = HospitalSettings::get('reminders.country_code', '92') . substr($phone, 1);
        }

        $digits = preg_replace('/\D/', '', $phone);

        return strlen($digits) >= 10 ? $digits : null;
    }

    public function send(string $recipient, string $subject, string $message): DeliveryResult
    {
        if ($problem = $this->configurationProblem()) {
            return DeliveryResult::failed($problem);
        }

        try {
            $api = new ICTCoreController();

            $contactId = $api->ictcore_api('contacts', 'POST', [
                'first_name' => 'Patient',
                'last_name' => '',
                'phone' => $recipient,
                'email' => '',
            ]);
            if (! is_numeric($contactId)) {
                return DeliveryResult::failed('ICTCore did not accept the contact.');
            }

            $textId = $api->ictcore_api('messages/texts', 'POST', [
                'name' => 'appointment_notification',
                'data' => $message,
                'type' => 'utf-8',
                'description' => $subject,
            ]);
            if (! is_numeric($textId)) {
                return DeliveryResult::failed('ICTCore did not accept the message text.');
            }

            $programId = $api->ictcore_api('programs/sendsms', 'POST', [
                'name' => 'appointment_notification',
                'text_id' => $textId,
            ]);
            if (! is_numeric($programId)) {
                return DeliveryResult::failed('ICTCore did not create the SMS program.');
            }

            $transmissionId = $api->ictcore_api('transmissions', 'POST', [
                'title' => $subject,
                'program_id' => $programId,
                'contact_id' => $contactId,
                'origin' => 'icthospital',
                'direction' => 'outbound',
            ]);
            if (! is_numeric($transmissionId)) {
                return DeliveryResult::failed('ICTCore did not create the transmission.');
            }

            $api->ictcore_api('transmissions/' . $transmissionId . '/send', 'POST', []);

            return DeliveryResult::sent('ictcore-transmission-' . $transmissionId);
        } catch (\Throwable $e) {
            return DeliveryResult::failed('ICTCore request failed: ' . mb_substr($e->getMessage(), 0, 300));
        }
    }
}
