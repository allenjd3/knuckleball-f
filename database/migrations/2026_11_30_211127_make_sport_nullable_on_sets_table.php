<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Scanned sets were all filed under the "baseball" default. Unknown is now
 * null, and catalog sets learn their sport the next time they are scanned.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sets', function (Blueprint $table) {
            $table->string('sport')->nullable()->default(null)->change();
        });

        DB::table('sets')->whereNotNull('external_set_id')->update(['sport' => null]);
    }

    public function down(): void
    {
        DB::table('sets')->whereNull('sport')->update(['sport' => 'baseball']);

        Schema::table('sets', function (Blueprint $table) {
            $table->string('sport')->nullable(false)->default('baseball')->change();
        });
    }
};
