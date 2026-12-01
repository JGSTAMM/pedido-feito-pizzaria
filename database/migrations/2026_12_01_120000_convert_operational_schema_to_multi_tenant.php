<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const OPERATIONAL_TABLES = [
        'store_settings',
        'products',
        'pizza_sizes',
        'pizza_flavors',
        'menu_banners',
        'orders',
        'order_items',
        'payments',
        'tables',
        'floor_elements',
        'cash_registers',
        'cash_movements',
        'expenses',
        'couriers',
        'neighborhoods',
        'customers',
        'coupons',
        'marketing_campaigns',
        'campaign_dispatches',
        'abandoned_carts',
        'ad_campaigns',
        'blocked_contacts',
        'ai_conversations',
        'ai_messages',
        'ai_agent_runs',
        'agent_chat_messages',
        'social_posts',
        'printers',
        'printer_settings',
        'print_jobs',
        'print_metrics',
        'printer_alerts',
    ];

    public function up(): void
    {
        // 1. Add saas_tenant_id column + index to all standard operational tables
        foreach (self::OPERATIONAL_TABLES as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'saas_tenant_id')) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                    $table->uuid('saas_tenant_id')->nullable()->index("{$tableName}_saas_tenant_idx");
                });
            }
        }

        // 2. Migrate category_statuses from string PK (category_name) to UUID PK + (saas_tenant_id, category_name) unique
        if (Schema::hasTable('category_statuses') && ! Schema::hasColumn('category_statuses', 'id')) {
            $existingRows = DB::table('category_statuses')->get();

            Schema::dropIfExists('category_statuses_mt');
            Schema::create('category_statuses_mt', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('saas_tenant_id')->nullable()->index('category_statuses_saas_tenant_idx');
                $table->string('category_name');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['saas_tenant_id', 'category_name'], 'category_statuses_tenant_cat_unique');
            });

            foreach ($existingRows as $row) {
                DB::table('category_statuses_mt')->insert([
                    'id' => (string) Str::uuid(),
                    'saas_tenant_id' => null,
                    'category_name' => $row->category_name,
                    'is_active' => (bool) $row->is_active,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                ]);
            }

            Schema::drop('category_statuses');
            Schema::rename('category_statuses_mt', 'category_statuses');
        }

        // 3. Migrate ai_agent_configs from string PK (agent_id) to UUID PK + (saas_tenant_id, agent_id) unique
        if (Schema::hasTable('ai_agent_configs') && ! Schema::hasColumn('ai_agent_configs', 'id')) {
            $existingConfigs = DB::table('ai_agent_configs')->get();

            Schema::dropIfExists('ai_agent_configs_mt');
            Schema::create('ai_agent_configs_mt', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('saas_tenant_id')->nullable()->index('ai_agent_configs_saas_tenant_idx');
                $table->string('agent_id');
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
                $table->unique(['saas_tenant_id', 'agent_id'], 'ai_agent_configs_tenant_agent_unique');
            });

            foreach ($existingConfigs as $cfg) {
                DB::table('ai_agent_configs_mt')->insert([
                    'id' => (string) Str::uuid(),
                    'saas_tenant_id' => null,
                    'agent_id' => $cfg->agent_id,
                    'name' => $cfg->name,
                    'role' => $cfg->role,
                    'category' => $cfg->category,
                    'is_autonomous' => (bool) $cfg->is_autonomous,
                    'status_label' => $cfg->status_label ?? 'Ativo 24/7',
                    'parameters' => $cfg->parameters,
                    'runs_count' => (int) ($cfg->runs_count ?? 0),
                    'last_result_summary' => $cfg->last_result_summary,
                    'last_run_at' => $cfg->last_run_at,
                    'created_at' => $cfg->created_at ?? now(),
                    'updated_at' => $cfg->updated_at ?? now(),
                ]);
            }

            Schema::drop('ai_agent_configs');
            Schema::rename('ai_agent_configs_mt', 'ai_agent_configs');
        }

        // 4. Convert single-column global unique indexes into tenant-scoped composite unique indexes
        $uniqueConversions = [
            ['table' => 'customers', 'column' => 'phone', 'newIndex' => 'customers_tenant_phone_unique'],
            ['table' => 'coupons', 'column' => 'code', 'newIndex' => 'coupons_tenant_code_unique'],
            ['table' => 'orders', 'column' => 'short_code', 'newIndex' => 'orders_tenant_short_code_unique'],
            ['table' => 'ad_campaigns', 'column' => 'utm_campaign', 'newIndex' => 'ad_campaigns_tenant_utm_unique'],
            ['table' => 'blocked_contacts', 'column' => 'phone', 'newIndex' => 'blocked_contacts_tenant_phone_unique'],
            ['table' => 'printer_settings', 'column' => 'key', 'newIndex' => 'printer_settings_tenant_key_unique'],
        ];

        foreach ($uniqueConversions as $conv) {
            if (! Schema::hasTable($conv['table'])) {
                continue;
            }

            try {
                Schema::table($conv['table'], function (Blueprint $table) use ($conv): void {
                    $table->dropUnique([$conv['column']]);
                });
            } catch (Throwable) {
                // Already dropped or absent
            }

            try {
                Schema::table($conv['table'], function (Blueprint $table) use ($conv): void {
                    $table->unique(['saas_tenant_id', $conv['column']], $conv['newIndex']);
                });
            } catch (Throwable) {
                // Already created
            }
        }

        // 5. Production Zero-Loss Backfill: attach existing records to flagship tenant (sresralucchese) if present
        if (Schema::hasTable('saas_tenants')) {
            $flagship = DB::table('saas_tenants')
                ->whereIn('slug', ['sresralucchese', 'sr-sra-lucchese-pizzaria', 'sresralucchesepizzaria'])
                ->orderBy('created_at')
                ->first();

            if ($flagship) {
                DB::table('saas_tenants')
                    ->where('id', $flagship->id)
                    ->update([
                        'slug' => 'sresralucchese',
                        'menu_url' => '/sresralucchese',
                        'updated_at' => now(),
                    ]);

                if (Schema::hasTable('partner_restaurants') && ! empty($flagship->partner_restaurant_id)) {
                    DB::table('partner_restaurants')
                        ->where('id', $flagship->partner_restaurant_id)
                        ->update([
                            'menu_url' => '/sresralucchese',
                            'updated_at' => now(),
                        ]);
                }

                $allTenantTables = array_merge(self::OPERATIONAL_TABLES, ['category_statuses', 'ai_agent_configs']);
                foreach ($allTenantTables as $tableName) {
                    if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'saas_tenant_id')) {
                        DB::table($tableName)
                            ->whereNull('saas_tenant_id')
                            ->update(['saas_tenant_id' => $flagship->id]);
                    }
                }

                if (Schema::hasTable('users') && Schema::hasColumn('users', 'saas_tenant_id')) {
                    DB::table('users')
                        ->whereNull('saas_tenant_id')
                        ->where(function ($q): void {
                            $q->where('is_super_admin', false)->orWhereNull('is_super_admin');
                        })
                        ->update(['saas_tenant_id' => $flagship->id]);
                }
            }
        }
    }

    public function down(): void
    {
        // Non-destructive rollback to preserve multi-tenant production data
    }
};
