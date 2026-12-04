<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('saas_tenants') && ! Schema::hasColumn('saas_tenants', 'is_internal_hq')) {
            Schema::table('saas_tenants', function (Blueprint $table) {
                $table->boolean('is_internal_hq')->default(false)->index()->after('slug');
            });
        }

        if (Schema::hasTable('trial_leads')) {
            Schema::table('trial_leads', function (Blueprint $table) {
                if (! Schema::hasColumn('trial_leads', 'source')) {
                    $table->string('source', 40)->default('landing')->index()->after('status');
                }
                if (! Schema::hasColumn('trial_leads', 'segment')) {
                    $table->string('segment', 120)->nullable()->after('restaurant_name');
                }
                if (! Schema::hasColumn('trial_leads', 'city')) {
                    $table->string('city', 120)->nullable()->after('segment');
                }
                if (! Schema::hasColumn('trial_leads', 'state')) {
                    $table->string('state', 10)->nullable()->after('city');
                }
                if (! Schema::hasColumn('trial_leads', 'address')) {
                    $table->string('address', 255)->nullable()->after('state');
                }
                if (! Schema::hasColumn('trial_leads', 'website')) {
                    $table->string('website', 255)->nullable()->after('address');
                }
                if (! Schema::hasColumn('trial_leads', 'google_place_id')) {
                    $table->string('google_place_id', 120)->nullable()->index()->after('website');
                }
                if (! Schema::hasColumn('trial_leads', 'google_maps_url')) {
                    $table->string('google_maps_url', 500)->nullable()->after('google_place_id');
                }
                if (! Schema::hasColumn('trial_leads', 'google_rating')) {
                    $table->decimal('google_rating', 3, 2)->nullable()->after('google_maps_url');
                }
                if (! Schema::hasColumn('trial_leads', 'google_reviews_count')) {
                    $table->integer('google_reviews_count')->nullable()->after('google_rating');
                }
                if (! Schema::hasColumn('trial_leads', 'notes')) {
                    $table->text('notes')->nullable()->after('google_reviews_count');
                }
                if (! Schema::hasColumn('trial_leads', 'last_contacted_at')) {
                    $table->timestamp('last_contacted_at')->nullable()->after('notes');
                }
                if (! Schema::hasColumn('trial_leads', 'ai_conversation_id')) {
                    $table->uuid('ai_conversation_id')->nullable()->index()->after('converted_at');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('trial_leads')) {
            Schema::table('trial_leads', function (Blueprint $table) {
                $cols = array_values(array_filter([
                    'source',
                    'segment',
                    'city',
                    'state',
                    'address',
                    'website',
                    'google_place_id',
                    'google_maps_url',
                    'google_rating',
                    'google_reviews_count',
                    'notes',
                    'last_contacted_at',
                    'ai_conversation_id',
                ], fn (string $c) => Schema::hasColumn('trial_leads', $c)));

                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('saas_tenants') && Schema::hasColumn('saas_tenants', 'is_internal_hq')) {
            Schema::table('saas_tenants', function (Blueprint $table) {
                $table->dropColumn('is_internal_hq');
            });
        }
    }
};
