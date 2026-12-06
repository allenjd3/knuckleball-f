<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->timestamp('rts_counted_from')->nullable()->after('rts_flagged_at');
            $table->timestamp('rts_expired_at')->nullable()->after('rts_counted_from');
        });
    }

    public function down(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->dropColumn(['rts_counted_from', 'rts_expired_at']);
        });
    }
};
