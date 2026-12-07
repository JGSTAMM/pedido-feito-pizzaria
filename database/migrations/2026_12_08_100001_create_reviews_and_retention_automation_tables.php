<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('order_reviews')) {
            Schema::create('order_reviews', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('saas_tenant_id')->nullable()->index();
                $table->uuid('order_id')->nullable()->index();
                $table->uuid('customer_id')->nullable()->index();
                $table->string('customer_name', 150);
                $table->string('customer_phone', 30)->index();
                $table->unsignedTinyInteger('rating')->nullable();
                $table->json('category_scores')->nullable();
                $table->text('comment')->nullable();
                $table->string('source', 30)->default('whatsapp');
                $table->boolean('ai_replied')->default(false);
                $table->boolean('needs_human_attention')->default(false);
                $table->text('ai_reply_text')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('answered_at')->nullable();
                $table->timestamps();

                $table->index(['saas_tenant_id', 'rating']);
                $table->index(['saas_tenant_id', 'needs_human_attention']);
            });
        }

        if (Schema::hasTable('store_settings')) {
            Schema::table('store_settings', function (Blueprint $table) {
                $columns = [
                    'review_enabled' => fn () => $table->boolean('review_enabled')->default(false),
                    'review_frequency' => fn () => $table->string('review_frequency', 20)->default('balanced'),
                    'review_delay_minutes' => fn () => $table->unsignedInteger('review_delay_minutes')->default(45),
                    'review_skip_when_closed' => fn () => $table->boolean('review_skip_when_closed')->default(true),
                    'review_ai_reply_policy' => fn () => $table->string('review_ai_reply_policy', 30)->default('all'),
                    'review_message_format' => fn () => $table->string('review_message_format', 30)->default('auto'),
                    'chat_recovery_enabled' => fn () => $table->boolean('chat_recovery_enabled')->default(false),
                    'chat_recovery_delay_minutes' => fn () => $table->unsignedInteger('chat_recovery_delay_minutes')->default(30),
                    'chat_recovery_coupon_id' => fn () => $table->uuid('chat_recovery_coupon_id')->nullable(),
                    'chat_recovery_weekly_limit' => fn () => $table->unsignedInteger('chat_recovery_weekly_limit')->default(50),
                    'chat_recovery_skip_when_closed' => fn () => $table->boolean('chat_recovery_skip_when_closed')->default(true),
                    'smart_dispatch_rules' => fn () => $table->json('smart_dispatch_rules')->nullable(),
                ];

                foreach ($columns as $col => $definition) {
                    if (! Schema::hasColumn('store_settings', $col)) {
                        $definition();
                    }
                }
            });
        }

        if (Schema::hasTable('customers')) {
            Schema::table('customers', function (Blueprint $table) {
                $columns = [
                    'allow_ai_reply' => fn () => $table->boolean('allow_ai_reply')->default(true),
                    'allow_marketing_dispatch' => fn () => $table->boolean('allow_marketing_dispatch')->default(false),
                    'imported_from_csv' => fn () => $table->boolean('imported_from_csv')->default(false),
                    'last_review_requested_at' => fn () => $table->timestamp('last_review_requested_at')->nullable(),
                ];

                foreach ($columns as $col => $definition) {
                    if (! Schema::hasColumn('customers', $col)) {
                        $definition();
                    }
                }
            });
        }

        if (Schema::hasTable('products') && ! Schema::hasColumn('products', 'allow_promotion')) {
            Schema::table('products', function (Blueprint $table) {
                $table->boolean('allow_promotion')->default(true);
            });
        }

        if (Schema::hasTable('ai_conversations')) {
            Schema::table('ai_conversations', function (Blueprint $table) {
                if (! Schema::hasColumn('ai_conversations', 'recovery_sent_at')) {
                    $table->timestamp('recovery_sent_at')->nullable();
                }
                if (! Schema::hasColumn('ai_conversations', 'recovery_coupon_code')) {
                    $table->string('recovery_coupon_code', 50)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ai_conversations')) {
            Schema::table('ai_conversations', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    ['recovery_sent_at', 'recovery_coupon_code'],
                    fn (string $c) => Schema::hasColumn('ai_conversations', $c)
                ));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('products') && Schema::hasColumn('products', 'allow_promotion')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('allow_promotion');
            });
        }

        if (Schema::hasTable('customers')) {
            Schema::table('customers', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    ['allow_ai_reply', 'allow_marketing_dispatch', 'imported_from_csv', 'last_review_requested_at'],
                    fn (string $c) => Schema::hasColumn('customers', $c)
                ));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('store_settings')) {
            Schema::table('store_settings', function (Blueprint $table) {
                $cols = array_values(array_filter([
                    'review_enabled',
                    'review_frequency',
                    'review_delay_minutes',
                    'review_skip_when_closed',
                    'review_ai_reply_policy',
                    'review_message_format',
                    'chat_recovery_enabled',
                    'chat_recovery_delay_minutes',
                    'chat_recovery_coupon_id',
                    'chat_recovery_weekly_limit',
                    'chat_recovery_skip_when_closed',
                    'smart_dispatch_rules',
                ], fn (string $c) => Schema::hasColumn('store_settings', $c)));

                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        Schema::dropIfExists('order_reviews');
    }
};
