<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// "Tell me when it's ready" signups for the African Warriors deck (/warriors). Used only for that one email.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('warrior_signups')) {
            return;
        }
        Schema::create('warrior_signups', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_medium', 100)->nullable();
            $table->string('utm_campaign', 150)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('consented_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warrior_signups');
    }
};
