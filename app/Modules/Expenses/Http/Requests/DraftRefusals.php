<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use App\Modules\Expenses\Actions\AddProofLine;
use App\Modules\Expenses\Exceptions\DraftsRefused;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Exceptions\UnreadableCfdi;
use App\Modules\Expenses\Models\ExpenseDraft;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;

/**
 * What cannot be done with an expense kept to ask for later («Por enviar», plan §6), as "usted", on the field it is about:
 * the same words in the app and in the portal. The app reads it by field (`{"code":"expense_refused","fields":{…}}`, the
 * contract of docs/api/gastos.md); with Gastos off in the person's center, by its own code (`center_disabled`), so the app
 * keeps what waits on the phone until it is on again (§6b).
 */
final class DraftRefusals
{
    /** Gastos off in the person's center: what they keep stays as it is (plan §5, P6). */
    public const string FROZEN = 'Gastos está apagado en su centro. Sus gastos se guardan sin cambios hasta que lo vuelvan a prender.';

    /** Why, as "usted": the field it is said on and the words. */
    private const array REFUSALS = [
        'spent_on_missing' => ['spent_on', 'Escriba el día del gasto.'],
        'spent_on_future' => ['spent_on', 'El día del gasto no puede ser después de hoy.'],
        'amount_not_positive' => ['amount', 'Escriba un monto mayor a cero, en pesos, como 1500.50.'],
        'invoice_short' => ['amount', 'El monto de este gasto pasa del total de la factura.'],
        'category_missing' => ['category_id', 'No encontramos la categoría en la factura. Elíjala.'],
        'category_unavailable' => ['category_id', 'Esa categoría ya no está disponible. Elija otra.'],
        'invoice_other_company' => ['invoice', 'La factura no está a nombre de la empresa.'],
        'invoice_used' => ['invoice', 'Esta factura ya se presentó en otro gasto.'],
        'invoice_pending' => ['invoice', 'Esta factura ya está en sus gastos por enviar.'],
        'invoice_held' => ['invoice', 'Esta factura ya está en los gastos por enviar de otra persona. Si es un error, pida a contabilidad que la busque por su folio o UUID.'],
        'receipt_used' => ['receipt', 'Este comprobante ya está en otro gasto.'],
        'receipt_unreadable' => ['receipt', 'El comprobante debe ser una foto JPG o PNG, o un PDF.'],
        'too_many_drafts' => ['request', 'Ya tiene '.ExpenseDraft::MOST_PENDING.' gastos por enviar. Pida el reembolso de algunos o borre los que ya no apliquen.'],
        'receipt_missing' => ['receipt', 'Este gasto aún no tiene comprobante. Agréguelo para pedirlo.'],
        'overrun_reason_missing' => ['overrun_reason', 'Este gasto pasa de lo que permite su política. Cuéntenos por qué se pasó.'],
        'no_lines' => ['pending_ids', 'Elija al menos un gasto para pedir su reembolso.'],
        'too_many_lines' => ['pending_ids', 'Una solicitud lleva a lo más '.AddProofLine::MOST_LINES.' gastos.'],
        'draft_gone' => ['pending_ids', 'Uno de los gastos ya no está en sus gastos por enviar. Recargue la lista.'],
        'project_unavailable' => ['project_id', 'Ese proyecto ya no está disponible. Elija otro.'],
        'not_cancellable' => ['request', 'Esta solicitud ya no se puede cancelar.'],
        'line_closed' => ['request', 'Esta solicitud ya no admite cambios.'],
        'line_estimate' => ['request', 'Esta solicitud ya no admite cambios.'],
        'last_line' => ['request', 'Es el único gasto. Si ya no aplica, cancele la solicitud.'],
    ];

    /**
     * The field a refusal is said on, and its words; one that has words of its own (an XML that is not an invoice) says them.
     *
     * @return array{string, string}
     */
    public static function of(RequestRefused $refused): array
    {
        return match ($refused->reason) {
            'receipt_too_large' => ['receipt', PortalExpenseRequest::tooLarge()],
            'invoice_too_large' => ['invoice', (new UnreadableCfdi('too_large'))->getMessage()],
            'invoice_unreadable' => ['invoice', $refused->getPrevious()?->getMessage() ?? ''],
            default => self::REFUSALS[$refused->reason] ?? ['request', 'No fue posible guardar su gasto. Avise a Recursos Humanos.'],
        };
    }

    /**A refusal as the app reads it: by field, or as frozen. */
    public static function app(RequestRefused $refused): JsonResponse
    {
        if ($refused->reason === 'center_disabled') {
            return self::json(['code' => 'center_disabled', 'fields' => ['request' => self::FROZEN]]);
        }

        [$field, $message] = self::of($refused);

        return self::fields([$field => $message]);
    }

    /**
     * A refusal of moving an expense to an advance: what is of the advance (it no longer takes expenses, or is full) on the
     * advance; the rest as when it is kept.
     */
    public static function appMove(RequestRefused $refused): JsonResponse
    {
        return match ($refused->reason) {
            'line_closed' => self::fields(['request_id' => 'Este anticipo ya no admite gastos: ya se envió a revisión.']),
            'too_many_lines' => self::fields(['request_id' => 'Una comprobación lleva a lo más '.AddProofLine::MOST_LINES.' gastos.']),
            default => self::app($refused),
        };
    }

    /** Each expense that cannot be sent, all at once, by its id: `pending.{id}.{field}` (plan §6). */
    public static function appDrafts(DraftsRefused $refused): JsonResponse
    {
        $fields = [];

        foreach ($refused->refusals as $refusal) {
            [$field, $message] = self::of(new RequestRefused($refusal['reason']));
            $fields["pending.{$refusal['id']}.{$field}"] = $message;
        }

        return self::fields($fields);
    }

    /**
     * What a form of the app sends wrong goes back by field (the first of what is wrong with each), not as the API's bare
     * `invalid_request`.
     */
    public static function invalid(Validator $validator): HttpResponseException
    {
        $errors = $validator->errors();
        $fields = [];

        foreach ($errors->keys() as $field) {
            $fields[$field] = $errors->first($field);
        }

        return new HttpResponseException(self::fields($fields));
    }

    /** @param  array<string, string>  $fields */
    private static function fields(array $fields): JsonResponse
    {
        return self::json(['code' => 'expense_refused', 'fields' => $fields]);
    }

    /** @param  array<string, mixed>  $body */
    private static function json(array $body): JsonResponse
    {
        return response()->json($body, 422)->header('Cache-Control', 'no-store, private');
    }
}
