<?php

declare(strict_types=1);

namespace Database\Seeders\Demo\Stories;

use App\Modules\Onboarding\Actions\FillContract;
use App\Modules\Onboarding\Actions\OpenOnboardingFile;
use App\Modules\Onboarding\Actions\ReviewDocument;
use App\Modules\Onboarding\Actions\UploadOnboardingDocument;
use App\Modules\Onboarding\Data\ContractTerms;
use App\Modules\Onboarding\Enums\RejectionReason;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;
use Database\Seeders\Demo\DemoClock;
use Database\Seeders\Demo\DemoContext;
use Database\Seeders\Demo\DemoRoster;
use Database\Seeders\Demo\DemoStory;
use Illuminate\Http\UploadedFile;
use LogicException;
use SplFileInfo;

/**
 * Ingreso: the file of the operator Reclutamiento just hired from temporary to permanent (RecruitmentStory), half done.
 * RH accepted their ID, CURP, tax certificate and social security number, turned down their proof of address (too old,
 * with its note), has their birth certificate still to review, and the payroll account and the Infonavit notice are not in
 * yet. RH wrote the contract, which the person has not acknowledged.
 */
final readonly class OnboardingStory implements DemoStory
{
    /** An operator of the plant's first shift, the roster's latest hire, outside the door: hired again as permanent. */
    public const string NEWCOMER = 'plant-001';

    /** What happens to each document they hand in, by name: accepted, rejected (with its reason) or waiting for review. */
    private const array HANDED_IN = [
        'Identificación oficial (INE)' => 'accept',
        'CURP' => 'accept',
        'Constancia de situación fiscal' => 'accept',
        'Número de seguridad social (NSS)' => 'accept',
        'Comprobante de domicilio' => 'reject',
        'Acta de nacimiento' => 'review',
    ];

    public function __construct(
        private OpenOnboardingFile $open,
        private UploadOnboardingDocument $upload,
        private ReviewDocument $review,
        private FillContract $fill,
    ) {}

    public function tell(DemoContext $context): void
    {
        $by = $context->hr->id;
        $file = DemoClock::at('-6 days', fn (): ?OnboardingFile => $this->open->handle(DemoRoster::employeeId(self::NEWCOMER), $by))
            ?? throw new LogicException('The newcomer of the demo is not an active person of the company.');

        foreach (OnboardingDocument::query()->where('onboarding_file_id', $file->id)->whereIn('name', array_keys(self::HANDED_IN))->get() as $document) {
            $pdf = $this->pdf($document->name);
            DemoClock::at('-4 days', fn () => $this->upload->handle($document, $pdf, "{$document->name}.pdf"));

            match (self::HANDED_IN[$document->name]) {
                'accept' => DemoClock::at('-3 days', fn (): bool => $this->review->handle($document, null, null, $by)),
                'reject' => DemoClock::at('-3 days', fn (): bool => $this->review->handle($document, RejectionReason::Expired, 'El recibo es de hace cinco meses: suba uno de los últimos tres.', $by)),
                default => null,
            };
        }

        DemoClock::at('-2 days', fn () => $this->fill->handle($file, new ContractTerms(
            contractType: 'indefinite',
            probationDays: 0,
            managementOrSpecialist: false,
            services: 'Opera las líneas de estampado: alimenta la prensa, revisa las piezas contra el plano y registra la producción del turno.',
            schedule: 'Lunes a sábado de 6:00 a 14:00, con media hora para comer.',
            salaryCents: 38_000,
            salaryUnit: 'DAY',
            payDay: 'Cada sábado',
            payPlace: 'Por transferencia a la cuenta de nómina',
        )));
    }

    /** A one-page PDF standing for the scan the person uploaded. */
    private function pdf(string $name): SplFileInfo
    {
        // A temporary file the process removes when it ends: the module keeps its own copy.
        return UploadedFile::fake()->createWithContent("{$name}.pdf", "%PDF-1.4\n% {$name}: documento de la demo\n%%EOF\n");
    }
}
