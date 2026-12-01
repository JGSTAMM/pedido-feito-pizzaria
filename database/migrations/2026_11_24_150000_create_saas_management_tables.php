<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saas_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->text('description')->nullable();
            $table->decimal('monthly_price', 10, 2);
            $table->integer('trial_days')->default(15);
            $table->integer('max_users')->nullable();
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('saas_tenants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('restaurant_name', 160);
            $table->string('slug', 180)->unique();
            $table->string('cnpj_cpf', 30)->nullable();
            $table->string('segment', 120)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('state', 10)->nullable();
            $table->string('menu_url', 500)->nullable();
            $table->string('owner_name', 150);
            $table->string('owner_email', 160);
            $table->string('owner_phone', 25)->nullable();
            $table->foreignUuid('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('partner_restaurant_id')->nullable()->constrained('partner_restaurants')->nullOnDelete();
            $table->foreignUuid('saas_plan_id')->constrained('saas_plans');
            $table->decimal('monthly_fee', 10, 2);
            $table->unsignedTinyInteger('billing_day')->default(10);
            $table->unsignedTinyInteger('grace_period_days')->default(5);
            $table->string('subscription_status', 30)->default('trial'); // trial, active, past_due, suspended, cancelled
            $table->timestamp('trial_ends_at')->nullable();
            $table->date('started_at')->nullable();
            $table->date('next_due_date')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('saas_invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('saas_tenant_id')->constrained('saas_tenants')->cascadeOnDelete();
            $table->string('reference_month', 7)->index(); // YYYY-MM
            $table->decimal('amount', 10, 2);
            $table->date('due_date');
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_method', 30)->default('pix');
            $table->string('status', 20)->default('pending'); // pending, paid, overdue, cancelled
            $table->string('gateway_payment_id', 120)->nullable()->index();
            $table->text('pix_qr_code')->nullable();
            $table->longText('pix_qr_code_base64')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_super_admin')->default(false)->after('is_active');
            $table->uuid('saas_tenant_id')->nullable()->index()->after('is_super_admin');
        });

        Schema::table('trial_leads', function (Blueprint $table) {
            $table->uuid('converted_tenant_id')->nullable()->index()->after('status');
            $table->timestamp('converted_at')->nullable()->after('converted_tenant_id');
        });
    }

    public function down(): void
    {
        Schema::table('trial_leads', function (Blueprint $table) {
            $table->dropColumn(['converted_tenant_id', 'converted_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_super_admin', 'saas_tenant_id']);
        });

        Schema::dropIfExists('saas_invoices');
        Schema::dropIfExists('saas_tenants');
        Schema::dropIfExists('saas_plans');
    }
};
