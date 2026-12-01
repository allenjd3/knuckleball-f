<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The member's own mailing address, used as the return address and SASE
 * recipient when printing TTM envelopes and labels.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('mailing_name')->nullable();
            $table->string('mailing_address_1')->nullable();
            $table->string('mailing_address_2')->nullable();
            $table->string('mailing_city')->nullable();
            $table->string('mailing_state', 50)->nullable();
            $table->string('mailing_postal_code', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'mailing_name',
                'mailing_address_1',
                'mailing_address_2',
                'mailing_city',
                'mailing_state',
                'mailing_postal_code',
            ]);
        });
    }
};
