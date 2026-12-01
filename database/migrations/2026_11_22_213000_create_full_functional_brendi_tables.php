<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Marketing Campaigns
        if (! Schema::hasTable('marketing_campaigns')) {
            Schema::create('marketing_campaigns', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('title');
                $table->string('type')->default('smart_dispatch'); // smart_dispatch, winback, scheduled, seasonal
                $table->string('audience_filter')->default('all'); // all, inactive_30d, inactive_15d, high_value, first_order
                $table->string('channel')->default('whatsapp'); // whatsapp, sms, push
                $table->text('message_template');
                $table->uuid('coupon_id')->nullable()->index();
                $table->string('discount_label')->nullable();
                $table->string('status')->default('active'); // active, paused, draft
                $table->string('schedule_type')->default('immediate'); // immediate, recurring, trigger
                $table->string('send_hour')->nullable();
                $table->json('days_of_week')->nullable();
                $table->integer('total_sent')->default(0);
                $table->integer('total_opened')->default(0);
                $table->integer('total_converted')->default(0);
                $table->decimal('revenue_generated', 10, 2)->default(0);
                $table->timestamp('last_dispatched_at')->nullable();
                $table->timestamps();
            });
        }

        // 2. Campaign Dispatches
        if (! Schema::hasTable('campaign_dispatches')) {
            Schema::create('campaign_dispatches', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('marketing_campaign_id')->constrained('marketing_campaigns')->cascadeOnDelete();
                $table->foreignUuid('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->string('customer_name');
                $table->string('customer_phone');
                $table->string('status')->default('sent'); // sent, delivered, converted, failed
                $table->text('message');
                $table->foreignUuid('order_id')->nullable()->constrained('orders')->nullOnDelete();
                $table->timestamp('dispatched_at')->nullable();
                $table->timestamps();
            });
        }

        // 3. Abandoned Carts
        if (! Schema::hasTable('abandoned_carts')) {
            Schema::create('abandoned_carts', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('session_id')->nullable()->index();
                $table->string('customer_name')->nullable();
                $table->string('customer_phone')->nullable()->index();
                $table->json('items_json');
                $table->decimal('total_amount', 10, 2)->default(0);
                $table->string('current_step')->default('cart'); // cart, customer_data, payment
                $table->string('status')->default('abandoned'); // abandoned, recovered, expired
                $table->timestamp('recovery_message_sent_at')->nullable();
                $table->foreignUuid('recovered_order_id')->nullable()->constrained('orders')->nullOnDelete();
                $table->timestamp('last_heartbeat_at');
                $table->timestamps();
            });
        }

        // 4. Ad Campaigns (Tráfego Pago / Meta Ads)
        if (! Schema::hasTable('ad_campaigns')) {
            Schema::create('ad_campaigns', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('name');
                $table->string('platform')->default('meta_ads'); // meta_ads, google_ads, tiktok
                $table->string('utm_source')->default('meta_ads');
                $table->string('utm_medium')->default('cpc');
                $table->string('utm_campaign')->unique();
                $table->decimal('daily_budget', 10, 2)->default(10.00);
                $table->decimal('weekly_management_fee', 10, 2)->default(60.00); // R$ 60/semana
                $table->integer('clicks_count')->default(0);
                $table->integer('orders_count')->default(0);
                $table->decimal('revenue_generated', 10, 2)->default(0);
                $table->string('status')->default('active'); // active, paused
                $table->string('target_audience')->nullable();
                $table->timestamps();
            });
        }

        // 5. Trial Leads (Landing Page free trial registrations)
        if (! Schema::hasTable('trial_leads')) {
            Schema::create('trial_leads', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('name');
                $table->string('restaurant_name');
                $table->string('phone');
                $table->string('email')->nullable();
                $table->string('monthly_revenue')->nullable();
                $table->string('status')->default('new');
                $table->timestamps();
            });
        }

        // 6. Category Statuses (for pausing/activating entire categories)
        if (! Schema::hasTable('category_statuses')) {
            Schema::create('category_statuses', function (Blueprint $table) {
                $table->string('category_name')->primary();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        // 7. Update existing tables
        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'promotional_price')) {
                $table->integer('promotional_price')->nullable();
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'cashback_used')) {
                $table->integer('cashback_used')->default(0);
            }
            if (! Schema::hasColumn('orders', 'points_earned')) {
                $table->integer('points_earned')->default(0);
            }
            if (! Schema::hasColumn('orders', 'points_used')) {
                $table->integer('points_used')->default(0);
            }
            if (! Schema::hasColumn('orders', 'utm_campaign')) {
                $table->string('utm_campaign')->nullable()->index();
            }
            if (! Schema::hasColumn('orders', 'abandoned_cart_id')) {
                $table->uuid('abandoned_cart_id')->nullable()->index();
            }
        });

        Schema::table('customers', function (Blueprint $table) {
            if (! Schema::hasColumn('customers', 'total_spent')) {
                $table->integer('total_spent')->default(0);
            }
        });

        Schema::table('store_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('store_settings', 'points_per_real')) {
                $table->integer('points_per_real')->default(1);
            }
            if (! Schema::hasColumn('store_settings', 'points_reward_goal')) {
                $table->integer('points_reward_goal')->default(100);
            }
            if (! Schema::hasColumn('store_settings', 'points_reward_name')) {
                $table->string('points_reward_name')->default('R$ 25 de Desconto no Próximo Pedido');
            }
            if (! Schema::hasColumn('store_settings', 'cashback_valid_days')) {
                $table->integer('cashback_valid_days')->default(30);
            }
            if (! Schema::hasColumn('store_settings', 'meta_ads_daily_budget')) {
                $table->decimal('meta_ads_daily_budget', 10, 2)->default(10.00);
            }
            if (! Schema::hasColumn('store_settings', 'meta_ads_auto_pilot')) {
                $table->boolean('meta_ads_auto_pilot')->default(true);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_dispatches');
        Schema::dropIfExists('marketing_campaigns');
        Schema::dropIfExists('abandoned_carts');
        Schema::dropIfExists('ad_campaigns');
        Schema::dropIfExists('trial_leads');
        Schema::dropIfExists('category_statuses');

        Schema::table('products', function (Blueprint $table) {
            if (Schema::hasColumn('products', 'promotional_price')) {
                $table->dropColumn('promotional_price');
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            $cols = array_filter(['cashback_used', 'points_earned', 'points_used', 'utm_campaign', 'abandoned_cart_id'], fn ($c) => Schema::hasColumn('orders', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('customers', function (Blueprint $table) {
            if (Schema::hasColumn('customers', 'total_spent')) {
                $table->dropColumn('total_spent');
            }
        });

        Schema::table('store_settings', function (Blueprint $table) {
            $cols = array_filter([
                'points_per_real', 'points_reward_goal', 'points_reward_name',
                'cashback_valid_days', 'meta_ads_daily_budget', 'meta_ads_auto_pilot',
            ], fn ($c) => Schema::hasColumn('store_settings', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
