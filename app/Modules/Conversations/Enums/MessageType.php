<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Enums;

/** What a message carries; a sticker, location or contact is kept as unsupported. */
enum MessageType: string
{
    case Text = 'text';
    case Template = 'template';
    case Image = 'image';
    case Document = 'document';
    case Audio = 'audio';
    case Video = 'video';
    case Button = 'button';
    case Unsupported = 'unsupported';
}
