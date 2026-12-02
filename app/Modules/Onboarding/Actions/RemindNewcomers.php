<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Actions;

use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Jobs\SendDocumentsReminder;
use App\Modules\Onboarding\Jobs\SendFirstDayReminder;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Support\FirstDay;
use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\DemoCompanies;
use App\Support\BusinessDays;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The daily reminders of Ingreso (criterio C-18), for every company that has the module: whoever still owes documents, every 3
 * business days since the file opened (or since the last reminder) and at most twice; whoever starts on the next business day,
 * once. Each file is marked before its reminder is queued, so running it again the same day reminds nobody twice. Days are
 * counted on the company's clock (app.display_timezone). The demo company is left out.
 */
final readonly class RemindNewcomers
{
    /** At most this many reminders of the documents per file. */
    public const int DOCUMENTS_REMINDERS = 2;

    /** Business days between one reminder of the documents and the next. */
    public const int DOCUMENTS_EVERY = 3;

    public function __construct(private Companies $companies, private Newcomers $people, private FirstDay $firstDay, private DemoCompanies $demos) {}

    /**
     * @return int how many reminders were queued
     */
    public function handle(): int
    {
        $done = ['documents' => 0, 'firstDays' => 0];
        $companies = OnboardingFile::query()->withoutGlobalScopes()->where('status', '!=', FileStatus::Cancelled)->distinct()->get(['tenant_id']);

        foreach ($companies as $company) {
            $tenantId = $company->tenant_id;

            if ($this->demos->isDemo($tenantId)) {
                continue;
            }

            try {
                // Each in its own company, as the system.
                Context::scope(function () use ($tenantId, &$done): void {
                    $done = $this->remindIn($tenantId, $done);
                }, ['user_id' => null]);
            } catch (Throwable $failure) {
                // One company's failure never keeps the others from being reminded.
                report($failure);
            }
        }

        Log::info('onboarding.newcomers_reminded', $done);

        return $done['documents'] + $done['firstDays'];
    }

    /**
     * @param  array{documents: int, firstDays: int}  $done
     * @return array{documents: int, firstDays: int}
     */
    private function remindIn(string $tenantId, array $done): array
    {
        if ($this->companies->enter($tenantId)->stopped('onboarding')) {
            return $done;
        }

        $now = CarbonImmutable::now(config()->string('app.display_timezone'));
        $today = $now->toDateString();
        $tomorrow = BusinessDays::add($now, 1)->toDateString();
        // ponytail: reads the first day of every file not yet reminded of it, once a day; narrow it to recent files if it grows.
        $files = OnboardingFile::query()->where('status', '!=', FileStatus::Cancelled)
            ->where(fn ($query) => $query->whereNull('first_day_reminded_at')->orWhereIn('status', FileStatus::OPEN))->get();
        $owing = OnboardingDocument::query()->whereIn('onboarding_file_id', $files->pluck('id'))
            ->whereIn('status', [DocumentStatus::Pending, DocumentStatus::Rejected])->distinct()->pluck('onboarding_file_id')->all();
        $people = $this->people->findMany(array_values(array_unique(array_map(fn (OnboardingFile $file): string => $file->employee_id, $files->all()))));

        foreach ($files as $file) {
            $person = $people[$file->employee_id] ?? null;

            if ($person === null || ! $person->active) {
                continue;
            }

            $last = ($file->documents_reminded_at ?? $file->created_at)->setTimezone($now->getTimezone());

            if ($file->status->open() && in_array($file->id, $owing, true) && $file->documents_reminders < self::DOCUMENTS_REMINDERS
                && BusinessDays::add($last, self::DOCUMENTS_EVERY)->toDateString() <= $today) {
                $file->update(['documents_reminders' => $file->documents_reminders + 1, 'documents_reminded_at' => now()]);
                SendDocumentsReminder::dispatch($tenantId, $file->id);
                $done['documents']++;
            }

            $first = $this->firstDay->of($file->employee_id, $person);

            // A first day on a weekend or a rest day is reminded the business day before it too.
            if ($file->first_day_reminded_at === null && ! $first['move'] && $first['startsOn'] !== null
                && $first['startsOn'] > $today && $first['startsOn'] <= $tomorrow) {
                $file->update(['first_day_reminded_at' => now()]);
                SendFirstDayReminder::dispatch($tenantId, $file->id);
                $done['firstDays']++;
            }
        }

        return $done;
    }
}
