<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Results;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Surveys\Enums\CutAttribute;
use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Support\AnswerText;
use App\Modules\Surveys\Support\Definition\Question;
use App\Modules\Surveys\Support\Definition\SurveyDefinition;
use App\Modules\Surveys\Support\ResultsPage;

/**
 * The rows of the export of results: exactly what the results page shows, question by question and option by option, under
 * the same minimums (ResultsBuilder). A hidden question has empty cells, a hidden group has no row and an open question none:
 * its texts are read on the page alone. Nothing says how many were left out. Of an identified application, as its view by
 * person: one row per response, by name, each answer written out.
 */
final readonly class ResultsCsv
{
    public const array HEADER = ['grupo', 'pregunta', 'opción', 'respuestas', 'porcentaje']; // @pest-mutate-ignore: RemoveArrayItem

    public function __construct(private ResultsPage $page, private Roster $roster) {}

    /** @return list<list<string>> the header first; under a cut, the whole application and then each group it may show */
    public function application(Application $application, ?CutAttribute $cut): array
    {
        $questions = ResultsBuilder::forApplication($application, $cut);
        $ids = [];
        foreach ($questions as $result) {
            foreach (array_keys($result->groups ?? []) as $id) {
                $ids[(string) $id] = (string) $id;
            }
        }
        $names = $cut === null ? [] : $this->page->groupNames($cut, array_values($ids));

        $rows = [self::HEADER];
        foreach ($questions as $result) {
            array_push($rows, ...self::questionRows('Toda la aplicación', $result));
        }
        foreach ($questions as $result) {
            foreach ($result->groups ?? [] as $id => $group) {
                array_push($rows, ...self::questionRows($names[(string) $id] ?? 'Sin nombre', $group));
            }
        }

        return $rows;
    }

    /** @return list<list<string>> the header first: the sum, question by question, as its page shows it */
    public function pool(ApplicationPool $pool): array
    {
        $rows = [self::HEADER];
        foreach (ResultsBuilder::forPool($pool) as $result) {
            array_push($rows, ...self::questionRows('Toda la suma', $result));
        }

        return $rows;
    }

    /**
     * One row per response of an identified application, by name (from the roster by contract, or the one written by open
     * link) and the day it was sent, with every answer written out; info blocks left out.
     *
     * @return list<list<string>> the header first
     */
    public function responses(Application $application): array
    {
        $definition = SurveyDefinition::fromArray($application->version()->firstOrFail()->definition, $application->survey()->firstOrFail()->mode);
        $questions = array_values(array_filter($definition->questions(), fn (Question $question): bool => $question->type !== QuestionType::Info));
        // Ceiling: every response of the application is held in memory; stream them by chunks past tens of thousands.
        $responses = IdentifiedResponse::query()->where('application_id', $application->id)->orderBy('id')->get();
        $people = $this->roster->findMany(array_values(array_filter($responses->pluck('employee_id')->all(), is_string(...))));
        $timezone = config()->string('app.display_timezone');

        $rows = [];
        foreach ($responses as $response) {
            $name = $response->employee_id === null ? $response->respondent_name ?? '' : $people[$response->employee_id]->name ?? '';
            $rows[] = [
                self::text($name),
                $response->submitted_at->setTimezone($timezone)->toDateString(),
                ...array_map(fn (Question $question): string => self::answer($question, $response->answers), $questions),
            ];
        }
        usort($rows, fn (array $a, array $b): int => strcasecmp($a[0], $b[0]));

        return [['nombre', 'fecha', ...array_map(fn (Question $question): string => self::text($question->title), $questions)], ...$rows];
    }

    /** @return list<list<string>> */
    private static function questionRows(string $group, QuestionResult $result): array
    {
        if ($result->type === QuestionType::ShortText || $result->type === QuestionType::LongText) {
            return [];
        }
        $group = self::text($group);
        $title = self::text($result->title);
        if ($result->hidden) {
            return [[$group, $title, '', '', '']];
        }
        if ($result->matrix !== null) {
            $rows = [];
            foreach ($result->matrix as $row) {
                foreach ($row['distribution'] as $point => $pct) {
                    $rows[] = [$group, self::text("{$result->title} · {$row['row']}"), (string) ($point + 1), '', (string) $pct];
                }
            }

            return $rows;
        }
        if ($result->options === null) {
            return [[$group, $title, '', (string) $result->base, '']];
        }

        return array_map(fn (array $option): array => [$group, $title, self::text($option['label']), (string) $option['count'], (string) $option['pct']], $result->options);
    }

    /**
     * One answer written out: a number as a plain number (a negative one too), everything else as text.
     *
     * @param  array<string, mixed>  $answers
     */
    private static function answer(Question $question, array $answers): string
    {
        $written = AnswerText::of($question, $answers) ?? '';

        return $question->type === QuestionType::Number ? $written : self::text($written);
    }

    /** A value the company or a person typed that starts like a formula is written as text, so a spreadsheet never runs it. */
    private static function text(string $value): string
    {
        return in_array($value[0] ?? '', ['=', '+', '-', '@', "\t", "\r"], true) ? "'{$value}" : $value;
    }
}
