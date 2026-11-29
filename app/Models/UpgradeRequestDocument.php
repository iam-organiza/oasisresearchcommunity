<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A file sent with an upgrade request, on the private `local` disk. Deleting
 * the row deletes the file.
 *
 * @property int $id
 * @property int $upgrade_request_id
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size
 */
#[Fillable(['path', 'original_name', 'mime_type', 'size'])]
class UpgradeRequestDocument extends Model
{
    protected static function booted(): void
    {
        static::deleted(function (UpgradeRequestDocument $document): void {
            Storage::disk('local')->delete($document->path);
        });
    }

    /**
     * @return BelongsTo<UpgradeRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(UpgradeRequest::class, 'upgrade_request_id');
    }
}
