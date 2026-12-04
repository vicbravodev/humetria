<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Support;

/**
 * What the person reads of each template of the conversations, as Meta holds it (Messaging's TemplateRegistry): the preview on
 * its button and the bubble of a template that went out, which keeps no text of its own.
 */
final readonly class TemplateTexts
{
    private const array BODIES = [
        'demo_followup_v1' => 'Hola {{nombre}}, recibimos tu solicitud de demo de Humetría para {{empresa}}. ¿Cuándo te gustaría agendarla? Elige una opción o escríbenos aquí.',
        'demo_resume_v1' => 'Hola {{nombre}}, queremos retomar tu solicitud de demo de Humetría para {{empresa}}. ¿Todavía te interesa agendarla?',
    ];

    public function of(?string $template, string $name, string $company): ?string
    {
        $body = self::BODIES[$template ?? ''] ?? null;

        return $body === null ? null : str_replace(['{{nombre}}', '{{empresa}}'], [$name, $company], $body);
    }
}
