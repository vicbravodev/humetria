<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Support;

use App\Modules\Conversations\Exceptions\AttachmentRefused;
use App\Modules\Messaging\Data\ChatMediaFile;
use finfo;

/**
 * What a file of the staff may be: its content decides, never its name nor the type the browser declared. JPEG and PNG up to
 * 5 MB (Meta's image limit); PDF, Word, Excel, PowerPoint, TXT, MP4, 3GP and the audio WhatsApp plays up to 16 MB.
 */
final readonly class AttachmentRules
{
    /** The longest name the message keeps (its column). */
    private const int NAME_LENGTH = 255;

    /** What finfo reads in the content → the type it goes out as: Meta knows some by another name. */
    private const array TYPES = [
        'image/jpeg' => 'image/jpeg',
        'image/png' => 'image/png',
        'application/pdf' => 'application/pdf',
        'application/msword' => 'application/msword',
        'application/vnd.ms-excel' => 'application/vnd.ms-excel',
        'application/vnd.ms-powerpoint' => 'application/vnd.ms-powerpoint',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'text/plain' => 'text/plain',
        'video/mp4' => 'video/mp4',
        'video/3gpp' => 'video/3gpp',
        'audio/x-hx-aac-adts' => 'audio/aac',
        'audio/aac' => 'audio/aac',
        'audio/AMR' => 'audio/amr',
        'audio/amr' => 'audio/amr',
        'audio/mpeg' => 'audio/mpeg',
        'audio/x-m4a' => 'audio/mp4',
        'audio/mp4' => 'audio/mp4',
        'audio/ogg' => 'audio/ogg',
    ];

    /**
     * The container of a Word, Excel or PowerPoint of before 2007, when finfo cannot tell which of the three it holds: the content
     * proves the container, and only then the extension picks among those three.
     */
    private const array CONTAINERS = ['application/x-ole-storage', 'application/CDFV2', 'application/vnd.ms-office'];

    private const array LEGACY_OFFICE = ['doc' => 'application/msword', 'xls' => 'application/vnd.ms-excel', 'ppt' => 'application/vnd.ms-powerpoint'];

    /**
     * The file as it goes out: the type its content says, and its name cut to fit.
     *
     * @throws AttachmentRefused
     */
    public function check(ChatMediaFile $file): ChatMediaFile
    {
        $mime = $this->mime($file) ?? throw new AttachmentRefused('No se puede enviar ese tipo de archivo. Envía una imagen JPG o PNG; un PDF, Word, Excel, PowerPoint o TXT; un video MP4 o 3GP; o un audio AAC, AMR, MP3, M4A u OGG.');
        $image = str_starts_with($mime, 'image/');
        // Measured here: the size it was handed proves nothing.
        $size = filesize($file->path);

        if ($size === false || $size > config()->integer($image ? 'conversations.upload_max_bytes.image' : 'conversations.upload_max_bytes.file')) {
            throw new AttachmentRefused($image ? 'La imagen pesa más de 5 MB, el máximo de WhatsApp para imágenes.' : 'El archivo pesa más de 16 MB, el máximo que se envía desde la consola.');
        }

        return new ChatMediaFile($file->path, $mime, mb_substr($file->name, 0, self::NAME_LENGTH), $size);
    }

    private function mime(ChatMediaFile $file): ?string
    {
        $read = is_file($file->path) ? (string) (new finfo(FILEINFO_MIME_TYPE))->file($file->path) : '';

        if (in_array($read, self::CONTAINERS, true)) {
            return self::LEGACY_OFFICE[strtolower(pathinfo($file->name, PATHINFO_EXTENSION))] ?? null;
        }

        return self::TYPES[$read] ?? null;
    }
}
