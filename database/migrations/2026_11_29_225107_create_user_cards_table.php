<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('player_id')->nullable()->constrained()->nullOnDelete();
            $table->string('player_name_raw')->nullable();
            $table->foreignId('card_set_id')->nullable()->constrained('sets')->nullOnDelete();
            $table->string('card_number')->nullable();
            $table->string('parallel')->default('Base');
            $table->string('source')->default('manual');
            $table->string('ttm_status')->default('unsigned')->index();
            $table->string('storage_location')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_for_sale_or_trade')->default(false);
            $table->string('trade_sale_note')->nullable();
            $table->decimal('asking_price', 8, 2)->nullable();
            $table->decimal('estimated_raw_value', 8, 2)->nullable();
            $table->decimal('last_sold_graded_value', 8, 2)->nullable();
            $table->string('rarity_label')->nullable();
            $table->string('front_image_path')->nullable();
            $table->string('back_image_path')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'player_id', 'ttm_status']);
            $table->index(['card_set_id', 'card_number']);
            $table->index(['player_id', 'is_for_sale_or_trade']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_cards');
    }
};
