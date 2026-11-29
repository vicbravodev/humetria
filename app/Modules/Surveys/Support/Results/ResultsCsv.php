<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Results;

use App\Modules\Surveys\Enums\CutAttribute;
use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Support\ResultsPage;

/**
 * The rows of the export of results: exactly what the results page shows, question by question and option by option, under
 * the same minimums (ResultsBuilder). A hidden question has empty cells, a hidden group has no row and an open question none:
 * its texts are read on the page alone. Nothing says how many were left out.
 */
final readonly class ResultsCsv
{
    public const array HEADER = ['grupo', 'pregunta', 'opción', 'respuestas', 'porcentaje']; // @pest-mutate-ignore: RemoveArrayItem

    public function __construct(private ResultsPage $page) {}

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

    /** A value the company or a person typed that starts like a formula is written as text, so a spreadsheet never runs it. */
    private static function text(string $value): string
    {
        return in_array($value[0] ?? '', ['=', '+', '-', '@', "\t", "\r"], true) ? "'{$value}" : $value;
    }
}
