<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Agents\CandidateAssessor;
use App\Modules\Recruitment\Enums\CriterionVerdict;
use App\Modules\Recruitment\Models\AiAssessment;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\CandidateTextCleaner;
use App\Modules\Recruitment\Support\RecruitmentAi;
use App\Modules\Recruitment\Support\VacancyText;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * «Evaluar con IA», asked by a person of HR, never on its own: the latest CV of the candidate, cleaned (CandidateTextCleaner),
 * read against each criterion of the vacancy. Each verdict keeps a quote of the CV only if it is literally in the text the
 * AI read (blanks between words aside): a verdict without one is `no_data`, since the AI made up its evidence. «Cumple N de
 * M» counts only `meets`. It never moves a stage nor decides an application; every assessment goes to the audit trail.
 */
final readonly class AssessCandidate
{
    public function __construct(private RecruitmentAi $ai, private CandidateTextCleaner $cleaner, private VacancyText $vacancyText, private RecordAudit $audit) {}

    /** @throws ValidationException on `ai` when the AI is off or may not or cannot read this CV */
    public function handle(Application $application, int $by): AiAssessment
    {
        $this->ai->ensureOn(Vacancy::query()->findOrFail($application->vacancy_id));
        $candidate = Candidate::query()->findOrFail($application->candidate_id);
        $reading = self::reading($candidate, $this->cleaner);

        if ($reading['state'] !== 'ready') {
            throw RecruitmentAi::refusal(self::REFUSALS[$reading['state']]);
        }

        $text = $reading['text'];
        $criteria = $this->vacancyText->criteria(Vacancy::query()->findOrFail($application->vacancy_id));

        if ($criteria->isEmpty()) {
            throw RecruitmentAi::refusal('La vacante no tiene criterios: agrégalos para evaluar con IA.');
        }

        $prompt = json_encode([
            'criterios' => $criteria->values()->map(fn (JobCriterion $criterion, int $index): array => ['n' => $index + 1, 'texto' => $criterion->text, 'tipo' => $criterion->kind->value])->all(),
            'cv' => $text,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $asked = $this->ai->ask(CandidateAssessor::make(), 'recruitment_candidate_assessor', $prompt);
        $verdicts = self::verdicts($asked['answer'], $criteria, $text);
        $met = count(array_filter($verdicts, fn (array $verdict): bool => $verdict['verdict'] === CriterionVerdict::Meets->value));

        // The row and its audit entry together, after the call to the provider: never a transaction held across it.
        $assessment = DB::transaction(function () use ($application, $asked, $by, $verdicts, $met): AiAssessment {
            $assessment = AiAssessment::query()->create([
                'tenant_id' => $application->tenant_id, 'application_id' => $application->id, 'model' => $asked['model'], 'requested_by_user_id' => $by,
                'verdicts' => $verdicts, 'met_count' => $met, 'criteria_count' => count($verdicts),
            ]);
            $this->audit->handle('recruitment.candidate_assessed', $assessment, ['application_id' => $application->id]);

            return $assessment;
        });
        Log::info('recruitment.candidate_assessed', ['application_id' => $application->id, 'assessment_id' => $assessment->id, 'met' => $met, 'criteria' => count($verdicts)]);

        return $assessment;
    }

    /** What HR reads when the AI may not or cannot read the CV, by the reason. */
    private const array REFUSALS = [
        'opposed' => 'Se opuso a la evaluación con IA: su CV no se evalúa.',
        'notice' => 'Aún no le llega el aviso de privacidad que menciona la IA.',
        'unreadable' => 'El CV no tiene texto legible: no se puede evaluar con IA.',
    ];

    /**
     * Whether the AI may read this person's latest CV, and its text cleaned: `opposed` or `notice` when the AI notice did not
     * reach them or they opposed (Candidate::aiAllowed), `unreadable` when the CV has no text left after cleaning (the
     * cleaner gives nothing back when a step fails: nothing is better than the CV uncleaned, and nothing is never sent).
     *
     * @return array{state: 'ready'|'opposed'|'notice'|'unreadable', text: string}
     */
    public static function reading(Candidate $candidate, CandidateTextCleaner $cleaner): array
    {
        if (! $candidate->aiAllowed()) {
            return ['state' => $candidate->opposesAi() ? 'opposed' : 'notice', 'text' => ''];
        }

        $cv = CandidateFile::query()->where('candidate_id', $candidate->id)->where('kind', 'cv')->orderByDesc('created_at')->orderByDesc('id')->first(['id', 'text_status', 'extracted_text']);
        $text = $cv === null || $cv->text_status !== 'ok' || $cv->extracted_text === null ? '' : trim($cleaner->clean($cv->extracted_text, $candidate->name));
        // Only the marks of what was taken out («[nombre]», «[fecha]»…) is no text to read.
        $readable = preg_match('/[\p{L}\p{N}]/u', preg_replace('/\[(?:nombre|fecha|edad|enlace|dato personal)\]/u', '', $text) ?? '') === 1;

        return $readable ? ['state' => 'ready', 'text' => $text] : ['state' => 'unreadable', 'text' => ''];
    }

    /**
     * One verdict per criterion of the vacancy, in its order: the first the AI gave for its number, or `no_data` when it
     * gave none, gave one the code does not know, or backed it with no quote of the text.
     *
     * @param  array<mixed>  $answer
     * @param  Collection<int, JobCriterion>  $criteria
     * @return list<array{criterion_id: string, verdict: string, quote: string|null}>
     */
    private static function verdicts(array $answer, Collection $criteria, string $text): array
    {
        $given = [];

        foreach (RecruitmentAi::rows($answer['verdicts'] ?? null) as $row) {
            $number = $row['criterion'] ?? null;

            if (is_int($number) && ! isset($given[$number])) {
                $given[$number] = $row;
            }
        }

        return array_values($criteria->values()->map(function (JobCriterion $criterion, int $index) use ($given, $text): array {
            $row = $given[$index + 1] ?? [];
            $verdict = CriterionVerdict::tryFrom(RecruitmentAi::text($row['verdict'] ?? null));
            $quote = RecruitmentAi::text($row['quote'] ?? null);

            return $verdict === null || $verdict === CriterionVerdict::NoData || ! self::quotes($text, $quote)
                ? ['criterion_id' => $criterion->id, 'verdict' => CriterionVerdict::NoData->value, 'quote' => null]
                : ['criterion_id' => $criterion->id, 'verdict' => $verdict->value, 'quote' => $quote];
        })->all());
    }

    /** Whether the quote is literally in the text, case and accents as written, with every run of blanks read as one space. */
    private static function quotes(string $text, string $quote): bool
    {
        $normal = fn (string $value): string => trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        return $normal($quote) !== '' && str_contains($normal($text), $normal($quote));
    }
}
