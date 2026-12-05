<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->unique()->constrained('clients')->cascadeOnDelete();
            $table->string('status', 15)->default('open')->index(); // open | closed
            $table->foreignId('closed_by_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->unsignedInteger('unread_staff')->default(0);
            $table->unsignedInteger('unread_client')->default(0);
            $table->timestamps();
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->string('sender_type', 15); // client | staff | system
            $table->unsignedBigInteger('sender_id')->nullable();
            $table->text('body')->nullable();
            $table->string('attachment_path')->nullable();
            $table->unsignedBigInteger('article_id')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['conversation_id', 'created_at']);
        });

        Schema::create('sms_templates', function (Blueprint $table) {
            $table->id();
            $table->string('provider_name', 80)->unique();
            $table->string('title', 120);
            $table->json('params_map'); // [{"token": "token", "var": "name"}, ...]
            $table->text('preview_text');
            $table->string('status', 20)->default('approved'); // approved | pending
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('auto_rules', function (Blueprint $table) {
            $table->id();
            $table->string('title', 140);
            $table->string('condition_type', 30)->index(); // miss_meal|no_log|no_log_streak|all_meals|start_day|end_before|after_end|over_cap
            $table->json('condition_params')->nullable(); // {n, meal_type_id, send_time, delay_min}
            $table->json('filters')->nullable(); // {diet_template_id, package_id}
            $table->string('frequency_cap', 20)->default('daily'); // daily | weekly | once
            $table->boolean('channel_app')->default(true);
            $table->boolean('channel_sms')->default(false);
            $table->text('app_body')->nullable();
            $table->foreignId('sms_template_id')->nullable()->constrained('sms_templates')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('broadcasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->string('channel', 15); // app | sms | both
            $table->string('title', 160)->nullable();
            $table->text('body')->nullable();
            $table->foreignId('sms_template_id')->nullable()->constrained('sms_templates')->nullOnDelete();
            $table->json('filters')->nullable();
            $table->unsignedInteger('recipients_count')->default(0);
            $table->timestamps();
        });

        Schema::create('inbox_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->string('kind', 25)->default('manual'); // reminder | encourage | renew | manual | auto | broadcast
            $table->string('title', 160);
            $table->text('body');
            $table->string('action_url', 200)->nullable();
            $table->boolean('show_as_popup')->default(false);
            $table->timestamp('popup_seen_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->foreignId('auto_rule_id')->nullable()->constrained('auto_rules')->nullOnDelete();
            $table->foreignId('broadcast_id')->nullable()->constrained('broadcasts')->nullOnDelete();
            $table->foreignId('sent_by_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();

            $table->index(['client_id', 'read_at']);
            $table->index(['client_id', 'show_as_popup', 'popup_seen_at']);
        });

        Schema::create('sms_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->string('mobile', 15)->index();
            $table->foreignId('sms_template_id')->nullable()->constrained('sms_templates')->nullOnDelete();
            $table->string('template_name', 80);
            $table->json('params')->nullable();
            $table->string('status', 20)->default('queued')->index(); // queued|held|sent|delivered|failed
            $table->string('provider_id', 100)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('held_until')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['mobile', 'created_at']);
        });

        Schema::create('auto_rule_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('auto_rule_id')->constrained('auto_rules')->cascadeOnDelete();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->string('run_key', 100);
            $table->timestamp('sent_at')->useCurrent();

            $table->unique(['auto_rule_id', 'client_id', 'run_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auto_rule_runs');
        Schema::dropIfExists('sms_logs');
        Schema::dropIfExists('inbox_messages');
        Schema::dropIfExists('broadcasts');
        Schema::dropIfExists('auto_rules');
        Schema::dropIfExists('sms_templates');
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('conversations');
    }
};
