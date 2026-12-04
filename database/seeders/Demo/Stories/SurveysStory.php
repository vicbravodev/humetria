<?php

declare(strict_types=1);

namespace Database\Seeders\Demo\Stories;

use App\Modules\Surveys\Actions\CloseApplication;
use App\Modules\Surveys\Actions\CreateApplication;
use App\Modules\Surveys\Actions\CreateSurvey;
use App\Modules\Surveys\Actions\LaunchApplication;
use App\Modules\Surveys\Actions\SubmitResponse;
use App\Modules\Surveys\Data\Respondent;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Tenancy\Actions\GrantModule;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\Module;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Database\Seeders\Demo\DemoClock;
use Database\Seeders\Demo\DemoContext;
use Database\Seeders\Demo\DemoPerson;
use Database\Seeders\Demo\DemoRoster;
use Database\Seeders\Demo\DemoStory;

/**
 * Encuestas: in no plan, so the demo gets it granted on every prepare, as the console grants it. RH surveyed the plant on
 * the safety course of the presses (anonymous, by personal link, closed with 48 answers and their comments), the
 * temporary staff of October on their first month (identified, by open link: they are not in the roster and write their
 * name), and has the survey of the plant's dining room open by its QR, with the first answers in.
 */
final readonly class SurveysStory implements DemoStory
{
    /** How many of the plant answered the course survey, outside the door. */
    private const int COURSE_ANSWERS = 48;

    /** What some of them wrote of the course: the texts show from 10. */
    private const array COURSE_COMMENTS = [
        'Más práctica en la prensa, menos diapositivas.',
        'Que el curso sea en el turno y no después de salir.',
        'Faltó explicar el bloqueo de la prensa hidráulica grande.',
        'Muy bien el instructor, se nota que sabe.',
        'Dar el curso también al personal eventual.',
        'Entregar el material impreso para repasar.',
        'Grupos más chicos, éramos muchos.',
        'Hacer simulacros con las tarjetas de bloqueo.',
        'Que lo repitan cada año.',
        'El video del accidente sí se me quedó grabado.',
        'Más tiempo para las preguntas.',
        'Poner los candados de bloqueo junto a cada prensa.',
        'Que los supervisores también lo tomen.',
        'El salón estaba muy caliente.',
        'Explicar mejor qué hacer si la tarjeta no está.',
        'Me gustó que usaran ejemplos de nuestra planta.',
        'Traducir el manual del fabricante, viene en inglés.',
        'Un repaso corto a los tres meses.',
    ];

    /** The temporary staff of October who answered their first month, each writing their name. */
    private const array NEWCOMERS = ['Karen Solís Medrano', 'Jonathan Ríos Paredes', 'Brenda Aguirre Lara', 'Luis Ángel Mejía Cruz', 'Estefanía Olguín Torres', 'Cristian Vega Huerta'];

    public function __construct(
        private CompanyModules $modules,
        private GrantModule $grant,
        private CreateSurvey $create,
        private CreateApplication $apply,
        private LaunchApplication $launch,
        private SubmitResponse $submit,
        private CloseApplication $close,
    ) {}

    public function tell(DemoContext $context): void
    {
        if (! $this->modules->enabled($context->tenantId, Module::CustomSurveys->value)) {
            DemoClock::at('-60 days', fn () => $this->grant->handle(Tenant::query()->findOrFail($context->tenantId), Module::CustomSurveys->value, 'Empresa demo: encuestas para enseñar.', null, $context->owner));
        }

        $this->course($context);
        $this->newcomers($context);
        $this->diningRoom($context);
    }

    /** Anonymous, by personal link to the whole plant, a week open three weeks ago: 48 answered. */
    private function course(DemoContext $context): void
    {
        $application = DemoClock::at('-28 days', function () use ($context): Application {
            $version = $this->version('Curso de seguridad en prensas', SurveyMode::Anonymous, 'training', $context);
            $application = $this->apply->handle($version, 'Curso de seguridad en prensas, octubre', EntryChannel::Roster, self::day(0), self::day(7), [
                'f_course01' => 'Seguridad en prensas y bloqueo de energía',
                'f_teacher1' => 'Ing. Salvador Mejía',
            ], ['work_center_ids' => [$context->center('plant')]]);

            return $this->launch->handle($application);
        });
        $door = array_map(fn (DemoPerson $person): string => DemoRoster::employeeId($person->key), array_filter(DemoRoster::people(), fn (DemoPerson $person): bool => $person->reservedForDoor));
        $invitations = Invitation::query()->where('application_id', $application->id)->whereNotIn('employee_id', $door)->orderBy('employee_id')->limit(self::COURSE_ANSWERS)->get();

        foreach ($invitations->values() as $i => $invitation) {
            DemoClock::at('-'.(28 - $i % 6).' days', fn () => $this->submit->handle($application, Respondent::roster($invitation), [
                'q_content1' => [5, 4, 4, 5, 3, 4, 5, 4, 2, 4][$i % 10],
                'q_teacher1' => [[5, 4, 4], [5, 5, 4], [4, 4, 3], [5, 4, 5], [3, 3, 2], [4, 5, 4], [5, 5, 5]][$i % 7],
                'q_length01' => ['Adecuada', 'Adecuada', 'Corta', 'Adecuada', 'Larga', 'Adecuada', 'Corta'][$i % 7],
                'q_nps00001' => [10, 9, 9, 8, 10, 7, 9, 6, 10, 9, 8, 9, 4, 10, 9][$i % 15],
                ...(isset(self::COURSE_COMMENTS[$i]) ? ['q_improve1' => self::COURSE_COMMENTS[$i]] : []),
            ]));
        }

        DemoClock::at('-21 days', fn () => $this->close->handle($application));
    }

    /** Identified, by open link: the temporary staff of October, who are not in the roster, wrote their names. */
    private function newcomers(DemoContext $context): void
    {
        $application = DemoClock::at('-15 days', function () use ($context): Application {
            $version = $this->version('Bienvenida del personal eventual', SurveyMode::Identified, 'onboarding_30', $context);

            return $this->launch->handle($this->apply->handle($version, 'Eventuales de octubre, a los 30 días', EntryChannel::OpenLink, self::day(0), self::day(5), [], []));
        });

        foreach (self::NEWCOMERS as $i => $name) {
            DemoClock::at('-'.(15 - $i % 4).' days', fn () => $this->submit->handle($application, Respondent::openIdentified($name), [
                'q_welcome1' => [5, 4, 3, 5, 4, 2][$i],
                'q_tools001' => $i === 2 || $i === 5 ? 'no' : 'yes',
                'q_clear001' => [[5, 4, 5], [4, 4, 4], [3, 2, 4], [5, 5, 4], [4, 3, 4], [2, 2, 3]][$i],
                ...([2 => ['q_help0001' => 'Que me dieran el uniforme y las botas desde el primer día.'], 5 => ['q_help0001' => 'Conocer antes a mi supervisor y saber a quién preguntar.']][$i] ?? []),
            ]));
        }

        DemoClock::at('-10 days', fn () => $this->close->handle($application));
    }

    /** Anonymous, by its QR on the tables of the dining room, open three days with the first answers in. */
    private function diningRoom(DemoContext $context): void
    {
        $application = DemoClock::at('-3 days', function () use ($context): Application {
            $version = $this->version('Satisfacción del comedor de planta', SurveyMode::Anonymous, 'cafeteria', $context);

            return $this->launch->handle($this->apply->handle($version, 'Comedor de planta, diciembre', EntryChannel::OpenLink, self::day(0), self::day(14), [], []));
        });

        foreach (range(0, 25) as $i) {
            DemoClock::at('-'.(3 - $i % 4).' days', fn () => $this->submit->handle($application, Respondent::openAnonymous(), [
                'q_quality1' => [[4, 3, 2, 5], [5, 4, 3, 4], [3, 3, 2, 4], [4, 4, 3, 5]][$i % 4],
                'q_wait0001' => ['De 5 a 15 minutos', 'Menos de 5 minutos', 'Más de 15 minutos', 'De 5 a 15 minutos'][$i % 4],
                ...($i % 3 === 0 ? ['q_suggest1' => ['Enchiladas', 'Pozole los viernes', 'Más ensaladas', 'Chilaquiles', 'Caldo de pollo', 'Fruta de postre', 'Tacos de guisado', 'Sopa de lentejas', 'Pescado empanizado'][intdiv($i, 3)]] : []),
            ]), minute: 13 * 60 + $i);
        }
    }

    /** A survey of RH's from one of Humetria's starting surveys: its first version, a draft until launched. */
    private function version(string $name, SurveyMode $mode, string $template, DemoContext $context): SurveyVersion
    {
        $survey = $this->create->handle($name, $mode, $context->hr->id, $template);

        return SurveyVersion::query()->where('survey_id', $survey->id)->sole();
    }

    /** A day counted from the one the story is told on. */
    private static function day(int $offset): CarbonImmutable
    {
        return CarbonImmutable::now(DemoClock::TIMEZONE)->startOfDay()->addDays($offset);
    }
}
