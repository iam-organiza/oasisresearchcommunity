<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Pictures placed inside Knowledge Base articles, by editors and by members
 * writing posts (phase 4, P4-2).
 */
final class ArticleImages
{
    /** @var array<string, list<string>> */
    public const RULES = ['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120']];

    /** @var array<string, string> */
    public const MESSAGES = ['image.max' => 'The image must be 5 MB or smaller.'];

    /**
     * Saves an image and returns its path relative to the public folder.
     */
    public static function store(UploadedFile $file): string
    {
        $name = 'img_'.Str::lower(Str::random(20)).'.'.$file->extension();
        Storage::disk('media')->putFileAs('blog_images', $file, $name);

        return 'assets/media/blog_images/'.$name;
    }
}
