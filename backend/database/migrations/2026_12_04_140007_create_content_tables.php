<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 80)->unique();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained('article_categories')->nullOnDelete();
            $table->string('kind', 15)->default('text'); // text | video
            $table->string('title', 200);
            $table->string('slug', 160)->unique();
            $table->string('summary', 320)->nullable();
            $table->longText('body')->nullable();
            $table->string('cover_path')->nullable();
            $table->string('video_path')->nullable();
            $table->string('video_url')->nullable();
            $table->unsignedSmallInteger('duration_sec')->nullable();
            $table->unsignedSmallInteger('read_minutes')->default(3);
            $table->string('status', 20)->default('draft')->index(); // draft | scheduled | published
            $table->timestamp('published_at')->nullable()->index();
            $table->json('audience_filter')->nullable();
            $table->boolean('notify_clients')->default(false);
            $table->unsignedInteger('views_count')->default(0);
            $table->foreignId('author_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('featured_articles', function (Blueprint $table) {
            $table->date('day')->primary();
            $table->foreignId('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignId('set_by_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('article_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->timestamp('viewed_at')->useCurrent();

            $table->unique(['article_id', 'client_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('article_views');
        Schema::dropIfExists('featured_articles');
        Schema::dropIfExists('articles');
        Schema::dropIfExists('article_categories');
    }
};
