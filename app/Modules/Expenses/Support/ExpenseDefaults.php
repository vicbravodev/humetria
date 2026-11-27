<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

/**
 * What a company starts Gastos with (diseño §5.2): the five categories, each with the prefixes of the SAT's product keys
 * (c_ClaveProdServ) that suggest it when a CFDI is read. Task 13 confirms each prefix against the catalog and cites it in
 * docs/normas/gastos/criterios.md.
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
