<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** Uploaded pictures need a description before they are saved */
class ImageUpload
{
    public const RULES = ['nullable', 'string', 'max:300'];

    public static function isImage(?UploadedFile $f): bool
    {
        return $f && (str_starts_with((string) $f->getMimeType(), 'image/') || in_array(strtolower($f->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic'], true));
    }

    /** The description for the picture(s) in $field, or null when none are pictures; refused when pictures came with no description */
    public static function description(Request $request, string $field, string $descField = 'image_description'): ?string
    {
        $files = $request->file($field);
        $files = is_array($files) ? $files : array_filter([$files]);
        if (! collect($files)->contains(fn ($f) => self::isImage($f))) {
            return null;
        }
        $d = trim((string) $request->input($descField));
        if ($d === '') {
            throw ValidationException::withMessages([$descField => 'Describe what the picture shows.']);
        }

        return mb_substr($d, 0, 300);
    }
}
