<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Recruitment\Enums\VacancyAudience;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\JobIndex;
use App\Modules\Recruitment\Support\PublicVacancies;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\DemoCompanies;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tells Google for Jobs that the page of a public vacancy is out (URL_UPDATED) or gone (URL_DELETED), after the change is
 * saved. A refusal is logged and tried again later; RH never waits on Google nor sees its errors.
 */
final class NotifyJobIndex implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /** @param  'URL_UPDATED'|'URL_DELETED'  $type */
    public function __construct(public readonly string $url, public readonly string $type) {}

    /**
     * After a vacancy opens (published) or stops taking applications (removed). One only for the company's own people, or a
     * draft never published, has no public page to tell about; one of the demo company is a fictitious job, never told.
     */
    public static function for(Vacancy $vacancy, bool $published): void
    {
        if ($vacancy->audience === VacancyAudience::Internal || $vacancy->published_at === null || resolve(DemoCompanies::class)->isDemo($vacancy->tenant_id)) {
            return;
        }

        dispatch(new self(PublicVacancies::url(resolve(Companies::class)->current(), $vacancy), $published ? 'URL_UPDATED' : 'URL_DELETED'));
    }

    public function handle(JobIndex $index): void
    {
        try {
            $this->type === 'URL_UPDATED' ? $index->published($this->url) : $index->removed($this->url);
        } catch (Throwable $exception) {
            Log::warning('recruitment.job_index_failed', ['type' => $this->type, 'status' => $exception instanceof RequestException ? $exception->response->status() : null]);
            $this->release($this->backoff[$this->attempts() - 1] ?? 300);
        }
    }
}
