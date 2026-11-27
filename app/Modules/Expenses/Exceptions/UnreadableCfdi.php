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
        'not_mxn' => 'La factura debe estar en pesos (MXN).',
        'too_large' => 'El archivo pasa de :size.',
        'doctype' => 'El archivo no es un CFDI válido.',
    ];

    /**
     * @param  key-of<self::MESSAGES>  $reason
     */
    public function __construct(public readonly string $reason)
    {
        parent::__construct(str_replace(':size', self::sizeLimit(), self::MESSAGES[$reason]));
    }

    /** The limit of config('expenses.max_xml_kb') as people say it: «1 MB», or «512 KB» when it is not whole megabytes. */
    private static function sizeLimit(): string
    {
        $kb = config()->integer('expenses.max_xml_kb');

        return $kb % 1024 === 0 ? intdiv($kb, 1024).' MB' : "{$kb} KB";
    }
}
