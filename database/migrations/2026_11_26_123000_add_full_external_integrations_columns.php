<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('store_settings')) {
            Schema::table('store_settings', function (Blueprint $table) {
                $columns = [
                    'ifood_client_id' => fn () => $table->string('ifood_client_id')->nullable(),
                    'ifood_client_secret' => fn () => $table->text('ifood_client_secret')->nullable(),
                    'ifood_auto_accept' => fn () => $table->boolean('ifood_auto_accept')->default(false),
                    'google_business_account_id' => fn () => $table->string('google_business_account_id')->nullable(),
                    'google_business_location_id' => fn () => $table->string('google_business_location_id')->nullable(),
                    'google_oauth_client_id' => fn () => $table->string('google_oauth_client_id')->nullable(),
                    'google_oauth_client_secret' => fn () => $table->text('google_oauth_client_secret')->nullable(),
                    'google_oauth_refresh_token' => fn () => $table->text('google_oauth_refresh_token')->nullable(),
                    'google_business_agent_token' => fn () => $table->text('google_business_agent_token')->nullable(),
                    'tiktok_access_token' => fn () => $table->text('tiktok_access_token')->nullable(),
                    'tiktok_open_id' => fn () => $table->string('tiktok_open_id')->nullable(),
                    'meta_webhook_verify_token' => fn () => $table->text('meta_webhook_verify_token')->nullable(),
                    'delivery_base_fee' => fn () => $table->decimal('delivery_base_fee', 8, 2)->nullable(),
                    'delivery_fee_per_km' => fn () => $table->decimal('delivery_fee_per_km', 8, 2)->nullable(),
                    'smtp_host' => fn () => $table->string('smtp_host')->nullable(),
                    'smtp_port' => fn () => $table->integer('smtp_port')->nullable(),
                    'smtp_username' => fn () => $table->string('smtp_username')->nullable(),
                    'smtp_password' => fn () => $table->text('smtp_password')->nullable(),
                    'smtp_encryption' => fn () => $table->string('smtp_encryption', 20)->nullable(),
                    'mail_from_address' => fn () => $table->string('mail_from_address')->nullable(),
                    'mail_from_name' => fn () => $table->string('mail_from_name')->nullable(),
                ];

                foreach ($columns as $col => $callback) {
                    if (! Schema::hasColumn('store_settings', $col)) {
                        $callback();
                    }
                }
            });
        }

        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (! Schema::hasColumn('orders', 'external_order_id')) {
                    $table->string('external_order_id')->nullable()->index();
                }
                if (! Schema::hasColumn('orders', 'external_metadata')) {
                    $table->json('external_metadata')->nullable();
                }
            });
        }

        if (Schema::hasTable('ai_conversations')) {
            Schema::table('ai_conversations', function (Blueprint $table) {
                if (! Schema::hasColumn('ai_conversations', 'external_recipient_id')) {
                    $table->string('external_recipient_id')->nullable()->index();
                }
                if (! Schema::hasColumn('ai_conversations', 'external_thread_id')) {
                    $table->string('external_thread_id')->nullable()->index();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('store_settings')) {
            Schema::table('store_settings', function (Blueprint $table) {
                $cols = [
                    'ifood_client_id',
                    'ifood_client_secret',
                    'ifood_auto_accept',
                    'google_business_account_id',
                    'google_business_location_id',
                    'google_oauth_client_id',
                    'google_oauth_client_secret',
                    'google_oauth_refresh_token',
                    'google_business_agent_token',
                    'tiktok_access_token',
                    'tiktok_open_id',
                    'meta_webhook_verify_token',
                    'delivery_base_fee',
                    'delivery_fee_per_km',
                    'smtp_host',
                    'smtp_port',
                    'smtp_username',
                    'smtp_password',
                    'smtp_encryption',
                    'mail_from_address',
                    'mail_from_name',
                ];
                foreach ($cols as $col) {
                    if (Schema::hasColumn('store_settings', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                foreach (['external_order_id', 'external_metadata'] as $col) {
                    if (Schema::hasColumn('orders', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('ai_conversations')) {
            Schema::table('ai_conversations', function (Blueprint $table) {
                foreach (['external_recipient_id', 'external_thread_id'] as $col) {
                    if (Schema::hasColumn('ai_conversations', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
