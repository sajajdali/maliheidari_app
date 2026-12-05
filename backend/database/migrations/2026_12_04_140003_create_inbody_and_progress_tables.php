<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbody_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('uploaded_by_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->string('image_path');
            $table->string('device_model', 80)->nullable();
            $table->date('scan_date')->nullable();
            $table->string('status', 20)->default('uploaded')->index(); // uploaded|extracting|needs_review|confirmed|failed
            $table->json('raw_values')->nullable();
            $table->json('confidence')->nullable();
            $table->json('values')->nullable();
            $table->json('edited_fields')->nullable();
            $table->string('name_on_sheet', 120)->nullable();
            $table->boolean('name_match')->nullable();

            // Key indexed/queryable numeric metrics
            $table->decimal('weight_kg', 5, 2)->nullable();
            $table->decimal('smm_kg', 5, 2)->nullable();
            $table->decimal('bfm_kg', 5, 2)->nullable();
            $table->decimal('pbf', 5, 2)->nullable();
            $table->decimal('bmi', 5, 2)->nullable();
            $table->decimal('ffm_kg', 5, 2)->nullable();
            $table->unsignedSmallInteger('bmr_kcal')->nullable();
            $table->unsignedSmallInteger('recommended_kcal')->nullable();
            $table->unsignedTinyInteger('visceral_level')->nullable();
            $table->unsignedTinyInteger('inbody_score')->nullable();
            $table->decimal('whr', 4, 2)->nullable();
            $table->decimal('target_weight_kg', 5, 2)->nullable();
            $table->decimal('weight_control_kg', 5, 2)->nullable();
            $table->decimal('fat_control_kg', 5, 2)->nullable();
            $table->decimal('muscle_control_kg', 5, 2)->nullable();

            $table->foreignId('confirmed_by_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['client_id', 'scan_date']);
        });

        Schema::create('weight_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->decimal('weight_kg', 5, 2);
            $table->date('recorded_on');
            $table->string('source', 20)->default('clinic'); // inbody | clinic | client
            $table->foreignId('inbody_scan_id')->nullable()->constrained('inbody_scans')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->index(['client_id', 'recorded_on']);
        });

        Schema::create('progress_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->string('image_path');
            $table->string('angle', 20)->default('front'); // front | side | back
            $table->date('taken_on');
            $table->decimal('weight_kg', 5, 2)->nullable();
            $table->string('uploaded_by', 20)->default('staff'); // staff | client
            $table->timestamps();
            $table->softDeletes();

            $table->index(['client_id', 'taken_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('progress_photos');
        Schema::dropIfExists('weight_entries');
        Schema::dropIfExists('inbody_scans');
    }
};
