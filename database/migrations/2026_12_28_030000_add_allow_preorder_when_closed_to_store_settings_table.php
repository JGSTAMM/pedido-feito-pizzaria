<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('store_settings', 'allow_preorder_when_closed')) {
            Schema::table('store_settings', function (Blueprint $table) {
                $table->boolean('allow_preorder_when_closed')->default(false)->after('is_open');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('store_settings', 'allow_preorder_when_closed')) {
            Schema::table('store_settings', function (Blueprint $table) {
                $table->dropColumn('allow_preorder_when_closed');
            });
        }
    }
};
