<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('information_requests', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->string('status')->default('open');
            $table->foreignId('player_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('player_name')->nullable();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('team_name')->nullable();
            // Identifies an open request so duplicates combine; null once it is closed.
            $table->string('open_key')->nullable()->unique();
            $table->string('decline_reason')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'type']);
        });

        Schema::create('information_request_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('information_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('note', 280)->nullable();
            $table->timestamps();

            $table->unique(['information_request_id', 'user_id'], 'information_request_user_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('information_request_user');
        Schema::dropIfExists('information_requests');
    }
};
