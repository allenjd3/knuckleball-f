<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pack_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('card_pack_id')->constrained('packs')->cascadeOnDelete();
            $table->foreignId('player_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('card_set_id')->nullable()->constrained('sets')->nullOnDelete();
            $table->string('card_number')->nullable();
            $table->foreignId('added_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['card_pack_id', 'player_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pack_items');
    }
};
