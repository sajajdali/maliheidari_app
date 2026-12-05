<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meal_types', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('name', 80);
            $table->time('window_start')->nullable();
            $table->time('window_end')->nullable();
            $table->unsignedSmallInteger('remind_after_min')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('diet_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('description', 255)->nullable();
            $table->boolean('is_high_protein')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('diet_template_meals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('diet_template_id')->constrained('diet_templates')->cascadeOnDelete();
            $table->foreignId('meal_type_id')->constrained('meal_types')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->unsignedTinyInteger('kcal_share_pct');
            $table->timestamps();

            $table->unique(['diet_template_id', 'meal_type_id']);
        });

        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->unsignedSmallInteger('duration_value');
            $table->string('duration_unit', 10)->default('month'); // day | month
            $table->unsignedSmallInteger('duration_days');
            $table->unsignedBigInteger('price_toman');
            $table->unsignedBigInteger('discount_price_toman')->nullable();
            $table->boolean('is_popular')->default(false);
            $table->boolean('show_in_renew')->default(true);
            $table->boolean('is_active')->default(true);
            $table->string('note', 255)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('diet_template_id')->nullable()->constrained('diet_templates')->nullOnDelete();
            $table->foreignId('package_id')->nullable()->constrained('packages')->nullOnDelete();
            $table->foreignId('inbody_scan_id')->nullable()->constrained('inbody_scans')->nullOnDelete();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->foreignId('created_by_staff_id')->nullable()->constrained('staff')->nullOnDelete();

            $table->string('goal', 20)->default('lose'); // lose | gain | maintain
            $table->string('pace', 20)->default('medium'); // slow | medium | fast
            $table->string('activity_level', 20)->default('light'); // low | light | moderate | active
            $table->boolean('is_athlete')->default(false);

            $table->unsignedSmallInteger('daily_kcal');
            $table->unsignedSmallInteger('carbs_g');
            $table->unsignedSmallInteger('protein_g');
            $table->unsignedSmallInteger('fat_g');
            $table->unsignedSmallInteger('fiber_g');

            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 20)->default('active')->index(); // scheduled|active|ended|cancelled
            $table->boolean('bmr_override_confirmed')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['client_id', 'status']);
            $table->index(['status', 'ends_on']);
        });

        Schema::create('program_meals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained('programs')->cascadeOnDelete();
            $table->foreignId('meal_type_id')->nullable()->constrained('meal_types')->nullOnDelete();
            $table->string('name', 80);
            $table->unsignedSmallInteger('position')->default(0);
            $table->unsignedTinyInteger('kcal_share_pct');
            $table->unsignedSmallInteger('kcal_target');
            $table->time('window_start')->nullable();
            $table->time('window_end')->nullable();
            $table->timestamps();

            $table->index(['program_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_meals');
        Schema::dropIfExists('programs');
        Schema::dropIfExists('packages');
        Schema::dropIfExists('diet_template_meals');
        Schema::dropIfExists('diet_templates');
        Schema::dropIfExists('meal_types');
    }
};
