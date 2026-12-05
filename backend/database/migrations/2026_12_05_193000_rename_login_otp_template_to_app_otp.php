<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Restore the SHSMS OTP pattern key to `app-otp` (provider panel name).
 * An earlier local rename to `login-otp` did not match the approved SHSMS pattern.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sms_templates')) {
            return;
        }

        $hasLogin = DB::table('sms_templates')->where('provider_name', 'login-otp')->exists();
        $hasApp = DB::table('sms_templates')->where('provider_name', 'app-otp')->exists();

        if ($hasLogin && ! $hasApp) {
            DB::table('sms_templates')
                ->where('provider_name', 'login-otp')
                ->update(['provider_name' => 'app-otp', 'updated_at' => now()]);
        } elseif ($hasLogin && $hasApp) {
            // Prefer the canonical app-otp row; drop the mistaken login-otp duplicate.
            $appId = DB::table('sms_templates')->where('provider_name', 'app-otp')->value('id');
            $loginId = DB::table('sms_templates')->where('provider_name', 'login-otp')->value('id');

            if ($appId && $loginId && Schema::hasTable('sms_logs')) {
                DB::table('sms_logs')
                    ->where('sms_template_id', $loginId)
                    ->update(['sms_template_id' => $appId, 'template_name' => 'app-otp']);
            }

            if ($loginId && Schema::hasTable('auto_rules')) {
                DB::table('auto_rules')
                    ->where('sms_template_id', $loginId)
                    ->update(['sms_template_id' => $appId]);
            }

            if ($loginId && Schema::hasTable('broadcasts')) {
                DB::table('broadcasts')
                    ->where('sms_template_id', $loginId)
                    ->update(['sms_template_id' => $appId]);
            }

            DB::table('sms_templates')->where('id', $loginId)->delete();
        }

        if (Schema::hasTable('sms_logs')) {
            DB::table('sms_logs')
                ->where('template_name', 'login-otp')
                ->update(['template_name' => 'app-otp']);
        }

        // Ensure panel setting points at the OTP pattern key (staff can change later).
        if (Schema::hasTable('settings')) {
            $existing = DB::table('settings')->where('key', 'sms.otp_template')->first();
            $current = $existing ? $this->decodedSettingValue($existing->value ?? null) : null;
            if (! $existing) {
                DB::table('settings')->insert([
                    'key' => 'sms.otp_template',
                    'value' => 'app-otp',
                    'is_encrypted' => false,
                    'updated_by_staff_id' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } elseif (in_array($current, [null, '', 'login-otp'], true)) {
                DB::table('settings')
                    ->where('key', 'sms.otp_template')
                    ->update([
                        'value' => 'app-otp',
                        'updated_at' => now(),
                    ]);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('sms_templates')) {
            return;
        }

        $hasLogin = DB::table('sms_templates')->where('provider_name', 'login-otp')->exists();
        $hasApp = DB::table('sms_templates')->where('provider_name', 'app-otp')->exists();

        if ($hasApp && ! $hasLogin) {
            DB::table('sms_templates')
                ->where('provider_name', 'app-otp')
                ->update(['provider_name' => 'login-otp', 'updated_at' => now()]);
        }

        if (Schema::hasTable('sms_logs')) {
            DB::table('sms_logs')
                ->where('template_name', 'app-otp')
                ->update(['template_name' => 'login-otp']);
        }

        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('key', 'sms.otp_template')->delete();
        }
    }

    private function decodedSettingValue(mixed $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $decoded = json_decode((string) $raw, true);
        if (is_string($decoded)) {
            return $decoded;
        }

        return is_scalar($raw) ? (string) $raw : null;
    }
};
