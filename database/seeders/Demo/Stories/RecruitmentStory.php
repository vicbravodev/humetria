<?php

declare(strict_types=1);

namespace Database\Seeders\Demo\Stories;

use App\Modules\Recruitment\Actions\AddCandidateManually;
use App\Modules\Recruitment\Actions\ApproveOffer;
use App\Modules\Recruitment\Actions\CloseVacancy;
use App\Modules\Recruitment\Actions\CreateVacancy;
use App\Modules\Recruitment\Actions\DraftOffer;
use App\Modules\Recruitment\Actions\EnableHiringManager;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\HireApplicant;
use App\Modules\Recruitment\Actions\MoveApplication;
use App\Modules\Recruitment\Actions\OpenVacancy;
use App\Modules\Recruitment\Actions\RecordOfferAnswer;
use App\Modules\Recruitment\Actions\RejectApplications;
use App\Modules\Recruitment\Actions\RequestRequisition;
use App\Modules\Recruitment\Actions\SaveCriteria;
use App\Modules\Recruitment\Actions\SaveInterviewKit;
use App\Modules\Recruitment\Actions\ScheduleInterview;
use App\Modules\Recruitment\Actions\SendOffer;
use App\Modules\Recruitment\Actions\SubmitOfferForApproval;
use App\Modules\Recruitment\Actions\SubmitScorecard;
use App\Modules\Recruitment\Data\InterviewData;
use App\Modules\Recruitment\Data\InterviewSlot;
use App\Modules\Recruitment\Data\ManualApplicantData;
use App\Modules\Recruitment\Data\OfferAnswerData;
use App\Modules\Recruitment\Data\OfferTerms;
use App\Modules\Recruitment\Data\RequisitionData;
use App\Modules\Recruitment\Data\ScorecardData;
use App\Modules\Recruitment\Data\VacancyData;
use App\Modules\Recruitment\Enums\CriterionKind;
use App\Modules\Recruitment\Enums\EmploymentType;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Enums\Recommendation;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\VacancyAudience;
use App\Modules\Recruitment\Enums\WorkMode;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewKit;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\KitQuestion;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\RejectionReason;
use App\Modules\Recruitment\Models\Source;
use App\Modules\Recruitment\Models\Vacancy;
use App\Support\DemoMail;
use Carbon\CarbonImmutable;
use Database\Seeders\Demo\DemoClock;
use Database\Seeders\Demo\DemoContext;
use Database\Seeders\Demo\DemoRoster;
use Database\Seeders\Demo\DemoStory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Reclutamiento: an open vacancy of production operators with someone in every stage before the hire (the one at the offer
 * stage has it sent, waiting for their answer; one now in the assessment was interviewed with the kit of the interview with
 * RH, and RH and the hiring manager each sent their scorecard), a vacancy of drivers closed when its route was cancelled, and a requisition
 * the head of quality asked for, still waiting for RH. Every candidate is fictitious, writes from the demo's domain (their
 * mail never leaves) and has no mobile; no vacancy asks the AI for anything.
 */
