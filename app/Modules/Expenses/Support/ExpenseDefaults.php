<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

/**
 * What a company starts Gastos with (diseño §5.2): the five categories, each with the prefixes of the SAT's product keys
 * (c_ClaveProdServ) that suggest it when a CFDI is read. docs/normas/gastos/criterios.md (C-18) lists them, still to be
 * checked against the SAT's catalog.
 */
final class ExpenseDefaults
{
    /**
     * @return array<string, list<string>> prefixes by name
     */
    public static function starterCategories(): array
    {
        return [
            'Hospedaje' => ['9011'],
            'Alimentos' => ['9010'],
            'Transporte' => ['7811'],
            'Casetas y gasolina' => ['1510', '9512'],
            'Otros' => [],
        ];
    }
}
