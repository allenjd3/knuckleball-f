<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_cards', function (Blueprint $table) {
            $table->string('item_type')->default('card')->index();
            $table->text('story_note')->nullable();
            $table->boolean('is_custom_private')->default(false);
        });

        Schema::table('postal_mails', function (Blueprint $table) {
            $table->text('story_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('postal_mails', function (Blueprint $table) {
            $table->dropColumn('story_note');
        });

        Schema::table('user_cards', function (Blueprint $table) {
            $table->dropIndex(['item_type']);
            $table->dropColumn(['item_type', 'story_note', 'is_custom_private']);
        });
    }
};
