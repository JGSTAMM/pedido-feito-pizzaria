<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_restaurants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 140);
            $table->string('slug', 160)->unique();
            $table->string('initials', 6)->default('PF');
            $table->string('logo_url', 500)->nullable();
            $table->string('tile_bg_color', 20)->default('#6D28D9');
            $table->string('tile_text_color', 20)->default('#FFFFFF');
            $table->string('segment', 120)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('menu_url', 500)->default('/menu');
            $table->text('testimonial_quote')->nullable();
            $table->string('testimonial_author', 120)->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_restaurants');
    }
};
