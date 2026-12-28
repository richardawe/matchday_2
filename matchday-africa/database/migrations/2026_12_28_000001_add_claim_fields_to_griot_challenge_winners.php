<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Beat the Griot winners claim their prize on /beat-the-griot/claim/{code} (phone and network
// already have columns) and get an email with that link when the round is scored.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('griot_challenge_winners', function (Blueprint $t) {
            $t->timestamp('claimed_at')->nullable()->after('note');
            $t->timestamp('winner_emailed_at')->nullable()->after('claimed_at');
        });
    }

    public function down(): void
    {
        Schema::table('griot_challenge_winners', function (Blueprint $t) {
            $t->dropColumn(['claimed_at', 'winner_emailed_at']);
        });
    }
};
