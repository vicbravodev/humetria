<?php

declare(strict_types=1);

namespace App\Modules\Engagement\Support\Results;

use App\Modules\Engagement\Data\BankItem;
use App\Modules\Engagement\Enums\CommitmentGroup;
use App\Modules\Engagement\Enums\CutAttribute;
use App\Modules\Engagement\Enums\ItemBlock;
use App\Modules\Engagement\Enums\ItemScale;
use App\Modules\Engagement\Enums\SurveyStatus;
use App\Modules\Engagement\Models\Response;
use App\Modules\Engagement\Models\Survey;
use App\Modules\Engagement\Support\Audience\Segment;
use App\Modules\Engagement\Support\Bank\ItemBank;
use App\Modules\Engagement\Support\Thresholds;
use Closure;

/**
 * What a closed survey says, for the company and for each cut. The responses are read once; every figure goes through
 * the minimums of Thresholds. A survey that is not closed has no results: nothing is read, because watching a group grow
 * from five to six would point at the sixth person.
 */
final class SurveyResults
{
    /** @var list<ResponseRow>|null */
    private ?array $rows = null;

    private ?GroupSummary $company = null;

    private ?self $previous = null;

    private bool $previousLoaded = false; // @pest-mutate-ignore: FalseToTrue

    /** @var array<string, array<string, list<ResponseRow>>> each question's own cut, by "attribute|question" */
    private array $itemCuts = [];

    private function __construct(private readonly Survey $survey, private readonly Thresholds $thresholds) {}

    public static function for(Survey $survey): self
    {
        return new self($survey, resolve(Thresholds::class)->of($survey));
    }

    public function survey(): Survey
    {
        return $this->survey;
    }

    public function available(): bool
    {
        return $this->survey->status === SurveyStatus::Closed;
    }

    /** The whole company, however few answered: what is under the minimum is hidden item by item. */
    public function company(): GroupSummary
    {
        return $this->company ??= $this->summarize($this->rows());
    }

    /**
     * The drivers to act on first, for the whole company.
     *
     * @return list<array{driver: string, level: string}>
     */
    public function priorities(): array
    {
        return Priorities::compute($this->rows(), $this->company()->byKey, $this->thresholds);
    }

    /**
     * The groups of the cut that may be shown, with their summaries, and whether any was left out. Which groups are shown
     * and their size come from the cut of the responses; each question of a group, from that question's own cut of the
     * people who answered it (itemRows): someone may skip a question, and a group would otherwise count for it 1 to 4
     * people fewer than another group of another attribute, a difference that gives their answers away.
     *
     * @return array{groups: array<string, GroupSummary>, hasHidden: bool}
     */
    public function cut(CutAttribute $by): array
    {
        $cut = CutReport::of($by, $this->rows(), $this->thresholds);
        $groups = [];
        foreach ($cut->visible as $key => $rows) {
            $groups[$key] = $this->summarize($rows, fn (string $item): array => $this->itemRows($by, $item, (string) $key));
        }

        return ['groups' => $groups, 'hasHidden' => $cut->hasHidden];
    }

    /**
     * Whether a group is one the results show: the company always, any other only when its cut lists it, so a commitment
     * never points at a group too small to be shown.
     */
    public function showsGroup(CommitmentGroup $group, ?string $id): bool
    {
        $cut = $group->cut();

        if ($cut === null) {
            return $id === null;
        }

        return $id !== null && isset($this->cut($cut)['groups'][$id]);
    }

    /**
     * The groups of managers that may be shown, with their responses: one group per manager, none inside another, so a
     * group taken from another never leaves fewer than the minimum.
     */
    public function managerGroups(): CutGroups
    {
        return CutReport::of(CutAttribute::Manager, $this->rows(), $this->thresholds);
    }

