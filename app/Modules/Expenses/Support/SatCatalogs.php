<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

/**
 * The names the SAT gives the codes of a CFDI that accounting reads (catálogos del Anexo 20, catCFDI 4.0 del 20-11-2026):
 * c_FormaPago whole, c_MetodoPago, and the uses of c_UsoCFDI a company sees. A code it does not know is shown alone.
 */
final class SatCatalogs
{
    private const array PAYMENT_FORMS = [
        '01' => 'Efectivo', '02' => 'Cheque nominativo', '03' => 'Transferencia electrónica', '04' => 'Tarjeta de crédito', // @pest-mutate-ignore: RemoveArrayItem
        '05' => 'Monedero electrónico', '06' => 'Dinero electrónico', '08' => 'Vales de despensa', '12' => 'Dación en pago', // @pest-mutate-ignore: RemoveArrayItem
        '13' => 'Pago por subrogación', '14' => 'Pago por consignación', '15' => 'Condonación', '17' => 'Compensación', // @pest-mutate-ignore: RemoveArrayItem
        '23' => 'Novación', '24' => 'Confusión', '25' => 'Remisión de deuda', '26' => 'Prescripción o caducidad', // @pest-mutate-ignore: RemoveArrayItem
        '27' => 'A satisfacción del acreedor', '28' => 'Tarjeta de débito', '29' => 'Tarjeta de servicios', // @pest-mutate-ignore: RemoveArrayItem
        '30' => 'Aplicación de anticipos', '31' => 'Intermediario pagos', '99' => 'Por definir', // @pest-mutate-ignore: RemoveArrayItem
    ];

    private const array PAYMENT_METHODS = ['PUE' => 'Pago en una sola exhibición', 'PPD' => 'Pago en parcialidades o diferido']; // @pest-mutate-ignore: RemoveArrayItem

    private const array USES = [
        'G01' => 'Adquisición de mercancías', 'G02' => 'Devoluciones, descuentos o bonificaciones', 'G03' => 'Gastos en general', // @pest-mutate-ignore: RemoveArrayItem
        'I06' => 'Comunicaciones telefónicas', 'I08' => 'Otra maquinaria y equipo', 'S01' => 'Sin efectos fiscales', // @pest-mutate-ignore: RemoveArrayItem
    ];

    /** «04 · Tarjeta de crédito»; the code alone when the catalog does not name it; null without one. */
    public static function paymentForm(?string $code): ?string
    {
        return self::named($code, self::PAYMENT_FORMS);
    }

    public static function paymentMethod(?string $code): ?string
    {
        return self::named($code, self::PAYMENT_METHODS);
    }

    public static function use(?string $code): ?string
    {
        return self::named($code, self::USES);
    }

    /** @param  array<int|string, string>  $names  PHP keys «12» as the integer 12, and finds it by «12» all the same */
    private static function named(?string $code, array $names): ?string
    {
        return $code === null ? null : (isset($names[$code]) ? "{$code} · {$names[$code]}" : $code);
    }
}
