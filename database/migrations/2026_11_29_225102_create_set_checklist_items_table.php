<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('set_checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('card_set_id')->constrained('sets')->cascadeOnDelete();
            $table->string('card_number');
            $table->foreignId('player_id')->nullable()->constrained()->nullOnDelete();
            $table->string('player_name_raw');
            $table->string('parallel')->default('Base');
            $table->foreignId('contributed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['card_set_id', 'card_number', 'parallel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('set_checklist_items');
    }
};
