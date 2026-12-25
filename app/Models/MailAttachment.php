<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file sent with a message, on the private disk.
 */
#[Fillable(['message_id', 'path', 'name', 'mime', 'size'])]
class MailAttachment extends Model
{
    public const string DISK = 'local';

    /**
     * @return BelongsTo<MailMessage, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(MailMessage::class, 'message_id');
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/') && $this->mime !== 'image/heic';
    }

    public function icon(): string
    {
        $extension = strtolower(pathinfo($this->name, PATHINFO_EXTENSION));

        return match (true) {
            $this->isImage() || $extension === 'heic' => 'fa-file-image',
            str_starts_with((string) $this->mime, 'video/') => 'fa-file-video',
            $extension === 'pdf' => 'fa-file-pdf',
            in_array($extension, ['doc', 'docx'], true) => 'fa-file-word',
            in_array($extension, ['xls', 'xlsx', 'csv'], true) => 'fa-file-excel',
            in_array($extension, ['ppt', 'pptx'], true) => 'fa-file-powerpoint',
            $extension === 'zip' => 'fa-file-zipper',
            default => 'fa-file-lines',
        };
    }

    public function sizeLabel(): string
    {
        return $this->size >= 1048576
            ? number_format($this->size / 1048576, 1).' MB'
            : max(1, (int) round($this->size / 1024)).' KB';
    }
}
