<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Enums;

/** Why a message cannot go out now; the console shows its label on the disabled button. */
enum SendRefusal: string
{
    case Unavailable = 'unavailable';
    case OptedOut = 'opted_out';
    case Closed = 'closed';
    case TemplatePending = 'template_pending';
    case WindowClosed = 'window_closed';
    case ResumeTooSoon = 'resume_too_soon';
    case ResumeExhausted = 'resume_exhausted';

    public function label(): string
    {
        return match ($this) {
            self::Unavailable => 'WhatsApp está en pausa: por ahora no sale ningún mensaje.',
            self::OptedOut => 'Esta persona pidió no recibir mensajes de WhatsApp.',
            self::Closed => 'La persona pidió que dejemos de escribirle: la conversación está cerrada.',
            self::TemplatePending => 'Meta está revisando la plantilla: podrás enviarla cuando la apruebe.',
            self::WindowClosed => 'Pasaron 24 h desde su último mensaje: solo puedes retomar con una plantilla.',
            self::ResumeTooSoon => 'Aún no puedes retomar: se retoma 72 h después de la última plantilla y cuando ya no puedes contestar con texto.',
            self::ResumeExhausted => 'Ya retomaste dos veces sin respuesta: espera a que la persona te escriba.',
        };
    }
}
