<?php

namespace App\Models;

use App\Support\CustomerText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A saved SMS reply: staff pick it in Send a Text and it drops into the message box to edit before sending. */
class SmsReply extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** {first_name}, {name} and {account} filled in for the customer, when there is one. */
    public function textFor(?Customer $c): string
    {
        $body = $c && CustomerText::lang($c) === 'es' && $this->body_es ? $this->body_es : $this->body;

        return strtr($body, $c ? ['{first_name}' => $c->first_name ?? '', '{name}' => $c->name, '{account}' => $c->account] : []);
    }
}
