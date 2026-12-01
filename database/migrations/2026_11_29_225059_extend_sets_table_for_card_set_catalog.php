<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The existing `sets` table (App\Models\CardSet) becomes the card set
 * catalog. `manufacturer` acts as the brand, `total_card_count` as the
 * total cards, and `user_id` as the creator.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sets', function (Blueprint $table) {
            $table->string('external_set_id')->nullable()->unique();
            $table->string('sport')->default('baseball');
            $table->boolean('allow_public_contributions')->default(false);
            $table->index('year');
        });
    }

    public function down(): void
    {
        Schema::table('sets', function (Blueprint $table) {
            $table->dropUnique(['external_set_id']);
            $table->dropIndex(['year']);
            $table->dropColumn(['external_set_id', 'sport', 'allow_public_contributions']);
        });
    }
};
