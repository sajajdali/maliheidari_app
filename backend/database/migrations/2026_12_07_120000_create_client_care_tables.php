<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Client follow-up ("care"): clinic sessions, body measurements, daily habits (water / walk / day report)
 * and a log of every automatic follow-up sent (aftercare, check-ins, day-40, reminders).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinic_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->string('treatment', 80);
            $table->string('area', 80)->nullable();
            $table->dateTime('scheduled_at');
            $table->string('status', 16)->default('scheduled'); // scheduled | done | cancelled | missed
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->index(['client_id', 'scheduled_at']);
            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('body_measurements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->date('measured_on');
            $table->string('area', 40);
            $table->decimal('value_cm', 5, 1);
            $table->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();
            $table->unique(['client_id', 'measured_on', 'area']);
            $table->index(['client_id', 'area', 'measured_on']);
        });

        Schema::create('daily_habits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->date('day');
            $table->unsignedTinyInteger('water_glasses')->default(0);
            $table->unsignedTinyInteger('water_target')->default(8);
            $table->boolean('walked')->nullable();
            $table->timestamp('walk_answered_at')->nullable();
            $table->string('report_text', 400)->nullable();
            $table->string('report_tone', 12)->nullable(); // good | warn
            $table->timestamp('report_sent_at')->nullable();
            $table->timestamps();
            $table->unique(['client_id', 'day']);
        });

        Schema::create('follow_up_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->string('kind', 32); // aftercare | checkin | day40 | session_reminder | water | walk | walk_ask | log_meals | day_report
            $table->string('run_key', 120)->unique();
            $table->string('title', 160)->nullable();
            $table->string('response', 16)->nullable(); // check-in answer: good | ok | bad
            $table->string('response_note', 500)->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->index(['client_id', 'kind', 'created_at']);
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->unsignedTinyInteger('water_target')->nullable()->after('push_prefs');
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn('water_target');
        });
        Schema::dropIfExists('follow_up_runs');
        Schema::dropIfExists('daily_habits');
        Schema::dropIfExists('body_measurements');
        Schema::dropIfExists('clinic_sessions');
    }
};
