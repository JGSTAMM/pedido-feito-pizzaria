<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ingredients')) {
            Schema::create('ingredients', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('saas_tenant_id')->nullable()->index();
                $table->string('name', 160);
                $table->string('kind', 20)->default('purchased'); // purchased | prepared
                $table->string('unit', 10)->default('kg'); // kg | g | l | ml | un
                $table->integer('unit_cost_cents')->default(0); // cost per 1 $unit in cents
                $table->decimal('prep_loss_percent', 5, 2)->default(0); // 0.00 - 95.00
                $table->decimal('yield_quantity', 12, 4)->nullable();
                $table->string('yield_unit', 10)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ingredient_recipes')) {
            Schema::create('ingredient_recipes', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('saas_tenant_id')->nullable()->index();
                $table->foreignUuid('parent_ingredient_id')->constrained('ingredients')->cascadeOnDelete();
                $table->foreignUuid('child_ingredient_id')->constrained('ingredients')->cascadeOnDelete();
                $table->decimal('quantity', 12, 4);
                $table->string('unit', 10);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('product_recipes')) {
            Schema::create('product_recipes', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('saas_tenant_id')->nullable()->index();
                $table->string('recipeable_type', 120);
                $table->uuid('recipeable_id');
                $table->foreignUuid('ingredient_id')->constrained('ingredients')->cascadeOnDelete();
                $table->decimal('quantity', 12, 4);
                $table->string('unit', 10);
                $table->timestamps();

                $table->index(['recipeable_type', 'recipeable_id']);
            });
        }

        if (! Schema::hasTable('nfe_imports')) {
            Schema::create('nfe_imports', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('saas_tenant_id')->nullable()->index();
                $table->string('access_key', 60)->nullable()->index();
                $table->string('supplier_name', 180)->nullable();
                $table->timestamp('issued_at')->nullable();
                $table->integer('total_amount_cents')->default(0);
                $table->integer('items_matched')->default(0);
                $table->json('raw_items')->nullable();
                $table->uuid('imported_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nfe_imports');
        Schema::dropIfExists('product_recipes');
        Schema::dropIfExists('ingredient_recipes');
        Schema::dropIfExists('ingredients');
    }
};
