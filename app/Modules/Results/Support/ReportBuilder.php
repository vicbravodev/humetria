<?php

declare(strict_types=1);

namespace App\Modules\Results\Support;

use App\Modules\Campaigns\Data\CampaignRecord;
use App\Modules\Instruments\Contracts\Instruments;
use App\Modules\Results\Contracts\ProgramOutlines;
use App\Modules\Results\Contracts\RiskResults;
use App\Modules\Results\Data\ProgramOutline;
use App\Modules\Results\Data\RiskBreakdown;
use App\Modules\Results\Models\ReportDetails;
use App\Modules\Tenancy\Contracts\WorkCenters;

/**
 * The report of a closed NOM-035 evaluation (num. 7.7): the work center (a), objective (b), activities (c), method (d),
 * results (e), conclusions (f), recommendations (g) and who is responsible (h). The platform writes what it knows;
 * HR fills in the rest (ReportDetails). Its results are the center's and its areas', never its questions'.
 */
final readonly class ReportBuilder
{
    private const array NUMERALS = ['nom035.guide-ii' => 'II', 'nom035.guide-iii' => 'III'];

    public function __construct(private ResultsPages $pages, private WorkCenters $workCenters, private Instruments $instruments, private ProgramOutlines $programs, private RiskResults $risk) {}

    /** The evaluation's guide scored by risk level, when it is closed and has one; else it has no report. */
    public static function guideOf(CampaignRecord $campaign): ?string
    {
        return $campaign->closed ? ResultsPages::riskGuide($campaign) : null;
    }

    /**
     * @return array{center: array{legalName: string, rfc: string, name: string, address: string, mainActivity: string}, guide: string, itemCount: int, period: string, issuedOn: string, participation: array{invited: int, answered: int}, method: string, minGroup: int, objective: string, activities: string, conclusions: string|null, recommendations: string|null, responsible: array{name: string, license: string|null}|null, complete: bool, results: array<string, mixed>, areas: array{visible: list<array<string, mixed>>, hidden: int}, intervention: array{state: string, program: ProgramOutline|null}}
     */
    public function build(CampaignRecord $campaign, string $guide): array
    {
        $profile = $this->workCenters->profile($campaign->workCenterId);
        $details = ReportDetails::query()->where('campaign_id', $campaign->id)->first();
        $risk = $this->pages->risk($campaign, $guide, null, withItems: false);

        return [
            'center' => [
                'legalName' => $profile->legalName ?? '',
                'rfc' => $profile->rfc ?? '',
                'name' => $profile->name ?? '',
                'address' => $profile->address ?? '',
                'mainActivity' => $profile->mainActivity ?? '',
            ],
            'guide' => 'Guía '.self::NUMERALS[$guide],
            'itemCount' => count($this->instruments->definition($guide)->itemNumbers()),
            'period' => self::period($campaign),
            // The day it is printed, in the display time zone: the report keeps no copy of it.
            'issuedOn' => ResultsClock::day(now()),
            'participation' => ['invited' => $campaign->invited[$guide] ?? 0, 'answered' => $campaign->answered[$guide] ?? 0],
            'method' => $this->method($campaign, $guide),
            'minGroup' => $campaign->minGroup,
            'objective' => $details->objective ?? self::objective($guide),
            'activities' => $details->activities ?? $profile->mainActivity ?? '',
            'conclusions' => $details?->conclusions,
            'recommendations' => $details?->recommendations,
            'responsible' => $details === null ? null : ['name' => $details->responsible_name, 'license' => $details->responsible_license],
            'complete' => $details !== null,
            'results' => $risk['results'],
            'areas' => $risk['areas'],
            'intervention' => $this->intervention($campaign),
        ];
    }

    /**
     * What incise g says of the Programa de intervención (num. 8.3): the Programa as of today, or why there is none. The
     * report keeps no copy of it, so a change reaches the report at once.
     *
     * @return array{state: string, program: ProgramOutline|null}
     */
    private function intervention(CampaignRecord $campaign): array
    {
        $outline = $this->programs->forCampaign($campaign->id);

        if ($outline !== null) {
            return ['state' => 'program', 'program' => $outline];
        }

        $risk = $this->risk->forCampaign($campaign);

        return ['state' => match (true) {
            $risk->state === RiskBreakdown::BELOW_MINIMUM => 'below_minimum',
            $risk->needingProgram() === [] => 'not_required',
            default => 'missing',
        }, 'program' => null];
    }

    /**
     * What HR edits, starting from what the report says.
     *
     * @param  array<string, mixed>  $report
     * @return array<string, string>
     */
    public static function form(array $report): array
    {
        $responsible = is_array($report['responsible']) ? $report['responsible'] : [];

        return [
            'objective' => self::text($report['objective']),
            'activities' => self::text($report['activities']),
            'conclusions' => self::text($report['conclusions']),
            'recommendations' => self::text($report['recommendations']),
            // Until HR names someone, the one who answers for the Programa.
            'responsible_name' => self::text($responsible['name'] ?? self::programResponsible($report['intervention'])),
            'responsible_license' => self::text($responsible['license'] ?? null),
        ];
    }

    private static function programResponsible(mixed $intervention): ?string
    {
        $program = is_array($intervention) ? ($intervention['program'] ?? null) : null;

        return $program instanceof ProgramOutline ? $program->responsible : null;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function period(CampaignRecord $campaign): string
    {
        return "{$campaign->launchedOn} al {$campaign->closedOn}";
    }

    private static function objective(string $guide): string
    {
        $scope = $guide === 'nom035.guide-iii' ? 'los factores de riesgo psicosocial y evaluar el entorno organizacional' : 'los factores de riesgo psicosocial';

        return "Identificar y analizar {$scope} del centro de trabajo, conforme a la NOM-035-STPS-2018.";
    }

    private function method(CampaignRecord $campaign, string $guide): string
    {
        $numeral = self::NUMERALS[$guide];
        $workers = $campaign->workers ?? 0;
        // Who was really invited, not the head count frozen at launch: later hires count, people who left do not. A sample
        // also invited the replacements drawn for who would not answer (III.2 c): when that total is not the sample, it says so.
        $invited = $campaign->invited[$guide] ?? 0;
        $who = $campaign->sample
            ? "una muestra representativa de {$campaign->sampleSize} de {$workers} personas (III.1), seleccionada al azar y en proporción por género"
                .($invited === $campaign->sampleSize ? '' : "; en total se invitó a {$invited} personas, con los reemplazos (III.2 c) y sin las bajas")
            : "las {$invited} personas del centro";
        $answered = $campaign->answered[$guide] ?? 0;
        $guideOneTarget = $campaign->invited['nom035.guide-i'] ?? 0;
        $guideOne = in_array('nom035.guide-i', $campaign->instruments, true)
            ? ', más la Guía de referencia I a todas las personas'.($guideOneTarget === 0 ? '' : ' (Guía I: '.($campaign->answered['nom035.guide-i'] ?? 0)." de {$guideOneTarget})")
            : '';

        return "Cuestionario de la Guía de referencia {$numeral} de la NOM-035-STPS-2018 (DOF 23/10/2018), aplicado en línea del ".self::period($campaign)."{$guideOne}. Se invitó a {$who}; contestaron {$answered}. "
            ."Cada cuestionario se calificó por sí solo, por categoría, dominio y calificación final ({$numeral}.3), sin promedios. "
            .trans_choice('group-minimum.report', $campaign->minGroup, ['minimum' => $campaign->minGroup]);
    }
}
