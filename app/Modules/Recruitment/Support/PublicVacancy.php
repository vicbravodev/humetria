<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\WorkMode;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Data\CompanySummary;

/**
 * A public vacancy with everything its page, its JSON-LD and its ad say, already read: the company, the place, its
 * requirements and the statement. The facts are written here once, so the page, Google and the ad say the same.
 */
final readonly class PublicVacancy
{
    /** The values of the panel's contract field (resources/js/lib/recruitment/vacancies.ts). */
    public const array CONTRACTS = [
        'indefinite' => 'Por tiempo indeterminado', // @pest-mutate-ignore: RemoveArrayItem
        'fixed_term' => 'Por tiempo determinado', // @pest-mutate-ignore: RemoveArrayItem
        'specific_work' => 'Por obra determinada', // @pest-mutate-ignore: RemoveArrayItem
        'seasonal' => 'De temporada', // @pest-mutate-ignore: RemoveArrayItem
        'initial_training' => 'De capacitación inicial', // @pest-mutate-ignore: RemoveArrayItem
    ];

    public const array UNITS = ['MONTH' => 'al mes', 'DAY' => 'al día', 'HOUR' => 'por hora']; // @pest-mutate-ignore: RemoveArrayItem

    /**
     * @param  list<string>  $required  its indispensable criteria
     * @param  list<string>  $preferred  its desirable ones
     */
    public function __construct(
        public Vacancy $vacancy,
        public CompanySummary $company,
        public ?VacancyPlace $place,
        public array $required,
        public array $preferred,
        public string $statement,
        public string $url,
        public string $boardUrl,
    ) {}

    /** «$18,000 a $22,000», «$18,000» when both ends are one, or null without a range. */
    public function salary(): ?string
    {
        $min = $this->vacancy->salary_min_cents;
        $max = $this->vacancy->salary_max_cents;

        if ($min === null || $max === null) {
            return null;
        }

        return $min === $max ? self::money($min) : self::money($min).' a '.self::money($max);
    }

    /** «al mes». */
    public function salaryUnit(): ?string
    {
        return self::UNITS[$this->vacancy->salary_unit ?? ''] ?? null;
    }

    /** «$18,000 a $22,000 al mes». */
    public function pay(): ?string
    {
        $salary = $this->salary();

        return $salary === null ? null : trim($salary.' '.$this->salaryUnit());
    }

    /** «CEDIS Escobedo, General Escobedo, Nuevo León»; a remote vacancy is done from anywhere in Mexico. */
    public function placeName(bool $withState = true): ?string
    {
        if ($this->vacancy->work_mode === WorkMode::Remote) {
            return 'Desde cualquier lugar de México';
        }

        if ($this->place === null) {
            return null;
        }

        return implode(', ', array_filter([$this->place->name, $this->place->municipality, $withState ? $this->place->state : ''], fn (string $part): bool => $part !== ''));
    }

    /** «Presencial · Tiempo completo». */
    public function mode(): ?string
    {
        $parts = array_filter([$this->vacancy->work_mode?->label(), $this->vacancy->employment_type?->label()]);

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /** «Por tiempo indeterminado, con 30 días de prueba». */
    public function contract(): ?string
    {
        $type = self::CONTRACTS[$this->vacancy->contract_type ?? ''] ?? null;
        $days = $this->vacancy->probation_days;
        $probation = $days === null || $days === 0 ? null : ($days === 1 ? '1 día de prueba' : "{$days} días de prueba");

        return match (true) { // @pest-mutate-ignore: TrueToFalse
            $type !== null && $probation !== null => "{$type}, con {$probation}",
            $type !== null => $type,
            $probation !== null => "Con {$probation}",
            default => null,
        };
    }

    /** «Publicada el 28 de octubre», in the company's time. */
    public function publishedOn(): ?string
    {
        return $this->vacancy->published_at
            ?->setTimezone(config()->string('app.display_timezone'))
            ->translatedFormat('\P\u\b\l\i\c\a\d\a \e\l j \d\e F');
    }

    public static function money(int $cents): string
    {
        return '$'.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2);
    }
}
