<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "No logs for N days" follow-ups go as in-app message + push notification only (no SMS cost).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('auto_rules')
            ->where('condition_type', 'no_log_streak')
            ->update(['channel_sms' => false, 'channel_app' => true, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // keep: re-enable from the panel if ever needed
    }
};
