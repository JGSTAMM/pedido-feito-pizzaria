<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('store_settings', 'mercadopago_public_key')) {
                $table->string('mercadopago_public_key', 255)->nullable()->after('mercadopago_access_token');
            }
        });
    }

    public function down(): void
    {
        Schema::table('store_settings', function (Blueprint $table) {
            if (Schema::hasColumn('store_settings', 'mercadopago_public_key')) {
                $table->dropColumn('mercadopago_public_key');
            }
        });
    }
};
