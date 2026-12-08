<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One row per clinic visit: with the InBody device (kind=inbody, linked scan)
 * or without it (kind=manual, body data entered by staff + the confirmed/edited targets).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_visits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 12); // inbody | manual
            $t->foreignId('inbody_scan_id')->nullable()->constrained('inbody_scans')->nullOnDelete();
            $t->unsignedBigInteger('staff_id')->nullable();
            $t->date('visited_on');
            $t->decimal('weight_kg', 5, 1)->nullable();
            $t->unsignedSmallInteger('bmr_kcal')->nullable();
            $t->unsignedSmallInteger('maintenance_kcal')->nullable();
            $t->unsignedSmallInteger('daily_kcal')->nullable();
            $t->unsignedSmallInteger('protein_g')->nullable();
            $t->unsignedSmallInteger('carbs_g')->nullable();
            $t->unsignedSmallInteger('fat_g')->nullable();
            $t->unsignedSmallInteger('fiber_g')->nullable();
            $t->json('data')->nullable(); // bmi, frame, ffm, target, edited fields…
            $t->timestamps();
            $t->index(['client_id', 'visited_on']);
            $t->unique('inbody_scan_id');
        });

        // backfill: confirmed InBody scans + earlier "بدون InBody" weigh-ins
        $now = now();
        foreach (DB::table('inbody_scans')->where('status', 'confirmed')->orderBy('id')->get() as $s) {
            DB::table('client_visits')->insert([
                'client_id' => $s->client_id, 'kind' => 'inbody', 'inbody_scan_id' => $s->id,
                'staff_id' => $s->confirmed_by_staff_id ?? null,
                'visited_on' => $s->scan_date ?: substr((string) $s->created_at, 0, 10),
                'weight_kg' => $s->weight_kg, 'bmr_kcal' => $s->bmr_kcal,
                'created_at' => $s->created_at ?? $now, 'updated_at' => $now,
            ]);
        }
        foreach (DB::table('weight_entries')->where('note', 'بدون InBody')->orderBy('id')->get() as $w) {
            DB::table('client_visits')->insert([
                'client_id' => $w->client_id, 'kind' => 'manual',
                'visited_on' => substr((string) $w->recorded_on, 0, 10), 'weight_kg' => $w->weight_kg,
                'created_at' => $w->created_at ?? $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('client_visits');
    }
};
