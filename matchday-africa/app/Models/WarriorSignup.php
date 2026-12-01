<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** An email address waiting to hear when the African Warriors deck is ready (/warriors). */
class WarriorSignup extends Model
{
    protected $fillable = ['email', 'utm_source', 'utm_medium', 'utm_campaign', 'user_id', 'consented_at'];

    protected $casts = ['consented_at' => 'datetime'];

    /** False until the migration has run: the page then shows the deck without the form. */
    public static function ready(): bool
    {
        static $ready = null;

        return $ready ??= Schema::hasTable('warrior_signups');
    }
}