    /**
     * How the whole company (`null`) or the team of a manager answered the questions about the manager that this survey
     * asked. A team counts, for each question, its group in that question's own cut by manager (itemRows), so the company
     * minus the teams shown never leaves 1 to 4 people; what fewer than the minimum answered is hidden, item by item.
     *
     * @return array<string, ItemResult>
     */
    public function managerItems(?string $managerId = null): array
    {
        $asked = array_map(fn (string $ref): string => explode('@', $ref)[0], $this->survey->items);
        $byKey = [];
        foreach (ItemBank::all() as $item) {
            if ($item->scale === ItemScale::Agreement && $item->block === ItemBlock::Manager && in_array($item->key, $asked, true)) {
                $rows = $managerId === null ? $this->rows() : $this->itemRows(CutAttribute::Manager, $item->key, $managerId);
                $byKey[$item->key] = ItemTally::of($item, $rows, $this->thresholds);
            }
        }

        return $byKey;
    }

    /** The survey of the same kind closed just before this one, with its own results; `null` in the first wave. */
    public function previous(): ?self
    {
        if (! $this->previousLoaded) {
            $this->previousLoaded = true;
            $previous = Survey::query()
                ->where('kind', $this->survey->kind)
                ->where('status', SurveyStatus::Closed)
                ->where('closed_at', '<', $this->survey->closed_at)
                ->whereKeyNot($this->survey->id)
                ->latest('closed_at')
                ->first();
            $this->previous = $previous === null ? null : self::for($previous);
        }

        return $this->previous;
    }

    /** Whether a question was asked with the very same wording in this survey and in the other. */
    public function sameWording(string $key, self $other): bool
    {
        $mine = $this->refOf($key);

        return $mine !== null && $mine === $other->refOf($key);
    }

    /**
     * @param  list<ResponseRow>  $rows
     * @param  (Closure(string): list<ResponseRow>)|null  $itemRows  in a group of a cut, the rows each question counts
     */
    private function summarize(array $rows, ?Closure $itemRows = null): GroupSummary
    {
        $byKey = [];
        foreach ($this->questions() as $item) {
            $byKey[$item->key] = ItemTally::of($item, $itemRows === null ? $rows : $itemRows($item->key), $this->thresholds);
        }

        $companyItems = array_values(array_filter($byKey, fn (ItemResult $result): bool => ItemBank::find($result->key)->block === ItemBlock::Company));

        return new GroupSummary(
            count($rows),
            $byKey,
            Indices::engagement($byKey),
            Indices::recommendation($itemRows === null ? $rows : $itemRows(ItemBank::RECOMMEND), $this->thresholds),
            DriverScores::of($byKey),
            Highlights::pick($companyItems, 3),
        );
    }

    /**
     * The responses of a group that count for one question: the question's own cut of the people who answered it,
     * generalized like any cut (CutReport). Nobody when the group does not reach the minimum for that question.
     *
     * @return list<ResponseRow>
     */
    private function itemRows(CutAttribute $by, string $item, string $group): array
    {
        $key = "{$by->value}|{$item}";
        $this->itemCuts[$key] ??= CutReport::of(
            $by,
            array_values(array_filter($this->rows(), fn (ResponseRow $row): bool => ($row->answers[$item] ?? null) !== null)),
            $this->thresholds,
        )->visible;

        return $this->itemCuts[$key][$group] ?? [];
    }

    /** @return list<BankItem> the agreement questions about the company that this survey asked */
    private function questions(): array
    {
        $asked = array_map(fn (string $ref): string => explode('@', $ref)[0], $this->survey->items);

        return array_values(array_filter(
            ItemBank::all(),
            fn (BankItem $item): bool => $item->scale === ItemScale::Agreement && $item->block !== ItemBlock::Manager && in_array($item->key, $asked, true),
        ));
    }

    private function refOf(string $key): ?string
    {
        foreach ($this->survey->items as $ref) {
            if (explode('@', $ref)[0] === $key) {
                return $ref;
            }
        }

        return null;
    }

    /** @return list<ResponseRow> */
    private function rows(): array
    {
        if ($this->rows === null) {
            $this->rows = [];
            if ($this->available()) {
                foreach (Response::query()->where('survey_id', $this->survey->id)->get(['work_center_id', 'area_id', 'tenure_band', 'manager_group_id', 'answers']) as $response) {
                    $this->rows[] = new ResponseRow(new Segment($response->work_center_id, $response->area_id, $response->tenure_band, $response->manager_group_id), $response->answers);
                }
            }
        }

        return $this->rows;
    }
}
