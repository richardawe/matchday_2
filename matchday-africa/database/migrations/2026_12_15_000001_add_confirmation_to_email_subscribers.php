<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Double opt-in for the footer email: a row only counts once its address is confirmed.
// Existing rows are not backfilled: they stay unconfirmed and must confirm like anyone else.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('email_subscribers')) {
            return;
        }
        Schema::table('email_subscribers', function (Blueprint $table) {
            if (!Schema::hasColumn('email_subscribers', 'confirmation_token')) {
                $table->string('confirmation_token', 64)->nullable()->unique();
            }
            if (!Schema::hasColumn('email_subscribers', 'confirmed_at')) {
                $table->timestamp('confirmed_at')->nullable();
            }
            if (!Schema::hasColumn('email_subscribers', 'last_emailed_at')) {
                // When the form last emailed this address: one email per address per day,
                // and the rolling hourly cap counts these.
                $table->timestamp('last_emailed_at')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('email_subscribers')) {
            return;
        }
        Schema::table('email_subscribers', function (Blueprint $table) {
            foreach (['confirmation_token', 'confirmed_at', 'last_emailed_at'] as $column) {
                if (Schema::hasColumn('email_subscribers', $column)) {
                    if ($column === 'confirmation_token') {
                        $table->dropUnique(['confirmation_token']);
                    } elseif ($column === 'last_emailed_at') {
                        $table->dropIndex(['last_emailed_at']);
                    }
                    $table->dropColumn($column);
                }
            }
        });
    }
};
