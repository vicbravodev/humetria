<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Support;

use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Organization\Data\NewcomerEntry;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What «Ingresos» and «Expediente» send to the browser. The list: the files of a tab, the newest first, 25 at a time,
 * searched by the person's name, each with who (name, job and center, from Organization's Newcomers), when they start, how many required
 * documents are accepted and what comes next; in a fixed number of queries whatever the page holds. The file: the same
 * header and each document with its state, the name of the file handed in and RH's reason when it was rejected. Never what
 * a document holds nor where it is kept: it opens through its own audited address.
 */
final readonly class FilePages
{
    private const int PER_PAGE = 25;

    /** How many names «Lo que sigue» spells out before «y N más». */
    private const int NAMED = 3;

    /** «Todos» is every file but the cancelled ones, which wait behind their own tab. */
    public const array TABS = ['review', 'collecting', 'complete', 'cancelled', 'all'];

    public function __construct(private Newcomers $people, private WorkCenters $centers, private FirstDay $firstDay) {}

    /**
     * @return array<string, mixed>
     */
    public function index(string $tab, string $search): array
    {
        $tab = in_array($tab, self::TABS, true) ? $tab : 'all';
        $page = OnboardingFile::query()
            ->when($tab === 'all', fn (Builder $query) => $query->where('status', '<>', FileStatus::Cancelled), fn (Builder $query) => $query->where('status', $tab))
            ->when($search !== '', fn (Builder $query) => $query->whereIn('employee_id', $this->people->matchingIds($search)))
            ->orderByDesc('created_at')->orderBy('id')
            ->paginate(self::PER_PAGE, ['id', 'employee_id', 'status', 'created_at'])->withQueryString();
        $files = array_values($page->items());
        $people = $this->people($files);
        $documents = OnboardingDocument::query()->whereIn('onboarding_file_id', array_map(fn (OnboardingFile $file): string => $file->id, $files))
            ->orderBy('position')->orderBy('id')->get(['onboarding_file_id', 'name', 'required', 'status'])->groupBy('onboarding_file_id');

        return [
            'tab' => $tab,
            'filters' => ['q' => $search],
            'counts' => $this->counts(),
            'toReview' => OnboardingDocument::query()->where('status', DocumentStatus::Uploaded)->count(),
            'files' => $page->through(fn (OnboardingFile $file): array => [
                'id' => $file->id,
                ...$this->header($file, $people, $documents->get($file->id) ?? new Collection),
                'next' => self::next($documents->get($file->id) ?? new Collection),
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function show(OnboardingFile $file): array
    {
        $documents = OnboardingDocument::query()->where('onboarding_file_id', $file->id)->orderBy('position')->orderBy('id')
            ->get(['id', 'name', 'required', 'status', 'original_name', 'mime', 'uploaded_at', 'rejection_reason', 'rejection_note']);

        return [
            // Dated by the contract: the first day of the accepted offer, which the list (one query for every row) does not read.
            'file' => ['id' => $file->id, ...$this->header($file, $this->people([$file]), $documents), ...$this->firstDay->of($file->employee_id, $this->people->find($file->employee_id))],
            'documents' => $documents->map(fn (OnboardingDocument $document): array => [
                'id' => $document->id,
                'name' => $document->name,
                'required' => $document->required,
                'status' => $document->status->value,
                'fileName' => $document->original_name,
                'preview' => self::preview($document->mime),
                'uploadedAt' => $document->uploaded_at?->toIso8601String(),
                'rejection' => $document->rejection_reason === null ? null : ['reason' => $document->rejection_reason->label(), 'note' => $document->rejection_note],
            ])->values()->all(),
            // Only whether the person said the gender of their CURP is wrong: RH corrects it with them. Never the gender.
            'genderDisputed' => EmploymentContract::query()->where('onboarding_file_id', $file->id)->where('gender_confirmed', false)->exists(),
        ];
    }

    /** How the panel can show what was handed in: by the type it was kept with, never by its name. Null: only downloaded. */
    private static function preview(?string $mime): ?string
    {
        return match ($mime) {
            'image/jpeg', 'image/png' => 'image',
            'application/pdf' => 'pdf',
            default => null,
        };
    }

    /**
     * How many files there are in each tab.
     *
     * @return array<string, int>
     */
    private function counts(): array
    {
        $byStatus = OnboardingFile::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $counts = [];

        foreach (FileStatus::cases() as $status) {
            $total = $byStatus[$status->value] ?? 0;
            $counts[$status->value] = is_int($total) ? $total : 0;
        }

        return [...$counts, 'all' => array_sum($counts) - $counts[FileStatus::Cancelled->value]];
    }

    /**
     * The person of each file, by employee id, with the name of their center: two queries whatever their number.
     *
     * @param  list<OnboardingFile>  $files
     * @return array<string, array{name: string, jobTitle: string, center: string|null, startsOn: string|null}>
     */
    private function people(array $files): array
    {
        $entries = $this->people->findMany(array_values(array_unique(array_map(fn (OnboardingFile $file): string => $file->employee_id, $files))));
        $centers = [];

        foreach ($entries === [] ? [] : $this->centers->all() as $center) {
            $centers[$center->id] = $center;
        }

        return array_map(fn (NewcomerEntry $entry): array => [
            'name' => $entry->name ?? 'Sin nombre',
            'jobTitle' => $entry->jobTitle ?? '',
            'center' => $entry->workCenterId === null ? null : ($centers[$entry->workCenterId] ?? null)?->name,
            'startsOn' => $entry->hiredOn?->toDateString(),
        ], $entries);
    }

    /**
     * Who, when they start and how far the file is: the required documents accepted of all the required ones, and how many
     * wait for review.
     *
     * @param  array<string, array{name: string, jobTitle: string, center: string|null, startsOn: string|null}>  $people
     * @param  Collection<int, OnboardingDocument>  $documents
     * @return array<string, mixed>
     */
    private function header(OnboardingFile $file, array $people, Collection $documents): array
    {
        $person = $people[$file->employee_id] ?? ['name' => 'Persona dada de baja', 'jobTitle' => '', 'center' => null, 'startsOn' => null];

        return [
            'person' => ['name' => $person['name'], 'jobTitle' => $person['jobTitle'], 'center' => $person['center']],
            'startsOn' => $person['startsOn'],
            'status' => $file->status->value,
            'progress' => self::progress($documents),
        ];
    }

    /**
     * @param  Collection<int, OnboardingDocument>  $documents
     * @return array{done: int, total: int, toReview: int}
     */
    private static function progress(Collection $documents): array
    {
        $required = $documents->where('required', true);

        return [
            'done' => $required->where('status', DocumentStatus::Accepted)->count(),
            'total' => $required->count(),
            'toReview' => $documents->where('status', DocumentStatus::Uploaded)->count(),
        ];
    }

    /**
     * «Lo que sigue» of a file: what waits for RH's review first, then what was sent back, then the required documents the
     * person still owes; nothing once every required one is accepted.
     *
     * @param  Collection<int, OnboardingDocument>  $documents
     * @return array{kind: string, documents: list<string>, more: int}
     */
    private static function next(Collection $documents): array
    {
        $required = $documents->where('required', true);
        [$kind, $named] = match (true) {
            $documents->contains('status', DocumentStatus::Uploaded) => ['review', $documents->where('status', DocumentStatus::Uploaded)],
            $documents->contains('status', DocumentStatus::Rejected) => ['rejected', $documents->where('status', DocumentStatus::Rejected)],
            $required->contains('status', DocumentStatus::Pending) => ['missing', $required->where('status', DocumentStatus::Pending)],
            default => ['none', new Collection],
        };
        $names = $named->map(fn (OnboardingDocument $document): string => $document->name)->values()->all();

        return ['kind' => $kind, 'documents' => array_slice($names, 0, self::NAMED), 'more' => max(0, count($names) - self::NAMED)];
    }
}
