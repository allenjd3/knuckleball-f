<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds `visibility` (private | public | collaborative) and copy lineage to
 * the existing `packs` table. `is_public` is kept and synced by the model so
 * existing screens keep working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packs', function (Blueprint $table) {
            $table->string('visibility')->default('public')->index();
            $table->foreignId('copied_from_pack_id')->nullable()->constrained('packs')->nullOnDelete();
        });

        DB::table('packs')->where('is_public', false)->update(['visibility' => 'private']);
    }

    public function down(): void
    {
        Schema::table('packs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('copied_from_pack_id');
            $table->dropIndex(['visibility']);
            $table->dropColumn('visibility');
        });
    }
};
