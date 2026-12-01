<?php

namespace Webkul\Notification\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Webkul\Notification\Contracts\PushMessage as PushMessageContract;

class PushMessage extends Model implements PushMessageContract
{
    public const AUDIENCES = ['all', 'customers', 'guests'];

    protected $fillable = ['channel_id', 'admin_id', 'title', 'body', 'url', 'image', 'audience'];

    protected $casts = ['title' => 'array', 'body' => 'array'];

    /** Text in the reader's language, else in the fallback one, else in any language. */
    public function text(string $field, string $locale, ?string $fallback): string
    {
        $texts = array_filter($this->{$field} ?? []);

        return (string) ($texts[$locale] ?? $texts[$fallback] ?? (reset($texts) ?: ''));
    }

    public function imageUrl(): ?string
    {
        return $this->image && Storage::exists($this->image) ? url(Storage::url($this->image)) : null;
    }
}
