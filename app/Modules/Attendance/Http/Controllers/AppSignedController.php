<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Http\Requests\AppPageRequest;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\MarkReview;
use App\Modules\WorkerAccess\Contracts\WorkerApp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use LogicException;

/**
 * «Mis firmas» in the app (contract docs/api/firmas.md §4): what the person of the session signed of their attendance. The
 * marks they signed with a key (their phone or a passkey) or without a connection, newest first, at the clock of where each was
 * taken, and whether RH reviewed one made without a connection; and the corrections they asked for, with where each stands.
 * Never where a mark was taken, nor RH's words.
 */
final readonly class AppSignedController
{
    private const int PER_PAGE = 30;

    public function __construct(private WorkerApp $app) {}

    public function marks(AppPageRequest $request): JsonResponse
    {
        $page = $request->page();
        [$marks, $next] = self::page(
            AttendanceMark::query()->where('employee_id', $this->employeeId())->whereNotNull('marked_at')
                ->where(fn (Builder $signed) => $signed->whereNotNull('credential_id')->orWhereIn('method', [MarkMethod::OfflineQr, MarkMethod::OfflineDeclared]))
                ->orderByDesc('marked_at')->orderByDesc('id'),
            $page,
            ['id', 'type', 'marked_at', 'method', 'timezone'],
        );
        $reviews = MarkReview::query()->whereIn('mark_id', array_map(fn (AttendanceMark $mark): string => $mark->id, $marks))
            ->orderBy('seq')->get(['mark_id', 'decision'])
            // The latest review of each mark stands.
            ->mapWithKeys(fn (MarkReview $review): array => [$review->mark_id => $review->decision])->all();

        return self::json([
            'marks' => array_map(function (AttendanceMark $mark) use ($reviews): array {
                $at = $mark->marked_at ?? throw new LogicException("Mark [{$mark->id}] has no time.");
                $local = $at->setTimezone($mark->timezone);

                return [
                    'id' => $mark->id,
                    'type' => $mark->type->value,
                    'day' => $local->toDateString(),
                    'time' => $local->format('H:i'),
                    'at' => $at->toIso8601ZuluString(),
                    'method' => $mark->method->value,
                    'review' => ($reviews[$mark->id] ?? null)?->value,
                ];
            }, $marks),
            'nextPage' => $next,
        ]);
    }

    public function corrections(AppPageRequest $request): JsonResponse
    {
        $page = $request->page();
        [$corrections, $next] = self::page(
            CorrectionRequest::query()->where('employee_id', $this->employeeId())->orderByDesc('created_at')->orderByDesc('id'),
            $page,
            ['id', 'type', 'day', 'proposed_at', 'status', 'created_at'],
        );

        return self::json([
            'corrections' => array_map(fn (CorrectionRequest $correction): array => [
                'id' => $correction->id,
                'type' => $correction->type->value,
                'day' => $correction->dayDate(),
                'status' => $correction->status->value,
                'requestedAt' => $correction->created_at->toIso8601ZuluString(),
            ], $corrections),
            'nextPage' => $next,
        ]);
    }

    /**
     * The rows of a page and the page that follows, if any: one more than a page says so without counting them all.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @return array{list<TModel>, int|null}
     */
    private static function page(Builder $query, int $page, array $columns): array
    {
        $rows = array_values($query->offset(($page - 1) * self::PER_PAGE)->limit(self::PER_PAGE + 1)->get($columns)->all());

        return [array_slice($rows, 0, self::PER_PAGE), count($rows) > self::PER_PAGE ? $page + 1 : null];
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
