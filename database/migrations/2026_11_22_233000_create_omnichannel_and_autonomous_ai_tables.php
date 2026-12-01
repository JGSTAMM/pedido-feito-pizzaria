<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Omnichannel AI Conversations (WhatsApp, Instagram, Facebook, Google Business)
        if (! Schema::hasTable('ai_conversations')) {
            Schema::create('ai_conversations', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('channel')->default('whatsapp')->index(); // whatsapp, instagram, facebook, google_business
                $table->foreignUuid('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->string('customer_name');
                $table->string('customer_phone')->nullable()->index();
                $table->string('customer_handle')->nullable(); // @instagram_user, fb_id, etc.
                $table->string('status')->default('bot_attending'); // bot_attending, human_takeover, order_closed
                $table->boolean('ai_enabled')->default(true);
                $table->json('draft_cart')->nullable(); // items, subtotal, delivery_fee, discount, total, coupon_code
                $table->string('delivery_type')->default('delivery'); // delivery, pickup
                $table->string('delivery_address')->nullable();
                $table->string('neighborhood_name')->nullable();
                $table->decimal('delivery_fee', 10, 2)->default(0);
                $table->string('payment_method')->default('pix'); // pix, credit_card, cash
                $table->foreignUuid('last_order_id')->nullable()->constrained('orders')->nullOnDelete();
                $table->timestamp('last_message_at')->nullable();
                $table->timestamps();
            });
        }

        // 2. Omnichannel AI Messages
        if (! Schema::hasTable('ai_messages')) {
            Schema::create('ai_messages', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('ai_conversation_id')->constrained('ai_conversations')->cascadeOnDelete();
                $table->string('sender')->default('client'); // client, bot, agent
                $table->string('agent_id')->nullable(); // bia, kleber, human
                $table->text('content');
                $table->json('metadata')->nullable(); // extracted entities, intent, order_id, etc.
                $table->timestamps();
            });
        }

        // 3. Autonomous AI Agent Configurations (11 Agents)
        if (! Schema::hasTable('ai_agent_configs')) {
            Schema::create('ai_agent_configs', function (Blueprint $table) {
                $table->string('agent_id')->primary(); // bia, fred, gabriel, hugo, marta, finn, rosi, anderson, kleber, melissa, wilson
                $table->string('name');
                $table->string('role');
                $table->string('category');
                $table->boolean('is_autonomous')->default(true);
                $table->string('status_label')->default('Ativo 24/7');
                $table->json('parameters')->nullable();
                $table->integer('runs_count')->default(0);
                $table->text('last_result_summary')->nullable();
                $table->timestamp('last_run_at')->nullable();
                $table->timestamps();
            });
        }

        // 4. Autonomous AI Agent Execution Runs (Audit & Results Log)
        if (! Schema::hasTable('ai_agent_runs')) {
            Schema::create('ai_agent_runs', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('agent_id')->index();
                $table->string('agent_name');
                $table->string('trigger_type')->default('manual'); // manual, autonomous, webhook, event
                $table->string('action_title');
                $table->text('result_summary');
                $table->json('payload')->nullable(); // detailed metrics, created records, diagnostics
                $table->string('status')->default('completed'); // completed, warning, failed
                $table->timestamps();
            });
        }

        // 5. Social Media Posts & Google Business Content (Kleber & Social AI)
        if (! Schema::hasTable('social_posts')) {
            Schema::create('social_posts', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('platform')->default('instagram'); // instagram, facebook, google_business, tiktok
                $table->string('post_type')->default('reels'); // reels, story, feed, google_update
                $table->string('title');
                $table->text('caption');
                $table->string('hashtags')->nullable();
                $table->foreignUuid('product_id')->nullable()->constrained('products')->nullOnDelete();
                $table->string('cta_url')->nullable();
                $table->string('status')->default('scheduled'); // draft, scheduled, published
                $table->integer('clicks_count')->default(0);
                $table->integer('likes_count')->default(0);
                $table->integer('comments_count')->default(0);
                $table->timestamp('scheduled_for')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->timestamps();
            });
        }

        // 6. Expand store_settings for Real Gateways, Social & CMV Persistence
        Schema::table('store_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('store_settings', 'whatsapp_gateway_url')) {
                $table->string('whatsapp_gateway_url')->nullable();
            }
            if (! Schema::hasColumn('store_settings', 'whatsapp_gateway_instance')) {
                $table->string('whatsapp_gateway_instance')->nullable();
            }
            if (! Schema::hasColumn('store_settings', 'whatsapp_gateway_token')) {
                $table->text('whatsapp_gateway_token')->nullable();
            }
            if (! Schema::hasColumn('store_settings', 'ai_provider')) {
                $table->string('ai_provider')->default('native_nlp'); // native_nlp, openai, gemini
            }
            if (! Schema::hasColumn('store_settings', 'ai_api_key')) {
                $table->text('ai_api_key')->nullable();
            }
            if (! Schema::hasColumn('store_settings', 'instagram_handle')) {
                $table->string('instagram_handle')->nullable();
            }
            if (! Schema::hasColumn('store_settings', 'facebook_page_url')) {
                $table->string('facebook_page_url')->nullable();
            }
            if (! Schema::hasColumn('store_settings', 'meta_pixel_id')) {
                $table->string('meta_pixel_id')->nullable();
            }
            if (! Schema::hasColumn('store_settings', 'daily_orders_goal')) {
                $table->integer('daily_orders_goal')->default(0);
            }
            if (! Schema::hasColumn('store_settings', 'daily_revenue_goal')) {
                $table->decimal('daily_revenue_goal', 10, 2)->default(0);
            }
            if (! Schema::hasColumn('store_settings', 'cmv_initial_stock')) {
                $table->decimal('cmv_initial_stock', 10, 2)->default(0);
            }
            if (! Schema::hasColumn('store_settings', 'cmv_purchases')) {
                $table->decimal('cmv_purchases', 10, 2)->default(0);
            }
            if (! Schema::hasColumn('store_settings', 'cmv_final_stock')) {
                $table->decimal('cmv_final_stock', 10, 2)->default(0);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_posts');
        Schema::dropIfExists('ai_agent_runs');
        Schema::dropIfExists('ai_agent_configs');
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');

        Schema::table('store_settings', function (Blueprint $table) {
            $cols = array_filter([
                'whatsapp_gateway_url', 'whatsapp_gateway_instance', 'whatsapp_gateway_token',
                'ai_provider', 'ai_api_key', 'instagram_handle', 'facebook_page_url',
                'meta_pixel_id', 'daily_orders_goal', 'daily_revenue_goal',
                'cmv_initial_stock', 'cmv_purchases', 'cmv_final_stock',
            ], fn ($c) => Schema::hasColumn('store_settings', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
