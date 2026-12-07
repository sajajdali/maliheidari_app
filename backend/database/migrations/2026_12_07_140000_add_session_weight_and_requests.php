<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Weight recorded at each clinic session + client-side "I want a session" requests. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinic_sessions', function (Blueprint $table) {
            $table->decimal('weight_kg', 5, 1)->nullable()->after('area');
        });

        Schema::create('session_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->string('treatment', 80)->nullable();
            $table->string('when', 16)->default('asap'); // asap | this_week | next_week | date
            $table->date('preferred_date')->nullable();
            $table->string('time_pref', 12)->default('any'); // morning | noon | evening | any
            $table->string('note', 500)->nullable();
            $table->string('status', 16)->default('pending'); // pending | scheduled | cancelled | dismissed
            $table->foreignId('clinic_session_id')->nullable()->constrained('clinic_sessions')->nullOnDelete();
            $table->foreignId('handled_by_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
            $table->index(['client_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_requests');
        Schema::table('clinic_sessions', function (Blueprint $table) {
            $table->dropColumn('weight_kg');
        });
    }
};