final readonly class RecruitmentStory implements DemoStory
{
    /**
     * The open vacancy's candidates: name, the source they came from, the stage they reached (null: still in the first),
     * and whether RH turned them down at it.
     *
     * @var list<array{string, string, StageType|null, bool}>
     */
    private const array OPERATORS = [
        ['Rubén Castañeda Olvera', 'Página de empleos', null, false],
        ['Daniela Ibarra Mendoza', 'Computrabajo', null, false],
        ['Gerardo Villaseñor Pinto', 'OCC Mundial', StageType::Screening, false],
        ['Yesenia Carrillo Bautista', 'Recomendación de empleado', StageType::Screening, false],
        ['Octavio Sandoval Ruelas', 'Indeed', StageType::Screening, true],
        ['Marisol Quintero Aguayo', 'Página de empleos', StageType::Interview, false],
        ['Leonel Barragán Esquivel', 'Recomendación de empleado', StageType::Assessment, false],
        ['Itzel Zamudio Cárdenas', 'Computrabajo', StageType::Assessment, false],
    ];

    /** The candidate interviewed with the kit, now in the assessment. */
    private const string INTERVIEWED = 'Leonel Barragán Esquivel';

    /** @var list<array{string, string}> the closed vacancy's candidates: name and source */
    private const array DRIVERS = [
        ['Fausto Arredondo Lugo', 'OCC Mundial'],
        ['Rosendo Valdivia Treviño', 'Página de empleos'],
    ];

    public function __construct(
        private EnsureRecruitmentDefaults $defaults,
        private EnableHiringManager $enableManager,
        private CreateVacancy $createVacancy,
        private SaveCriteria $saveCriteria,
        private OpenVacancy $openVacancy,
        private AddCandidateManually $addCandidate,
        private MoveApplication $move,
        private RejectApplications $reject,
        private DraftOffer $draftOffer,
        private SubmitOfferForApproval $submitOffer,
        private ApproveOffer $approveOffer,
        private SendOffer $sendOffer,
        private RecordOfferAnswer $recordAnswer,
        private HireApplicant $hire,
        private CloseVacancy $closeVacancy,
        private RequestRequisition $requestRequisition,
        private SaveInterviewKit $saveKit,
        private ScheduleInterview $scheduleInterview,
        private SubmitScorecard $submitScorecard,
    ) {}

    public function tell(DemoContext $context): void
    {
        $by = $context->hr->id;

        DemoClock::at('-45 days', function () use ($by): void {
            $this->defaults->handle();

            foreach (['shift-1-supervisor', 'quality-head'] as $manager) {
                $this->enableManager->handle(DemoRoster::employeeId($manager), $by);
            }
        });

        $this->drivers($context, $by);
        $this->operators($context, $by);

        // The head of quality asks for an inspector of the third shift from their portal; RH has not answered yet.
        DemoClock::at('-2 days', fn () => $this->requestRequisition->handle(new RequisitionData(
            jobTitle: 'Inspector de calidad',
            jobCategory: 'Operativo',
            jobLevel: 'O2',
            workCenterId: $context->center('plant'),
            area: 'Calidad',
            openingsCount: 1,
            reason: 'new',
            replacesEmployeeId: null,
            salaryMinCents: null,
            salaryMaxCents: null,
            salaryUnit: null,
            justification: 'En enero arranca el tercer turno de prensas y no hay quien libere las piezas de la noche.',
        ), DemoRoster::employeeId('quality-head')));
    }

    /** Open three weeks, with candidates who came over those weeks and moved on; the most advanced one has an offer sent. */
    private function operators(DemoContext $context, int $by): void
    {
        $vacancy = DemoClock::at('-24 days', fn (): Vacancy => $this->open($this->vacancy(
            'Operador de producción', 'plant', 'Producción turno 1', 'O1', 2, 38_000, 42_000, DemoRoster::employeeId('shift-1-supervisor'), $context,
            'Opera las líneas de estampado del turno matutino: alimenta la prensa, revisa las piezas contra el plano y registra la producción del turno.',
        ), [
            ['Secundaria terminada', CriterionKind::Required],
            ['Disponibilidad para el turno de 6:00 a 14:00', CriterionKind::Required],
            ['Experiencia en líneas de estampado o ensamble', CriterionKind::Preferred],
        ], $by));
        $stages = PipelineStage::query()->where('vacancy_id', $vacancy->id)->orderBy('position')->get();
        $stage = fn (StageType $type): PipelineStage => $stages->firstOrFail(fn (PipelineStage $stage): bool => $stage->type === $type);
        $turnedDown = [];

        foreach (self::OPERATORS as $index => [$name, $source, $reached, $rejected]) {
            $application = DemoClock::at('-'.(21 - 2 * $index).' days', fn (): Application => $this->candidate($vacancy, $name, $source, $by, $index === 7));

            if ($name === self::INTERVIEWED) {
                $this->interview($vacancy, $stage(StageType::Interview), $application, $by);
            }

            if ($reached !== null) {
                DemoClock::at('-'.(14 - $index).' days', fn () => $this->move->handle($application, $stage($reached), $by));
            }

            if ($rejected) {
                $turnedDown[] = $application->id;
            }
        }

        DemoClock::at('-6 days', fn (): int => $this->reject->handle($vacancy, $turnedDown, $this->reason('Experiencia insuficiente'), $by));
        $this->permanent($vacancy, $stage(StageType::Assessment), $by);

        // The last one passed the assessment: an offer within the range, sent two days ago, open until next week.
        DemoClock::at('-2 days', fn (): Offer => $this->offer(
            Application::query()->where('vacancy_id', $vacancy->id)->whereNull('employee_id')->latest('applied_at')->firstOrFail(), 'initial_training', 16, 9, $by,
        ));
    }

    /**
     * The interview with RH has its kit, tied to the profile, since the vacancy opened. He applied in the morning and was
     * interviewed at noon by RH and the supervisor who asked for the openings; both sent their scorecard that afternoon, and
     * the next day he went on to the assessment.
     */
    private function interview(Vacancy $vacancy, PipelineStage $stage, Application $application, int $by): void
    {
        $criterion = fn (string $text): string => JobCriterion::query()->where('vacancy_id', $vacancy->id)->where('text', $text)->firstOrFail()->id;
        $experience = $criterion('Experiencia en líneas de estampado o ensamble');

        $kit = DemoClock::at('-24 days', fn (): InterviewKit => $this->saveKit->handle($stage, [
            ['id' => null, 'criterionId' => $experience, 'text' => 'Cuénteme de la última línea en la que trabajó: qué pieza salía y qué revisaba usted antes de pasarla.', 'anchors' => null],
            ['id' => null, 'criterionId' => $experience, 'text' => 'A media corrida, una pieza no coincide con el plano. ¿Qué hace?', 'anchors' => null],
            ['id' => null, 'criterionId' => $criterion('Disponibilidad para el turno de 6:00 a 14:00'), 'text' => '¿Cómo llegaría a la planta para entrar a las 6:00, y qué haría el día que no pudiera?', 'anchors' => null],
        ]), 10 * 60);

        $hr = "user:{$by}";
        $manager = 'employee:'.DemoRoster::employeeId('shift-1-supervisor');
        $interview = DemoClock::at('-9 days', function () use ($application, $stage, $hr, $manager, $by): Interview {
            $noon = CarbonImmutable::now(DemoClock::TIMEZONE)->setTime(12, 0);

            return $this->scheduleInterview->handle($application, new InterviewData(
                stageId: $stage->id,
                slot: new InterviewSlot($noon->utc(), $noon->addMinutes(45)->utc(), 'Sala de juntas de la planta', null),
                interviewerKeys: [$hr, $manager],
            ), $by);
        }, 9 * 60 + 30);
        $questions = KitQuestion::query()->where('interview_kit_id', $kit->id)->orderBy('position')->get()->map(fn (KitQuestion $question): string => $question->id)->all();

        foreach ([
            [$hr, [3, 3, 4], Recommendation::Yes, 'Conoce el estampado y revisa contra el plano sin que se lo pidan. Vive a veinte minutos, en la ruta de la planta.', 13 * 60],
            [$manager, [4, 3, 4], Recommendation::StrongYes, 'Ya trabajó en prensas como las nuestras. Detendría la línea ante una pieza mala y avisaría al supervisor.', 13 * 60 + 40],
        ] as [$key, $scores, $recommendation, $notes, $minute]) {
            DemoClock::at('-9 days', fn () => $this->submitScorecard->handle($interview, $key, new ScorecardData(array_combine($questions, $scores), $recommendation, $notes)), $minute);
        }
    }

    /**
     * An operator of the first shift, until now temporary, applies for one of the two permanent openings: she accepts on a
     * signed letter and is hired into the very position she holds (Organization moves her: no new person), which fills the
     * Contratado column. Ingreso then opens her file for the new contract (OnboardingStory).
     */
    private function permanent(Vacancy $vacancy, PipelineStage $assessment, int $by): void
    {
        $person = DemoRoster::person(OnboardingStory::NEWCOMER);
        $application = DemoClock::at('-20 days', fn (): Application => $this->addCandidate->handle($vacancy, new ManualApplicantData(
            name: $person->name,
            email: $person->email,
            mobile: null,
            sourceId: null,
            employeeId: DemoRoster::employeeId($person->key),
            cv: null,
        ), $by));
        DemoClock::at('-16 days', fn () => $this->move->handle($application, $assessment, $by));
        $offer = DemoClock::at('-14 days', fn (): Offer => $this->offer($application, 'indefinite', 7, 5, $by));

        DemoClock::at('-12 days', function () use ($offer, $by): void {
            $letter = UploadedFile::fake()->createWithContent('oferta-firmada.pdf', "%PDF-1.4\n% Carta oferta firmada de la demo\n%%EOF\n");
            $this->recordAnswer->handle($offer, new OfferAnswerData(true, CarbonImmutable::now(DemoClock::TIMEZONE)->startOfDay(), $letter), $by);
        });
        DemoClock::at('-10 days', fn () => $this->hire->handle($application->refresh(), $by));
    }

    /** An offer within the vacancy's range, through approval when the company asks for it, sent to the candidate. */
    private function offer(Application $application, string $contractType, int $startsIn, int $expiresIn, int $by): Offer
    {
        $today = CarbonImmutable::now(DemoClock::TIMEZONE)->startOfDay();
        $offer = $this->draftOffer->handle($application, new OfferTerms(
            salaryCents: 40_000,
            salaryUnit: 'DAY',
            startOn: $today->addDays($startsIn),
            contractType: $contractType,
            probationDays: 0,
            managementOrSpecialist: false,
            conditions: 'Vales de despensa del 10 % del salario y comedor en planta.',
            expiresAt: OfferTerms::endOf($today->addDays($expiresIn)->toDateString()),
        ), $by);

        if ($this->submitOffer->handle($offer, $by) === OfferStatus::PendingApproval) {
            $this->approveOffer->handle($offer, $by);
        }

        $this->sendOffer->handle($offer, $by);

        return $offer;
    }

    /** Open for a month and closed three weeks ago, when the foreign route it was for was cancelled. */
    private function drivers(DemoContext $context, int $by): void
    {
        $vacancy = DemoClock::at('-60 days', fn (): Vacancy => $this->open($this->vacancy(
            'Chofer de reparto foráneo', 'distribution', 'Transporte', 'O2', 1, 42_500, 46_000, null, $context,
            'Entrega pedidos a los clientes del Bajío en camión de 3.5 toneladas, con su bitácora de ruta y la evidencia de cada entrega.',
        ), [
            ['Licencia federal de conducir tipo B vigente', CriterionKind::Required],
        ], $by));
        $applications = [];

        foreach (self::DRIVERS as $index => [$name, $source]) {
            $applications[] = DemoClock::at('-'.(55 - 5 * $index).' days', fn (): Application => $this->candidate($vacancy, $name, $source, $by, false))->id;
        }

        DemoClock::at('-21 days', function () use ($vacancy, $applications, $by): void {
            $this->reject->handle($vacancy, $applications, $this->reason('Vacante cancelada'), $by);
            $this->closeVacancy->handle($vacancy, 'Se canceló la ruta foránea a León', $by);
        });
    }

    private function vacancy(string $title, string $center, string $area, string $level, int $openings, int $min, int $max, ?string $manager, DemoContext $context, string $description): VacancyData
    {
        return new VacancyData(
            title: $title,
            jobCategory: 'Operativo',
            jobLevel: $level,
            workCenterId: $context->center($center),
            area: $area,
            workMode: WorkMode::Onsite,
            employmentType: EmploymentType::FullTime,
            salaryMinCents: $min,
            salaryMaxCents: $max,
            salaryUnit: 'DAY',
            description: $description,
            audience: VacancyAudience::External,
            openingsCount: $openings,
            pipelineTemplateId: null,
            hiringManagerEmployeeId: $manager,
            interviewerIds: ["user:{$context->hr->id}", ...($manager === null ? [] : ["employee:{$manager}"])],
            aiEnabled: false,
            schedule: 'Lunes a sábado de 6:00 a 14:00',
            contractType: 'indefinite',
        );
    }

    /** @param  list<array{string, CriterionKind}>  $criteria */
    private function open(VacancyData $data, array $criteria, int $by): Vacancy
    {
        $vacancy = $this->createVacancy->handle($data, $by);
        $this->saveCriteria->handle($vacancy, array_map(fn (array $criterion): array => ['id' => null, 'text' => $criterion[0], 'kind' => $criterion[1]], $criteria));
        $this->openVacancy->handle($vacancy);

        return $vacancy;
    }

    /** Added by RH from where they came, with their CV when they sent one (a one-page PDF). */
    private function candidate(Vacancy $vacancy, string $name, string $source, int $by, bool $withCv): Application
    {
        $email = Str::slug(implode(' ', array_slice(explode(' ', $name), 0, 2)), '.').'@'.DemoMail::DOMAIN;
        $cv = $withCv ? $this->cv($name) : null;
        $application = $this->addCandidate->handle($vacancy, new ManualApplicantData(
            name: $name,
            email: $email,
            mobile: null,
            sourceId: Source::query()->where('name', $source)->firstOrFail()->id,
            employeeId: null,
            cv: $cv,
        ), $by);

        return $application;
    }

    private function cv(string $name): UploadedFile
    {
        // A temporary file the process removes when it ends: the module keeps its own copy.
        return UploadedFile::fake()->createWithContent('cv.pdf', "%PDF-1.4\n% {$name}: currículum de la demo\n%%EOF\n");
    }

    private function reason(string $name): string
    {
        return RejectionReason::query()->where('name', $name)->firstOrFail()->id;
    }
}
