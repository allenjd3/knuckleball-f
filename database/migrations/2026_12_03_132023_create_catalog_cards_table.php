<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_cards', function (Blueprint $table) {
            $table->id();
            $table->string('lookup_key')->unique();
            $table->foreignId('player_id')->nullable()->constrained()->nullOnDelete();
            $table->string('player_name');
            $table->string('player_key')->index();
            $table->foreignId('card_set_id')->nullable()->constrained('sets')->nullOnDelete();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('brand')->nullable();
            $table->string('set_name')->nullable();
            $table->string('sport', 40)->nullable();
            $table->string('card_number', 40)->nullable();
            $table->string('parallel', 120)->default('Base');
            $table->string('rarity_label', 120)->nullable();
            $table->string('provider', 40);
            $table->string('external_set_id')->nullable();
            $table->string('external_card_id')->nullable()->index();
            $table->string('external_parallel_id')->nullable();
            $table->string('image_path')->nullable();
            $table->json('price_quote')->nullable();
            $table->timestamp('priced_at')->nullable();
            $table->unsignedInteger('scans_count')->default(0);
            $table->unsignedInteger('catalog_hits_count')->default(0);
            $table->timestamp('last_scanned_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_cards');
    }
};
