<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Data;

/**
 * A message a person wrote to the number. `type` is Meta's (text, button, image, document, audio, video, sticker, location…);
 * `text` is the body, the label of a tapped button or the caption of a file; a file comes as Meta's media id, its mime and name.
 * `isStop` and `isStart` say whether Messaging read it as a STOP or an ALTA. It carries the phone: never logged nor queued.
 */
final readonly class InboundChatMessage
{
    public function __construct(
        public string $providerMessageId,
        public string $phone,
        public string $type,
        public ?string $text,
        public ?string $mediaId,
        public ?string $mime,
        public ?string $fileName,
        public int $timestamp,
        public bool $isStop,
        public bool $isStart,
    ) {}
}
