<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Controllers;

use App\Modules\Expenses\Actions\AddProofLine;
use App\Modules\Expenses\Actions\SendReimbursement;
use App\Modules\Expenses\Exceptions\DraftsRefused;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Http\Requests\DraftRefusals;
use App\Modules\Expenses\Http\Requests\SendReimbursementRequest;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Support\CenterAccess;
use App\Modules\Expenses\Support\DraftPages;
use App\Modules\Expenses\Support\PortalPages;
use App\Modules\WorkerAccess\Contracts\WorkerApp;
use Illuminate\Http\JsonResponse;
use LogicException;

/**
 * «Gastos» in the app (contract docs/api/gastos.md), with the rules of the portal's (PortalExpensesController): the app's
 * session says who the person is, and only ever shows, and acts on, what is theirs. What they keep and what they asked for
 * stay theirs to see whatever their center; where it has Gastos off, all of it is frozen (`frozen`).
 */
final readonly class AppExpensesController
{
    public function __construct(private WorkerApp $app) {}

    /**
     * What the person keeps to ask for later, their requests a page at a time, whether they can ask for more, what of their
     * team waits for them, and the limits of what the app sends.
     */
    public function show(PortalPages $pages, CenterAccess $access): JsonResponse
    {
        $employeeId = self::employeeIdOf($this->app);
        $index = $pages->index($employeeId);
        $requests = $index['requests'];
        $canAsk = $access->enabledFor($employeeId);

        return self::json([
            'today' => $index['today'],
            'canAsk' => $canAsk,
            // Gastos off in the person's center: they see what they have, and change nothing (plan §5, P6).
            'frozen' => ! $canAsk,
            'teamPending' => $index['teamPending'],
            'attention' => $index['attention'],
            'pending' => DraftPages::pendingOf($employeeId),
            'requests' => ['data' => array_values($requests->items()), 'page' => $requests->currentPage(), 'lastPage' => $requests->lastPage(), 'total' => $requests->total()],
            'categories' => $index['categories'],
            'projects' => $index['projects'],
            // An object even without caps: by category id.
            'caps' => (object) $index['caps'],
            'noInvoice' => $index['noInvoice'],
            'limits' => [
                'maxLines' => AddProofLine::MOST_LINES,
                'maxPending' => ExpenseDraft::MOST_PENDING,
                'photoKb' => config()->integer('expenses.max_photo_kb'),
                'documentKb' => config()->integer('expenses.max_document_kb'),
                'xmlKb' => config()->integer('expenses.max_xml_kb'),
            ],
        ]);
    }

    /** One request of the person, as the portal shows it; one that is not theirs is a 404. */
    public function request(string $tenant, string $request, PortalPages $pages): JsonResponse
    {
        $page = $pages->request(self::employeeIdOf($this->app), $request);

        return self::json([...$page, 'caps' => (object) $page['caps']]);
    }

    /**
     * Asks to be reimbursed for expenses the person keeps (with a recent proof, RequireAppProof): one request, or why each
     * expense cannot go, all at once and by its id.
     */
    public function store(SendReimbursementRequest $form, SendReimbursement $send): JsonResponse
    {
        try {
            $request = $send->handle($form->sending(self::employeeIdOf($this->app)));
        } catch (DraftsRefused $refused) {
            return DraftRefusals::appDrafts($refused);
        } catch (RequestRefused $refused) {
            return DraftRefusals::app($refused);
        }

        return self::json(['id' => $request->id], 201);
    }

    /** The person of the app's session: every route of «Gastos» in the app takes one (`worker.app`). */
    public static function employeeIdOf(WorkerApp $app): string
    {
        return $app->current()->employeeId ?? throw new LogicException('This route takes no session of the app.');
    }

    /**
     * What the app reads, never kept by whatever stands between.
     *
     * @param  array<string, mixed>  $body
     */
    public static function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store, private');
    }
}
