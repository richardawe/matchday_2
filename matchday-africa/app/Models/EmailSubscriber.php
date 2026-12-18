<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class EmailSubscriber extends Model
{
    protected $fillable = ['email', 'list', 'source', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'user_id', 'unsubscribe_token', 'consented_at', 'unsubscribed_at',
        'confirmation_token', 'confirmed_at', 'last_emailed_at'];

    protected $casts = ['consented_at' => 'datetime', 'unsubscribed_at' => 'datetime', 'confirmed_at' => 'datetime', 'last_emailed_at' => 'datetime'];

    public static function ready(): bool
    {
        static $ready = null;

        return $ready ??= Schema::hasTable('email_subscribers');
    }

    /** Double opt-in is live once the confirmation columns exist. */
    public static function confirmable(): bool
    {
        static $confirmable = null;

        return $confirmable ??= self::ready() && Schema::hasColumn('email_subscribers', 'confirmed_at');
    }

    /** Who may be sent the digest: confirmed and not unsubscribed. */
    public function scopeActive($query)
    {
        $query->whereNull('unsubscribed_at');

        // Before the migration nobody has confirmed, so nobody counts.
        return self::confirmable() ? $query->whereNotNull('confirmed_at') : $query->whereRaw('1 = 0');
    }
}
