<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

/**
 * The figures and keys of the law behind the notices to accounting (investigación §4 and §5.b; docs/normas/gastos/criterios.md,
 * C-24 and C-25), each with its source. They only inform: none blocks nor changes a policy.
 */
final class TaxLaw
{
    /** Above this paid in cash an expense is not deductible: LISR, art. 27, fr. III (DOF 01-04-2024). */
    public const int CASH_LIMIT_CENTS = 2_000_00; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** Fuel paid in cash is not deductible at any amount: LISR, art. 27, fr. III, párr. segundo. Keys of c_ClaveProdServ (Anexo 20, Apéndice 11). */
    public const array FUEL_KEYS = ['15101514', '15101515', '15101505']; // @pest-mutate-ignore: RemoveArrayItem

    /** A fuel's CFDI carries the permit of the energy commission, «PL/…» for a service station: CFF, art. 29-A, fr. V, inciso f; Anexo 20, Apéndice 11. */
    public const string FUEL_PERMIT_PREFIX = 'PL/';

    /** The IVA of 8 % of the border region holds until this day: decreto DOF 31-12-2025 (artículos Primero y Segundo). */
    public const string BORDER_VAT_UNTIL = '2026-12-31';

    /** Lodging, as the starter category Hospedaje knows it (C-18): hotels (901115) and hotel rooms (901118). */
    public const array LODGING_PREFIXES = ['901115', '901118']; // @pest-mutate-ignore: RemoveArrayItem

    /** Restaurants, c_ClaveProdServ 901015: only 8.5 % deductible outside travel expenses, and paid by card: LISR, art. 28, fr. XX. */
    public const string RESTAURANT_PREFIX = '901015';

    /** Food (restaurants and food services, 9010, as the starter category Alimentos, C-18): up to $750.00 a day for each person in Mexico, LISR, art. 28, fr. V. */
    public const string FOOD_PREFIX = '9010';

    public const int FOOD_DAILY_CENTS = 750_00; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** Renting a car (c_ClaveProdServ 78111808, «Alquiler de vehículos»): up to $850.00 a day, LISR, art. 28, fr. V. */
    public const string CAR_RENTAL_PREFIX = '78111808';

    public const int CAR_RENTAL_DAILY_CENTS = 850_00; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** The forms of payment of a card of the company: credit (04) and debit (28), c_FormaPago (catCFDI); C-27. */
    public const array CARD_PAYMENT_FORMS = ['04', '28']; // @pest-mutate-ignore: RemoveArrayItem

    /** The RESICO, c_RegimenFiscal 626: a company withholds 1.25 % of ISR, LISR, art. 113-J. */
    public const string RESICO = '626';

    /** «Gastos en general», the use expected of travel expenses (c_UsoCFDI); S01 is «Sin efectos fiscales». */
    public const string GENERAL_USE = 'G03';

    public const string NO_TAX_EFFECT_USE = 'S01';
}
