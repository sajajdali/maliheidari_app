<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_requests', function (Blueprint $table) {
            $table->foreignId('client_id')->nullable()->after('id')->constrained('clients')->nullOnDelete();
            $table->unsignedInteger('cached_tokens_in')->default(0)->after('tokens_in');
            $table->decimal('input_cost_usd', 12, 8)->default(0)->after('tokens_out');
            $table->decimal('output_cost_usd', 12, 8)->default(0)->after('input_cost_usd');
            $table->decimal('cost_usd', 12, 8)->default(0)->after('output_cost_usd');
            $table->boolean('is_simulated')->default(false)->after('status');

            $table->index(['client_id', 'created_at']);
            $table->index(['provider', 'model']);
        });

        Schema::table('sms_logs', function (Blueprint $table) {
            $table->string('provider', 30)->default('shsms')->after('mobile');
            $table->json('request_payload')->nullable()->after('params');
            $table->unsignedTinyInteger('segments')->default(1)->after('request_payload');
            $table->unsignedInteger('cost_toman')->default(0)->after('segments');
            $table->boolean('is_sandbox')->default(false)->after('status');
            $table->unsignedSmallInteger('http_status')->nullable()->after('provider_id');

            $table->index(['client_id', 'created_at']);
            $table->index(['provider', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('sms_logs', function (Blueprint $table) {
            $table->dropIndex(['client_id', 'created_at']);
            $table->dropIndex(['provider', 'status']);
            $table->dropColumn(['provider', 'request_payload', 'segments', 'cost_toman', 'is_sandbox', 'http_status']);
        });

        Schema::table('ai_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('client_id');
            $table->dropIndex(['provider', 'model']);
            $table->dropColumn(['cached_tokens_in', 'input_cost_usd', 'output_cost_usd', 'cost_usd', 'is_simulated']);
        });
    }
};
