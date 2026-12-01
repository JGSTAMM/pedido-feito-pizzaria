<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Interactive Agent Team Chat Messages
        if (! Schema::hasTable('agent_chat_messages')) {
            Schema::create('agent_chat_messages', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('agent_id')->index(); // bia, theo, lucas, enzo, clara, maya, otavio, lorena, rafael, davi, samuel
                $table->string('sender')->default('agent'); // user, agent
                $table->text('content');
                $table->string('action_taken')->nullable(); // e.g. "Pedi pro Theo reforçar o anúncio de sexta"
                $table->json('metadata')->nullable(); // metrics, payload, suggestions
                $table->timestamps();
            });
        }

        // 2. Menu Banners for Digital Menu and Ads
        if (! Schema::hasTable('menu_banners')) {
            Schema::create('menu_banners', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('product_id')->nullable()->constrained('products')->nullOnDelete();
                $table->string('title');
                $table->string('subtitle')->nullable();
                $table->string('badge_text')->nullable();
                $table->decimal('price', 10, 2)->nullable();
                $table->text('image_url');
                $table->string('theme_prompt')->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('is_ad_ready')->default(true); // "Virar anúncio"
                $table->integer('display_order')->default(0);
                $table->timestamps();
            });
        }

        // 3. Blocked Contacts (WhatsApp / Omnichannel)
        if (! Schema::hasTable('blocked_contacts')) {
            Schema::create('blocked_contacts', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('phone')->unique();
                $table->string('name')->nullable();
                $table->string('reason')->default('Spam ou trote');
                $table->string('blocked_by')->default('Admin');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_contacts');
        Schema::dropIfExists('menu_banners');
        Schema::dropIfExists('agent_chat_messages');
    }
};
