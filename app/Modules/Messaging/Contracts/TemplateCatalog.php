<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Contracts;

use App\Modules\Messaging\Data\NoticeTemplate;
use InvalidArgumentException;

/**
 * The WhatsApp templates Humetria may send: a template goes out only when it is registered and its name is in
 * `whatsapp.templates.enabled` (the ones Meta approved, plus WHATSAPP_TEMPLATES_ENABLED). Otherwise its message goes by mail.
 */
interface TemplateCatalog
{
    public function enabled(string $key): bool;

    /**
     * A notice template with its topic and whether it is mandatory.
     *
     * @throws InvalidArgumentException when the template has no topic (access, invitations) or is not registered
     */
    public function notice(string $key): NoticeTemplate;
}
