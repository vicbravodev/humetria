<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Support;

use App\Contracts\PendingWork;
use App\Data\PendingItem;
use App\Models\User;
use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use UnexpectedValueException;

/**
 * What waits in «Ingresos» for whoever reviews documents: each file in review with documents handed in, the one whose
 * oldest document waits longest first. Who it is and the day they start; never what a document holds.
 */
final readonly class OnboardingPendingWork implements PendingWork
{
    public function __construct(private Newcomers $people, private Companies $companies) {}

    public function module(): string
    {
        return 'onboarding';
    }

    public function appliesTo(User $user): bool
    {
        // The row opens the file, which whoever sees onboarding reads: reviewing alone does not reach it.
        return $user->can('view-onboarding') && $user->can('review-onboarding-documents');
    }

    public function count(User $user): int
    {
        if (! $this->appliesTo($user)) {
            return 0;
        }

        return OnboardingFile::query()->where('status', FileStatus::Review)->whereIn('id', $this->uploaded()->select('onboarding_file_id'))->count();
    }

    public function items(User $user, int $limit): array
    {
        if (! $this->appliesTo($user)) {
            return [];
        }

        $waiting = $this->uploaded()->toBase()
            ->whereIn('onboarding_file_id', OnboardingFile::query()->where('status', FileStatus::Review)->select('id'))
            ->selectRaw('onboarding_file_id, count(*) as total, min(uploaded_at) as oldest')
            ->groupBy('onboarding_file_id')->orderBy('oldest')->orderBy('onboarding_file_id')->limit($limit)->get();

        $employees = [];

        foreach (OnboardingFile::query()->whereIn('id', $waiting->pluck('onboarding_file_id'))->get(['id', 'employee_id']) as $file) {
            $employees[$file->id] = $file->employee_id;
        }

        $people = $this->people->findMany(array_values($employees));
        $slug = $this->companies->current()->slug;
        $zone = config()->string('app.display_timezone');
        $items = [];

        foreach ($waiting as $row) {
            $fileId = is_string($row->onboarding_file_id) ? $row->onboarding_file_id : '';
            $total = is_numeric($row->total) ? (int) $row->total : 0;
            $person = $people[$employees[$fileId] ?? ''] ?? null;

            $items[] = new PendingItem(
                'onboarding',
                $total === 1 ? '1 documento por revisar' : "{$total} documentos por revisar",
                $person->name ?? 'Sin nombre',
                $person?->hiredOn === null ? null : 'Ingresa el '.$person->hiredOn->isoFormat('D [de] MMMM [de] YYYY'),
                CarbonImmutable::parse(is_string($row->oldest) ? $row->oldest : throw new UnexpectedValueException('An uploaded document always has its upload time (onboarding_documents_file_check).'))->setTimezone($zone)->toDateString(),
                null,
                route('tenant.onboarding.files.show', [$slug, $fileId], false),
                'Revisar',
            );
        }

        return $items;
    }

    /** @return Builder<OnboardingDocument> */
    private function uploaded(): Builder
    {
        return OnboardingDocument::query()->where('status', DocumentStatus::Uploaded);
    }
}
