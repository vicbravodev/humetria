<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Enums;

/**
 * How what was spent of an advance was paid (criterio C-27): with the person's money or the advance, or by the company, with
 * its card (the invoice is to the company) or its wallet (no invoice of each load: the company gets the statement). What the
 * company paid is never owed to the person.
 */
enum PaidWith: string
{
    case Own = 'own';
    case CompanyCard = 'company_card';
    case CompanyWallet = 'company_wallet';

    public function label(): string
    {
        return match ($this) {
            self::Own => 'Su dinero o el anticipo',
            self::CompanyCard => 'Tarjeta de la empresa',
            self::CompanyWallet => 'Monedero de la empresa',
        };
    }

    /** How accounting reads it, in the review and the CSV: the wallet, to reconcile with the statement it gets (C-27). */
    public function forAccounting(): string
    {
        return $this === self::CompanyWallet ? 'Monedero de la empresa: concíliese con el estado de cuenta' : $this->label();
    }
}
