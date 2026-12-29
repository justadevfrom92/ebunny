<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ranger → Auto Tags: a ticket whose subject or customer message has the keyword gets the tag */
class TicketTagRule extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Tag a ticket from its subject and $text (a customer message); returns the tags added */
    public static function apply(SupportTicket $t, string $text): array
    {
        $hay = mb_strtolower($t->subject.' '.$text);
        $have = $t->tags ?? [];
        $add = self::where('active', true)->get()->filter(fn ($r) => preg_match('/(?<![\p{L}\p{N}])'.preg_quote(mb_strtolower($r->keyword), '/').'(?![\p{L}\p{N}])/u', $hay))
            ->pluck('tag')->unique()->diff($have)->values()->all();
        if ($add) {
            $t->forceFill(['tags' => array_values(array_merge($have, $add))])->saveQuietly();
        }

        return $add;
    }
}
