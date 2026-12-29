<?php

namespace App\Rules;

use App\Support\ImageText;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Refuse HTML with an <img> that has no description (alt text) */
class ImagesDescribed implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $missing = ImageText::missing(is_string($value) ? $value : '');
        if ($missing) {
            $src = ImageText::src($missing[0]);
            $fail('Every image needs a description. Add alt="…" to '.(count($missing) === 1 ? 'the image' : 'the '.count($missing).' images').($src !== '' ? ' ('.basename($src).(count($missing) > 1 ? ' and others' : '').')' : '').'.');
        }
    }
}
