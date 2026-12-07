<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Delivery receipts: the service worker reports back when a push actually reached the device. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('push_logs', function (Blueprint $table) {
            $table->string('nid', 32)->nullable()->unique()->after('push_subscription_id');
            $table->timestamp('delivered_at')->nullable()->after('error');
        });
    }

    public function down(): void
    {
        Schema::table('push_logs', function (Blueprint $table) {
            $table->dropUnique(['nid']);
            $table->dropColumn(['nid', 'delivered_at']);
        });
    }
};
