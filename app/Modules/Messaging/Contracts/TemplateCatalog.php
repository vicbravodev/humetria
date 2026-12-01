<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Contracts;

/**
 * The WhatsApp templates Humetria may send: a template goes out only when it is registered and its name is in
 * `whatsapp.templates.enabled` (the ones Meta approved, plus WHATSAPP_TEMPLATES_ENABLED). Otherwise its message goes by mail.
 */
interface TemplateCatalog
{
    public function enabled(string $key): bool;
}
