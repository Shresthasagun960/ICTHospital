<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AuditLog
{
    public static function record(string $logName, string $description, ?Model $subject = null, array $properties = []): void
    {
        try {
            if (! Schema::hasTable(config('activitylog.table_name', 'activity_log'))) {
                return;
            }

            $entry = activity($logName)->withProperties($properties);

            if ($subject) {
                $entry->performedOn($subject);
            }

            if ($user = auth()->user()) {
                $entry->causedBy($user);
            }

            $entry->log($description);
        } catch (\Throwable $e) {
            Log::warning('Audit log write failed: ' . $e->getMessage());
        }
    }
}
