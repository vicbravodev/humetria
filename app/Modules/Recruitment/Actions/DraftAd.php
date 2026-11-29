<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Agents\AdWriter;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\RecruitmentAi;
use App\Modules\Recruitment\Support\VacancyText;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** «Redactar anuncio con IA»: a draft of the description from the saved profile and criteria, which HR accepts, edits or discards. Nothing is saved. */
final readonly class DraftAd
{
    /** As long as the description field takes. */
    private const int MAX_LENGTH = 5000; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private RecruitmentAi $ai, private VacancyText $text) {}

    /** @throws ValidationException on `ai` */
    public function handle(Vacancy $vacancy): string
    {
        $this->ai->ensureOn($vacancy);
        $prompt = $this->ai->redact($this->text->profile($vacancy)."\n\nCriterios:\n".$this->text->numbered($this->text->criteria($vacancy)));
        $ad = mb_substr(RecruitmentAi::text($this->ai->ask(AdWriter::make(), 'recruitment_ad_writer', $prompt)['answer']['ad'] ?? null), 0, self::MAX_LENGTH);

        if ($ad === '') {
            throw RecruitmentAi::refusal('La IA no propuso un anuncio. Intenta de nuevo.');
        }

        Log::info('recruitment.ad_drafted', ['vacancy_id' => $vacancy->id, 'length' => mb_strlen($ad)]);

        return $ad;
    }
}
