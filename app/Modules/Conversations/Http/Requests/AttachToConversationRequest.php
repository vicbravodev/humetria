<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Http\Requests;

use App\Modules\Messaging\Data\ChatMediaFile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use LogicException;

/**
 * A file of the staff to the person, with an optional caption (WhatsApp shows up to 1,024 characters). Its type and its size are
 * decided by its content (AttachmentRules); here only that it is a file and not past the largest the console sends.
 */
final class AttachToConversationRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('attend-conversations');

        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.intdiv(config()->integer('conversations.upload_max_bytes.file'), 1024)],
            'caption' => ['nullable', 'string', 'max:1024'],
        ];
    }

    /** The upload where PHP left it; the action measures and types it itself. */
    public function media(): ChatMediaFile
    {
        $file = $this->file('file');

        if (! $file instanceof UploadedFile) {
            throw new LogicException('The rules let only one file through.');
        }

        $path = $file->getRealPath();

        return new ChatMediaFile($path === false ? '' : $path, '', $file->getClientOriginalName(), $file->getSize() ?: 0);
    }

    public function caption(): ?string
    {
        $caption = $this->string('caption')->trim()->toString();

        return $caption === '' ? null : $caption;
    }
}
