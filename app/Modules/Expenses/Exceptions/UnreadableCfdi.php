<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Exceptions;

use RuntimeException;

/** An XML that is not taken as a receipt, with the reason as a stable key and the message the person reads. */
final class UnreadableCfdi extends RuntimeException
{
    private const array MESSAGES = [
        'not_cfdi' => 'El archivo no es un CFDI válido.',
        'not_income' => 'La factura debe ser de ingreso.',
        'no_stamp' => 'La factura no está timbrada.',
        'too_large' => 'El archivo pasa de 1 MB.',
        'doctype' => 'El archivo no es un CFDI válido.',
    ];

    /**
     * @param  key-of<self::MESSAGES>  $reason
     */
    public function __construct(public readonly string $reason)
    {
        parent::__construct(self::MESSAGES[$reason]);
    }
}
