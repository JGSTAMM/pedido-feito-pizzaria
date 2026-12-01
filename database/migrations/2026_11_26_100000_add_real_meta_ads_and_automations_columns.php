<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('store_settings', 'meta_access_token')) {
                $table->text('meta_access_token')->nullable();
            }
            if (! Schema::hasColumn('store_settings', 'meta_ad_account_id')) {
                $table->string('meta_ad_account_id', 100)->nullable();
            }
            if (! Schema::hasColumn('store_settings', 'meta_page_id')) {
                $table->string('meta_page_id', 100)->nullable();
            }
            if (! Schema::hasColumn('store_settings', 'meta_ig_user_id')) {
                $table->string('meta_ig_user_id', 100)->nullable();
            }
            if (! Schema::hasColumn('store_settings', 'meta_capi_token')) {
                $table->text('meta_capi_token')->nullable();
            }
            if (! Schema::hasColumn('store_settings', 'store_latitude')) {
                $table->decimal('store_latitude', 10, 7)->nullable();
            }
            if (! Schema::hasColumn('store_settings', 'store_longitude')) {
                $table->decimal('store_longitude', 10, 7)->nullable();
            }
            if (! Schema::hasColumn('store_settings', 'meta_ads_radius_km')) {
                $table->integer('meta_ads_radius_km')->default(5);
            }
            if (! Schema::hasColumn('store_settings', 'whatsapp_auto_recovery_enabled')) {
                $table->boolean('whatsapp_auto_recovery_enabled')->default(true);
            }
            if (! Schema::hasColumn('store_settings', 'whatsapp_recovery_delay_minutes')) {
                $table->integer('whatsapp_recovery_delay_minutes')->default(8);
            }
            if (! Schema::hasColumn('store_settings', 'whatsapp_order_updates_enabled')) {
                $table->boolean('whatsapp_order_updates_enabled')->default(true);
            }
            if (! Schema::hasColumn('store_settings', 'ifood_webhook_secret')) {
                $table->text('ifood_webhook_secret')->nullable();
            }
        });

        Schema::table('ad_campaigns', function (Blueprint $table): void {
            if (! Schema::hasColumn('ad_campaigns', 'meta_campaign_id')) {
                $table->string('meta_campaign_id', 100)->nullable()->index();
            }
            if (! Schema::hasColumn('ad_campaigns', 'meta_adset_id')) {
                $table->string('meta_adset_id', 100)->nullable();
            }
            if (! Schema::hasColumn('ad_campaigns', 'meta_creative_id')) {
                $table->string('meta_creative_id', 100)->nullable();
            }
            if (! Schema::hasColumn('ad_campaigns', 'meta_ad_id')) {
                $table->string('meta_ad_id', 100)->nullable();
            }
            if (! Schema::hasColumn('ad_campaigns', 'effective_status')) {
                $table->string('effective_status', 40)->default('LOCAL_ONLY');
            }
            if (! Schema::hasColumn('ad_campaigns', 'impressions_count')) {
                $table->unsignedBigInteger('impressions_count')->default(0);
            }
            if (! Schema::hasColumn('ad_campaigns', 'reach_count')) {
                $table->unsignedBigInteger('reach_count')->default(0);
            }
            if (! Schema::hasColumn('ad_campaigns', 'spend_amount')) {
                $table->decimal('spend_amount', 10, 2)->default(0);
            }
            if (! Schema::hasColumn('ad_campaigns', 'cpc')) {
                $table->decimal('cpc', 10, 2)->default(0);
            }
            if (! Schema::hasColumn('ad_campaigns', 'ctr')) {
                $table->decimal('ctr', 6, 2)->default(0);
            }
            if (! Schema::hasColumn('ad_campaigns', 'radius_km')) {
                $table->integer('radius_km')->default(5);
            }
            if (! Schema::hasColumn('ad_campaigns', 'creative_image_url')) {
                $table->string('creative_image_url', 500)->nullable();
            }
            if (! Schema::hasColumn('ad_campaigns', 'ad_headline')) {
                $table->string('ad_headline', 255)->nullable();
            }
            if (! Schema::hasColumn('ad_campaigns', 'ad_body')) {
                $table->text('ad_body')->nullable();
            }
            if (! Schema::hasColumn('ad_campaigns', 'last_synced_at')) {
                $table->timestamp('last_synced_at')->nullable();
            }
            if (! Schema::hasColumn('ad_campaigns', 'last_sync_error')) {
                $table->text('last_sync_error')->nullable();
            }
        });

        Schema::table('social_posts', function (Blueprint $table): void {
            if (! Schema::hasColumn('social_posts', 'image_url')) {
                $table->string('image_url', 500)->nullable();
            }
            if (! Schema::hasColumn('social_posts', 'external_post_id')) {
                $table->string('external_post_id', 120)->nullable();
            }
            if (! Schema::hasColumn('social_posts', 'permalink_url')) {
                $table->string('permalink_url', 500)->nullable();
            }
            if (! Schema::hasColumn('social_posts', 'publish_error')) {
                $table->text('publish_error')->nullable();
            }
        });

        Schema::table('trial_leads', function (Blueprint $table): void {
            if (! Schema::hasColumn('trial_leads', 'referral_code')) {
                $table->string('referral_code', 60)->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        // Non-destructive rollback for SQLite compatibility
    }
};
