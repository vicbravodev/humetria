<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Compensation\Contracts\GradeSalaries;
use App\Modules\Organization\Contracts\JobGrades;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\VacancyAudience;
use App\Modules\Recruitment\Models\InterviewKit;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\KitQuestion;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\PipelineTemplate;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Data\CompanySummary;
use Carbon\CarbonImmutable;
use RuntimeException;
use ZipArchive;

/**
 * The evidence of the recruitment requirement of the NMX-R-025 (design §6.10, R26) for a period: a ZIP with each ad
 * published in it with its date of publication (`anuncios/`, its text as it stands when downloaded, since an open vacancy
 * may be edited and no copy of each version is kept, with what «Analizar vacante» flagged), the fixed statement
 * (`declaracion.txt`), the catalog of grades with the tabulator when the company has Compensación (`puestos.csv`), the
 * interview kits of those vacancies (`kits/`) and how the company recruits (`procedimiento.md`). Nothing of any candidate.
 * Evidence for the company to review: no text promises it passes the norm.
 */
final readonly class EvidencePack
{
    private const array STAGE_TYPES = [
        'applied' => 'Postulación', 'screening' => 'Filtro', 'interview' => 'Entrevista', 'assessment' => 'Evaluación', 'offer' => 'Oferta', 'hired' => 'Contratación', // @pest-mutate-ignore: RemoveArrayItem
    ];

    public function __construct(
        private Companies $companies,
        private CompanyModules $modules,
        private JobGrades $grades,
        private GradeSalaries $salaries,
        private JobAd $ads,
    ) {}

    /**
     * The ZIP's bytes for the days from and to (the company's clock) and how many ads it carries. Built in a temporary
     * file the system removes when it is closed (ZipArchive only writes paths), as the candidate's archive is.
     *
     * @return array{bytes: string, vacancies: int}
     */
    public function build(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $company = $this->companies->current();
        $vacancies = array_values(Vacancy::query()->whereBetween('published_at', [$from->utc(), $to->utc()])->orderBy('published_at')->orderBy('id')->get()->all());
        $handle = tmpfile() ?: throw new RuntimeException('No temporary file for the evidence.');

        try {
            $path = stream_get_meta_data($handle)['uri'] ?? throw new RuntimeException('The temporary file has no path.');
            $zip = new ZipArchive;

            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('The evidence could not be opened.');
            }

            foreach ($vacancies as $vacancy) {
                $zip->addFromString('anuncios/'.self::day($vacancy->published_at)->toDateString()."-{$vacancy->slug}.html", $this->ad($vacancy));
            }

            foreach ($this->kits($vacancies) as $name => $text) {
                $zip->addFromString($name, $text);
            }

            $zip->addFromString('declaracion.txt', PublicVacancies::statement()."\n");
            $zip->addFromString('puestos.csv', $this->grades($company));
            $zip->addFromString('procedimiento.md', $this->procedure($company, $from, $to, count($vacancies)));
            $zip->close();

            return ['bytes' => file_get_contents($path) ?: throw new RuntimeException('The evidence could not be read.'), 'vacancies' => count($vacancies)];
        } finally {
            fclose($handle);
        }
    }

    /**
     * The ad as «Copiar anuncio» gives it today (its text when downloaded, not a copy of what went out), every field
     * escaped, with its date of publication and the last analysis. An ad for the company's own people has no public page:
     * it goes without the link to apply.
     */
    private function ad(Vacancy $vacancy): string
    {
        $html = fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $findings = $vacancy->ai_analysis['findings'] ?? [];
        $review = $findings === [] ? '' : "<h2>Revisión del anuncio con IA</h2>\n<ul>\n".implode('', array_map(
            fn (array $finding): string => '<li>'.($finding['phrase'] === null ? '' : '<strong>«'.$html($finding['phrase']).'»</strong>: ').$html($finding['message'])."</li>\n",
            $findings,
        ))."</ul>\n";

        return "<!doctype html>\n<html lang=\"es-MX\">\n<head><meta charset=\"utf-8\"><title>{$html($vacancy->title)}</title></head>\n<body>\n"
            ."<h1>{$html($vacancy->title)}</h1>\n<p>Publicada el ".self::date(self::day($vacancy->published_at))."</p>\n"
            ."<p>Texto vigente al descargar, con su fecha de publicación.</p>\n"
            .'<pre style="white-space: pre-wrap; font-family: inherit">'.$html($this->text($vacancy))."</pre>\n{$review}</body>\n</html>\n";
    }

    private function text(Vacancy $vacancy): string
    {
        $text = $this->ads->text($vacancy);

        return $vacancy->audience === VacancyAudience::Internal ? (preg_replace('/\n\nPostúlese en: \S+$/u', '', $text) ?? $text) : $text;
    }

    /**
     * Each kit of an interview stage of these vacancies, by the vacancy's slug and the stage's place: its questions in order,
     * the requirement each asks about and the four anchors of its scale. A kit without questions is no evidence.
     *
     * @param  list<Vacancy>  $vacancies
     * @return array<string, string>
     */
    private function kits(array $vacancies): array
    {
        $byId = collect($vacancies)->keyBy('id');
        $stages = PipelineStage::query()->whereIn('vacancy_id', $byId->keys()->all())->where('type', StageType::Interview)->orderBy('position')->get(['id', 'vacancy_id', 'name', 'position']);
        $kits = InterviewKit::query()->whereIn('pipeline_stage_id', $stages->pluck('id')->all())->pluck('id', 'pipeline_stage_id');
        $questions = KitQuestion::query()->whereIn('interview_kit_id', $kits->values()->all())->orderBy('position')->get(['interview_kit_id', 'job_criterion_id', 'text', 'anchors']);
        $criteria = JobCriterion::query()->whereIn('id', $questions->pluck('job_criterion_id')->all())->pluck('text', 'id');
        $texts = [];

        foreach ($stages as $stage) {
            $asked = $questions->where('interview_kit_id', $kits->get($stage->id));
            $vacancy = $byId->get($stage->vacancy_id ?? '');

            if ($vacancy === null || $asked->isEmpty()) {
                continue;
            }

            $lines = ["Kit de entrevista: {$vacancy->title}", "Etapa: {$stage->name}", '', 'Las mismas preguntas, en el mismo orden, para cada persona; cada una se califica de 1 a 4 con estas anclas.'];

            foreach (array_values($asked->all()) as $number => $question) {
                $criterion = $criteria->get($question->job_criterion_id);
                $lines = [...$lines, '', ($number + 1).". {$question->text}", 'Requisito: '.(is_string($criterion) ? $criterion : ''),
                    ...array_map(fn (string $anchor, int $score): string => '   '.($score + 1)." · {$anchor}", $question->anchors, array_keys($question->anchors))];
            }

            $texts["kits/{$vacancy->slug}-{$stage->position}.txt"] = implode("\n", $lines)."\n";
        }

        return $texts;
    }

    /**
     * The grades of the company by category and level, with the daily salary the tabulator pays today when the company has
     * Compensación. ponytail: one lookup per grade (a company has dozens); a batch method on GradeSalaries if it grows.
     */
    private function grades(CompanySummary $company): string
    {
        $tabulator = $this->modules->enabled($company->id, 'compensation');
        // The contract pages: asking for as many as there are reads them all in one page.
        $grades = $this->grades->page('', max(1, $this->grades->page('', 1)->total()))->items();
        $out = fopen('php://temp', 'r+') ?: throw new RuntimeException('No memory for the catalog.');
        fputcsv($out, $tabulator ? ['Categoría', 'Nivel', 'Salario diario vigente (MXN)'] : ['Categoría', 'Nivel'], ',', '"', '');

        foreach ($grades as $grade) {
            $salary = $tabulator ? $this->salaries->current($grade->category, $grade->level) : null;
            fputcsv($out, $tabulator ? [$grade->category, $grade->level, $salary === null ? '' : number_format($salary->dailySalaryCents / 100, 2, '.', '')] : [$grade->category, $grade->level], ',', '"', '');
        }

        rewind($out);
        $csv = stream_get_contents($out) ?: '';
        fclose($out);

        return $csv;
    }

    /** How the company recruits: its stages, its clocks and where each piece of the evidence is. */
    private function procedure(CompanySummary $company, CarbonImmutable $from, CarbonImmutable $to, int $ads): string
    {
        $setting = RecruitmentSetting::query()->sole();
        $template = PipelineTemplate::query()->where('is_default', true)->sole();
        $stages = PipelineStage::query()->where('pipeline_template_id', $template->id)->orderBy('position')->get(['name', 'type']);

        return implode("\n", [
            "# Procedimiento de reclutamiento de {$company->tradeName}",
            '',
            'Del '.self::date($from).' al '.self::date($to).'. Evidencia para su revisión: reúne lo que la empresa usó para reclutar en el periodo, para el requisito de reclutamiento y selección de la NMX-R-025-SCFI-2015. No sustituye la auditoría.',
            '',
            '## Qué contiene',
            '',
            "- `anuncios/`: {$ads} ".($ads === 1 ? 'vacante publicada' : 'vacantes publicadas').' en el periodo, con su fecha de publicación y su texto vigente al descargar: su rango salarial, la declaración y lo que marcó la revisión del anuncio.',
            '- `declaracion.txt`: la declaración de no discriminación que lleva todo anuncio.',
            '- `puestos.csv`: el catálogo de puestos por categoría y nivel'.($this->modules->enabled($company->id, 'compensation') ? ', con el salario diario vigente del tabulador.' : '.'),
            '- `kits/`: los kits de entrevista estructurada de esas vacantes: mismas preguntas, mismo orden, escala de 1 a 4 con anclas.',
            '- Ningún dato de candidatos.',
            '',
            "## Etapas del proceso ({$template->name})",
            '',
            ...array_map(fn (PipelineStage $stage, int $index): string => ($index + 1).". {$stage->name} (tipo: ".self::STAGE_TYPES[$stage->type->value].')', array_values($stages->all()), array_keys(array_values($stages->all()))),
            '',
            'Ninguna etapa ni decisión la toma la IA: cada movimiento lo hace una persona, y queda en el historial.',
            '',
            '## Ajustes',
            '',
            "- Conserva los datos de quien no fue contratado {$setting->retention_months} meses; luego los bloquea {$setting->block_days} días y los borra.",
            "- Bolsa de talento, solo con consentimiento aparte: {$setting->talent_pool_months} meses.",
            "- El aviso de rechazo sale {$setting->rejection_delay_hours} horas después de la decisión.",
            '- Responde las solicitudes ARCO en '.config()->integer('recruitment.data_request_days').' días.',
            '- Ofertas: '.($setting->offers_always_need_approval ? 'todas pasan por aprobación.' : 'pasan por aprobación cuando salen del rango de la vacante.'),
            '- IA de apoyo: '.($setting->ai_enabled ? 'encendida; nunca rechaza ni avanza a nadie.' : 'apagada.'),
            '',
        ]);
    }

    private static function day(?CarbonImmutable $moment): CarbonImmutable
    {
        return ($moment ?? CarbonImmutable::now())->setTimezone(config()->string('app.display_timezone'));
    }

    private static function date(CarbonImmutable $day): string
    {
        return $day->translatedFormat('j \\d\\e F \\d\\e Y');
    }
}
