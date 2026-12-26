<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A Staff Guide how-to (Account → Staff Guide): numbered steps written by staff, for staff. */
class GuideArticle extends Model
{
    public const TOPICS = ['Accounts', 'Billing & Payments', 'Calls & Tickets', 'Orders & Enrollment', 'Collections', 'Your Account', 'Other'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['steps' => 'array'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Whoever wrote it, or a Lead */
    public function editableBy(User $u): bool
    {
        return $this->author_id === $u->id || $u->isLead();
    }

    public function quizQuestions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class);
    }
}
