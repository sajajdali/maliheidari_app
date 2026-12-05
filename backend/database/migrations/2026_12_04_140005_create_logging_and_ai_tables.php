<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Phase 2 prep schema (empty in Phase 1 — do not build Phase 2 UI yet)
        Schema::create('meal_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained('programs')->cascadeOnDelete();
            $table->foreignId('program_meal_id')->constrained('program_meals')->cascadeOnDelete();
            $table->date('day');
            $table->string('title', 160);
            $table->json('items')->nullable();
            $table->unsignedSmallInteger('kcal')->default(0);
            $table->decimal('carbs_g', 6, 2)->default(0);
            $table->decimal('protein_g', 6, 2)->default(0);
            $table->decimal('fat_g', 6, 2)->default(0);
            $table->decimal('fiber_g', 6, 2)->default(0);
            $table->timestamps();

            $table->index(['program_id', 'day']);
        });

        Schema::create('food_catalog', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->index();
            $table->string('category', 60)->nullable();
            $table->string('default_unit', 40)->default('گرم');
            $table->decimal('grams_per_unit', 7, 2)->default(100);
            $table->decimal('kcal_per_100g', 7, 2);
            $table->decimal('carbs_per_100g', 6, 2)->default(0);
            $table->decimal('protein_per_100g', 6, 2)->default(0);
            $table->decimal('fat_per_100g', 6, 2)->default(0);
            $table->decimal('fiber_per_100g', 6, 2)->default(0);
            $table->json('aliases')->nullable();
            $table->timestamps();
        });

        Schema::create('food_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('program_id')->constrained('programs')->cascadeOnDelete();
            $table->foreignId('program_meal_id')->constrained('program_meals')->cascadeOnDelete();
            $table->foreignId('suggestion_id')->nullable()->constrained('meal_suggestions')->nullOnDelete();
            $table->date('day');
            $table->string('title', 200);
            $table->string('method', 15)->default('text'); // photo | text
            $table->string('status', 20)->default('analyzing')->index(); // analyzing|ready|confirmed|failed
            $table->unsignedSmallInteger('total_kcal')->default(0);
            $table->decimal('carbs_g', 6, 2)->default(0);
            $table->decimal('protein_g', 6, 2)->default(0);
            $table->decimal('fat_g', 6, 2)->default(0);
            $table->decimal('fiber_g', 6, 2)->default(0);
            $table->text('raw_input')->nullable();
            $table->text('ai_recommendation')->nullable();
            $table->boolean('is_estimate')->default(false);
            $table->timestamp('logged_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['client_id', 'day']);
            $table->index(['program_meal_id', 'day']);
        });

        Schema::create('food_log_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('food_log_id')->constrained('food_logs')->cascadeOnDelete();
            $table->foreignId('food_catalog_id')->nullable()->constrained('food_catalog')->nullOnDelete();
            $table->string('name', 140);
            $table->decimal('amount', 8, 2)->default(1);
            $table->string('unit', 40)->default('گرم');
            $table->decimal('grams', 8, 2)->nullable();
            $table->decimal('kcal', 7, 2)->default(0);
            $table->decimal('carbs_g', 6, 2)->default(0);
            $table->decimal('protein_g', 6, 2)->default(0);
            $table->decimal('fat_g', 6, 2)->default(0);
            $table->decimal('fiber_g', 6, 2)->default(0);
            $table->boolean('user_edited')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('food_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('food_log_id')->constrained('food_logs')->cascadeOnDelete();
            $table->string('image_path');
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->unsignedInteger('size_bytes')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_requests', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30)->index(); // food_photo | food_text | inbody
            $table->string('subject_type', 120)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('provider', 40);
            $table->string('model', 80);
            $table->string('prompt_version', 30)->nullable();
            $table->unsignedInteger('tokens_in')->default(0);
            $table->unsignedInteger('tokens_out')->default(0);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->string('status', 20)->default('ok'); // ok | error
            $table->text('error')->nullable();
            $table->json('raw_response')->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('daily_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('program_id')->constrained('programs')->cascadeOnDelete();
            $table->date('day');
            $table->unsignedSmallInteger('kcal_target');
            $table->unsignedSmallInteger('kcal_consumed')->default(0);
            $table->decimal('carbs_g', 6, 2)->default(0);
            $table->decimal('protein_g', 6, 2)->default(0);
            $table->decimal('fat_g', 6, 2)->default(0);
            $table->decimal('fiber_g', 6, 2)->default(0);
            $table->unsignedTinyInteger('meals_expected')->default(0);
            $table->unsignedTinyInteger('meals_logged')->default(0);
            $table->unsignedTinyInteger('meals_missed')->default(0);
            $table->string('status', 15)->default('none')->index(); // none|partial|ok|near|over
            $table->timestamps();

            $table->unique(['client_id', 'day']);
            $table->index(['day', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_summaries');
        Schema::dropIfExists('ai_requests');
        Schema::dropIfExists('food_photos');
        Schema::dropIfExists('food_log_items');
        Schema::dropIfExists('food_logs');
        Schema::dropIfExists('food_catalog');
        Schema::dropIfExists('meal_suggestions');
    }
};
