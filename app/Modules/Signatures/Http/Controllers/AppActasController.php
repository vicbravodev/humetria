<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Http\Controllers;

use App\Modules\Signatures\Http\Requests\AppActasRequest;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\ActaPrint;
use App\Modules\Signatures\Support\DocumentKinds;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\WorkerAccess\Contracts\WorkerApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use LogicException;

/**
 * «Mis firmas» in the app (contract docs/api/firmas.md §2): the actas the person of the session signed, of every module and by
 * any means, newest first, and each one's printed sheet, which the phone turns into a PDF. Only the person's own: anybody
 * else's is a 404, as in the portal (PortalSignController::print).
 */
final readonly class AppActasController
{
    private const int PER_PAGE = 20;

    public function __construct(private WorkerApp $app) {}

    public function index(AppActasRequest $request): JsonResponse
    {
        $page = $request->page();
        // One more than a page says whether another follows, without counting them all.
        $actas = Signature::query()->where('signer_employee_id', $this->employeeId())
            ->orderByDesc('signed_at')->orderByDesc('id')
            ->offset(($page - 1) * self::PER_PAGE)->limit(self::PER_PAGE + 1)
            ->get(['id', 'kind', 'title', 'method', 'stroke_sha256', 'verification_code', 'signed_at']);

        return self::json([
            'actas' => $actas->take(self::PER_PAGE)->map(fn (Signature $acta): array => [
                'id' => $acta->id,
                'kind' => $acta->kind,
                'kindLabel' => DocumentKinds::label($acta->kind),
                'title' => $acta->title,
                'folio' => SignatureFolio::of($acta),
                'signedAt' => $acta->signed_at->toIso8601ZuluString(),
                'method' => $acta->method->value,
                'traced' => $acta->stroke_sha256 !== null,
                'verificationCode' => $acta->verification_code,
            ])->values()->all(),
            'nextPage' => $actas->count() > self::PER_PAGE ? $page + 1 : null,
        ]);
    }

    /** The person's own acta, printed as in the portal (audited, with no user). */
    public function print(string $tenant, string $acta, ActaPrint $print): Response
    {
        $found = Signature::query()->where('signer_employee_id', $this->employeeId())->find($acta) ?? abort(404);

        return response($print->view($found, null)->render())->header('Cache-Control', 'no-store, private');
    }

    private function employeeId(): string
    {
        return $this->app->current()->employeeId ?? throw new LogicException('This route takes no session of the app.');
    }

    /** @param  array<string, mixed>  $body */
    private static function json(array $body): JsonResponse
    {
        return response()->json($body)->header('Cache-Control', 'no-store, private');
    }
}
