<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('complement_groups')) {
            Schema::create('complement_groups', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('saas_tenant_id')->nullable()->index();
                $table->string('title', 150);
                $table->string('selection_type', 20)->default('single'); // single | multiple | summable
                $table->unsignedInteger('min_qty')->default(0); // 0 = optional, >= 1 = required
                $table->unsignedInteger('max_qty')->default(1);
                $table->string('status', 20)->default('active'); // active | inactive | out_of_stock
                $table->integer('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('complement_options')) {
            Schema::create('complement_options', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('saas_tenant_id')->nullable()->index();
                $table->foreignUuid('complement_group_id')->constrained('complement_groups')->cascadeOnDelete();
                $table->string('name', 150);
                $table->string('description', 255)->nullable();
                $table->integer('price')->default(0); // cents
                $table->string('image')->nullable();
                $table->string('pdv_code', 60)->nullable();
                $table->unsignedInteger('max_qty_per_option')->nullable();
                $table->boolean('is_active')->default(true);
                $table->integer('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('complement_group_product')) {
            Schema::create('complement_group_product', function (Blueprint $table) {
                $table->uuid('saas_tenant_id')->nullable()->index();
                $table->foreignUuid('complement_group_id')->constrained('complement_groups')->cascadeOnDelete();
                $table->foreignUuid('product_id')->constrained('products')->cascadeOnDelete();
                $table->integer('sort_order')->default(0);
                $table->timestamps();

                $table->primary(['complement_group_id', 'product_id']);
            });
        }

        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'availability_schedule')) {
                $table->json('availability_schedule')->nullable()->after('variations');
            }
            if (! Schema::hasColumn('products', 'track_stock')) {
                $table->boolean('track_stock')->default(false)->after('availability_schedule');
            }
            if (! Schema::hasColumn('products', 'stock_quantity')) {
                $table->integer('stock_quantity')->nullable()->after('track_stock');
            }
            if (! Schema::hasColumn('products', 'stock_alert_threshold')) {
                $table->integer('stock_alert_threshold')->default(5)->after('stock_quantity');
            }
            if (! Schema::hasColumn('products', 'is_out_of_stock')) {
                $table->boolean('is_out_of_stock')->default(false)->after('stock_alert_threshold');
            }
            if (! Schema::hasColumn('products', 'pdv_code')) {
                $table->string('pdv_code', 60)->nullable()->after('is_out_of_stock');
            }
        });

        Schema::table('store_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('store_settings', 'category_schedules')) {
                $table->json('category_schedules')->nullable();
            }
        });

        Schema::table('order_items', function (Blueprint $table) {
            if (! Schema::hasColumn('order_items', 'selected_complements')) {
                $table->json('selected_complements')->nullable()->after('notes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            if (Schema::hasColumn('order_items', 'selected_complements')) {
                $table->dropColumn('selected_complements');
            }
        });

        Schema::table('store_settings', function (Blueprint $table) {
            if (Schema::hasColumn('store_settings', 'category_schedules')) {
                $table->dropColumn('category_schedules');
            }
        });

        Schema::table('products', function (Blueprint $table) {
            foreach ([
                'availability_schedule',
                'track_stock',
                'stock_quantity',
                'stock_alert_threshold',
                'is_out_of_stock',
                'pdv_code',
            ] as $col) {
                if (Schema::hasColumn('products', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('complement_group_product');
        Schema::dropIfExists('complement_options');
        Schema::dropIfExists('complement_groups');
    }
};
