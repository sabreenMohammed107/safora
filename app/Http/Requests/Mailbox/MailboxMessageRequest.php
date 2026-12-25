<?php

declare(strict_types=1);

namespace App\Http\Requests\Mailbox;

use App\Services\Mailbox\RecipientDirectory;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * A new message, a forward or a reply. Recipients are picker tokens, each checked against what the
 * signed-in person may write to (RecipientDirectory); replies have no recipients of their own.
 */
class MailboxMessageRequest extends FormRequest
{
    public const int MAX_FILES = 10;

    /** Kilobytes per attachment. */
    public const int MAX_FILE_KB = 20480;

    public const string MIMES = 'pdf,jpg,jpeg,png,webp,gif,heic,mp4,mov,webm,doc,docx,xls,xlsx,ppt,pptx,csv,txt,zip';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $reply = $this->routeIs('*.mailbox.reply');
        $directory = app(RecipientDirectory::class);
        $allowed = function (string $attribute, mixed $value, Closure $fail) use ($directory): void {
            if (! is_string($value) || ! $directory->allows($this->user(), $value)) {
                $fail(__('mailbox.errors.recipient'));
            }
        };

        return [
            'to' => $reply ? ['prohibited'] : ['required', 'array', 'min:1', 'max:50'],
            'to.*' => ['string', 'max:64', $allowed],
            'cc' => $reply ? ['prohibited'] : ['nullable', 'array', 'max:50'],
            'cc.*' => ['string', 'max:64', $allowed],
            'subject' => $reply || $this->routeIs('*.mailbox.forward.store') ? ['prohibited'] : ['required', 'string', 'max:200'],
            'body' => $this->routeIs('*.mailbox.forward.store') ? ['nullable', 'string', 'max:20000'] : ['required', 'string', 'max:20000'],
            'important' => ['boolean'],
            'all' => ['boolean'],
            'draft' => ['nullable', 'integer'],
            'files' => ['nullable', 'array', 'max:'.self::MAX_FILES],
            'files.*' => ['file', 'mimes:'.self::MIMES, 'max:'.self::MAX_FILE_KB],
        ];
    }

    /**
     * @return list<string>
     */
    public function tokens(string $field): array
    {
        return array_values(array_unique(array_map('strval', (array) $this->validated($field, []))));
    }

    public function body(): string
    {
        return trim((string) $this->validated('body', ''));
    }

    public function subject(): string
    {
        return trim((string) $this->validated('subject'));
    }

    /**
     * @return list<UploadedFile>
     */
    public function attachments(): array
    {
        return array_values(array_filter((array) $this->file('files', []), fn ($file): bool => $file instanceof UploadedFile));
    }
}
