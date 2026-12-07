<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_tenant_usage')) {
            Schema::create('ai_tenant_usage', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('saas_tenant_id')->nullable()->index();
                $table->string('year_month', 7);
                $table->unsignedInteger('messages_count')->default(0);
                $table->unsignedInteger('tool_calls_count')->default(0);
                $table->unsignedBigInteger('input_tokens')->default(0);
                $table->unsignedBigInteger('output_tokens')->default(0);
                $table->decimal('estimated_cost_usd', 10, 6)->default(0);
                $table->timestamps();

                $table->unique(['saas_tenant_id', 'year_month'], 'ai_tenant_usage_tenant_month_unique');
            });
        }

        if (! Schema::hasTable('ai_pending_actions')) {
            Schema::create('ai_pending_actions', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('saas_tenant_id')->nullable()->index();
                $table->string('agent_id', 50);
                $table->uuid('agent_chat_message_id')->nullable()->index();
                $table->string('action_type', 80);
                $table->string('title', 200);
                $table->text('summary');
                $table->json('payload');
                $table->string('status', 30)->default('pending');
                $table->text('result_summary')->nullable();
                $table->uuid('approved_by_user_id')->nullable();
                $table->timestamp('executed_at')->nullable();
                $table->timestamps();

                $table->index(['saas_tenant_id', 'status']);
            });
        }

        if (Schema::hasTable('saas_tenants') && ! Schema::hasColumn('saas_tenants', 'ai_monthly_message_limit')) {
            Schema::table('saas_tenants', function (Blueprint $table) {
                $table->unsignedInteger('ai_monthly_message_limit')->nullable()->default(1000)->after('grace_period_days');
            });
        }

        if (Schema::hasTable('store_settings')) {
            Schema::table('store_settings', function (Blueprint $table) {
                $columns = [
                    'mercadopago_refresh_token' => fn () => $table->text('mercadopago_refresh_token')->nullable(),
                    'mercadopago_token_expires_at' => fn () => $table->timestamp('mercadopago_token_expires_at')->nullable(),
                    'mercadopago_user_id' => fn () => $table->string('mercadopago_user_id', 100)->nullable(),
                    'mercadopago_connected_at' => fn () => $table->timestamp('mercadopago_connected_at')->nullable(),
                    'meta_token_expires_at' => fn () => $table->timestamp('meta_token_expires_at')->nullable(),
                    'meta_user_name' => fn () => $table->string('meta_user_name', 150)->nullable(),
                    'meta_connected_at' => fn () => $table->timestamp('meta_connected_at')->nullable(),
                    'meta_available_assets' => fn () => $table->json('meta_available_assets')->nullable(),
                    'google_business_connected_at' => fn () => $table->timestamp('google_business_connected_at')->nullable(),
                    'google_business_account_name' => fn () => $table->string('google_business_account_name', 150)->nullable(),
                    'google_business_available_locations' => fn () => $table->json('google_business_available_locations')->nullable(),
                ];

                foreach ($columns as $col => $definition) {
                    if (! Schema::hasColumn('store_settings', $col)) {
                        $definition();
                    }
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('store_settings')) {
            Schema::table('store_settings', function (Blueprint $table) {
                $dropCols = array_values(array_filter([
                    'mercadopago_refresh_token',
                    'mercadopago_token_expires_at',
                    'mercadopago_user_id',
                    'mercadopago_connected_at',
                    'meta_token_expires_at',
                    'meta_user_name',
                    'meta_connected_at',
                    'meta_available_assets',
                    'google_business_connected_at',
                    'google_business_account_name',
                    'google_business_available_locations',
                ], fn (string $c) => Schema::hasColumn('store_settings', $c)));

                if ($dropCols !== []) {
                    $table->dropColumn($dropCols);
                }
            });
        }

        if (Schema::hasTable('saas_tenants') && Schema::hasColumn('saas_tenants', 'ai_monthly_message_limit')) {
            Schema::table('saas_tenants', function (Blueprint $table) {
                $table->dropColumn('ai_monthly_message_limit');
            });
        }

        Schema::dropIfExists('ai_pending_actions');
        Schema::dropIfExists('ai_tenant_usage');
    }
};
