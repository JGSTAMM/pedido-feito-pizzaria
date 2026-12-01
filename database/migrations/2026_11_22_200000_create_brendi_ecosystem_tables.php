<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('coupons')) {
            Schema::create('coupons', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('code')->unique();
                $table->string('description')->nullable();
                $table->string('discount_type')->default('percentage'); // percentage, fixed, free_shipping
                $table->decimal('discount_value', 10, 2)->default(0);
                $table->decimal('min_order_amount', 10, 2)->default(0);
                $table->integer('max_uses')->nullable();
                $table->integer('max_uses_per_customer')->nullable();
                $table->integer('used_count')->default(0);
                $table->boolean('show_on_menu')->default(true);
                $table->timestamp('expires_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('couriers')) {
            Schema::create('couriers', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('name');
                $table->string('phone');
                $table->string('vehicle_type')->default('moto');
                $table->string('vehicle_plate')->nullable();
                $table->decimal('daily_rate', 10, 2)->default(0);
                $table->integer('fee_share_percentage')->default(100);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('cash_movements')) {
            Schema::create('cash_movements', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('cash_register_id')->constrained('cash_registers')->cascadeOnDelete();
                $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('type'); // sangria, suprimento
                $table->decimal('amount', 10, 2);
                $table->string('description');
                $table->timestamps();
            });
        }

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'courier_id')) {
                $table->uuid('courier_id')->nullable()->index();
            }
            if (! Schema::hasColumn('orders', 'dispatched_at')) {
                $table->timestamp('dispatched_at')->nullable();
            }
            if (! Schema::hasColumn('orders', 'scheduled_for')) {
                $table->timestamp('scheduled_for')->nullable();
            }
            if (! Schema::hasColumn('orders', 'coupon_code')) {
                $table->string('coupon_code')->nullable();
            }
            if (! Schema::hasColumn('orders', 'cashback_earned')) {
                $table->integer('cashback_earned')->default(0);
            }
            if (! Schema::hasColumn('orders', 'source_channel')) {
                $table->string('source_channel')->default('digital_menu');
            }
        });

        Schema::table('customers', function (Blueprint $table) {
            if (! Schema::hasColumn('customers', 'cashback_balance')) {
                $table->integer('cashback_balance')->default(0);
            }
            if (! Schema::hasColumn('customers', 'points_balance')) {
                $table->integer('points_balance')->default(0);
            }
            if (! Schema::hasColumn('customers', 'last_order_at')) {
                $table->timestamp('last_order_at')->nullable();
            }
            if (! Schema::hasColumn('customers', 'orders_count')) {
                $table->integer('orders_count')->default(0);
            }
        });

        Schema::table('store_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('store_settings', 'high_demand_active')) {
                $table->boolean('high_demand_active')->default(false);
            }
            if (! Schema::hasColumn('store_settings', 'high_demand_extra_minutes')) {
                $table->integer('high_demand_extra_minutes')->default(20);
            }
            if (! Schema::hasColumn('store_settings', 'estimated_delivery_minutes')) {
                $table->integer('estimated_delivery_minutes')->default(45);
            }
            if (! Schema::hasColumn('store_settings', 'min_order_amount')) {
                $table->integer('min_order_amount')->default(1500);
            }
            if (! Schema::hasColumn('store_settings', 'cashback_enabled')) {
                $table->boolean('cashback_enabled')->default(true);
            }
            if (! Schema::hasColumn('store_settings', 'cashback_percentage')) {
                $table->decimal('cashback_percentage', 5, 2)->default(5.00);
            }
            if (! Schema::hasColumn('store_settings', 'points_enabled')) {
                $table->boolean('points_enabled')->default(false);
            }
            if (! Schema::hasColumn('store_settings', 'whatsapp_ai_enabled')) {
                $table->boolean('whatsapp_ai_enabled')->default(true);
            }
            if (! Schema::hasColumn('store_settings', 'whatsapp_ai_agent_name')) {
                $table->string('whatsapp_ai_agent_name')->default('Bia');
            }
            if (! Schema::hasColumn('store_settings', 'whatsapp_ai_greeting')) {
                $table->text('whatsapp_ai_greeting')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('couriers');
        Schema::dropIfExists('coupons');

        Schema::table('orders', function (Blueprint $table) {
            $cols = array_filter(['courier_id', 'dispatched_at', 'scheduled_for', 'coupon_code', 'cashback_earned', 'source_channel'], fn ($c) => Schema::hasColumn('orders', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('customers', function (Blueprint $table) {
            $cols = array_filter(['cashback_balance', 'points_balance', 'last_order_at', 'orders_count'], fn ($c) => Schema::hasColumn('customers', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('store_settings', function (Blueprint $table) {
            $cols = array_filter([
                'high_demand_active', 'high_demand_extra_minutes', 'estimated_delivery_minutes',
                'min_order_amount', 'cashback_enabled', 'cashback_percentage', 'points_enabled',
                'whatsapp_ai_enabled', 'whatsapp_ai_agent_name', 'whatsapp_ai_greeting',
            ], fn ($c) => Schema::hasColumn('store_settings', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
