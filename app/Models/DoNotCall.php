<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A phone number staff must not call (Corral → Do Not Call). Texts and emails aren't affected. */
class DoNotCall extends Model
{
    protected $table = 'do_not_call';

    protected $guarded = ['id'];

    private static ?array $numbers = null;

    /** The last 10 digits of a phone number, or null. */
    public static function digits(?string $phone): ?string
    {
        $d = preg_replace('/\D/', '', (string) $phone);

        return strlen($d) >= 10 ? substr($d, -10) : null;
    }

    public static function has(?string $phone): bool
    {
        $d = self::digits($phone);
        self::$numbers ??= self::pluck('phone')->flip()->all();

        return $d !== null && isset(self::$numbers[$d]);
    }

    public static function forget(): void
    {
        self::$numbers = null;
    }

    public static function display(string $digits): string
    {
        return '('.substr($digits, 0, 3).') '.substr($digits, 3, 3).'-'.substr($digits, 6);
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::forget());
        static::deleted(fn () => self::forget());
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
