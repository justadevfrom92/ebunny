<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What staff tell a customer who asks "why was I charged this fee?" (Corral → Fee Answers). Matched to a charge by its description. */
class FeeAnswer extends Model
{
    protected $guarded = ['id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The answer for a charge description (the longest fee name it starts with, case ignored) */
    public static function match(string $description, $answers = null): ?self
    {
        $answers ??= self::all();

        return $answers->filter(fn ($a) => str_starts_with(mb_strtolower($description), mb_strtolower($a->fee)))->sortByDesc(fn ($a) => mb_strlen($a->fee))->first();
    }

    /** The answer with this charge's amount and date filled in */
    public function answerFor(LedgerEntry $e): string
    {
        return strtr($this->answer, ['{amount}' => '$'.number_format(abs((float) $e->amount), 2), '{date}' => $e->created_at->format('F j, Y')]);
    }
}
