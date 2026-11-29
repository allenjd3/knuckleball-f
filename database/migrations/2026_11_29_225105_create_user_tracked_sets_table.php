<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_tracked_sets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('card_set_id')->constrained('sets')->cascadeOnDelete();
            $table->string('goal_type')->default('signed_ttm');
            $table->boolean('is_public')->default(true);
            $table->timestamps();

            $table->unique(['user_id', 'card_set_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_tracked_sets');
    }
};
