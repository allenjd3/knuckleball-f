<?php

use App\Support\CanonicalEmail;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('canonical_email')->nullable()->index();
        });

        Schema::create('blocked_emails', function (Blueprint $table) {
            $table->id();
            $table->string('email_hash', 64)->unique();
            $table->timestamps();
        });

        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);

        DB::table('users')->select(['id', 'email'])->orderBy('id')->chunkById(500, function ($users): void {
            foreach ($users as $user) {
                DB::table('users')->where('id', $user->id)->update(['canonical_email' => CanonicalEmail::from($user->email)]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_emails');

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['canonical_email']);
            $table->dropColumn('canonical_email');
        });
    }
};
