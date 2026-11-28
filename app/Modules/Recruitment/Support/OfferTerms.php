<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Models\Offer;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * What an offer says: the pay and its unit, the first day, the contract and its probation, what else it promises and until
 * when it may be accepted (a moment in UTC: the end of the chosen day in the company's clock). The probation is of 30 days
 * at most, or of 180 for a management post or technical or professional work (art. 39-A LFT).
 */
final readonly class OfferTerms
{
    public const int PROBATION_DAYS = 30;

    public const int SPECIALIST_PROBATION_DAYS = 180;

    public function __construct(
        public int $salaryCents,
        public string $salaryUnit,
        public CarbonImmutable $startOn,
        public string $contractType,
        public int $probationDays,
        public bool $managementOrSpecialist,
        public ?string $conditions,
        public CarbonImmutable $expiresAt,
    ) {}

    /** The last moment of a day of the company's clock, in UTC. */
    public static function endOf(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, config()->string('app.display_timezone'))->endOfDay()->utc();
    }

    /** @throws ValidationException on `probation_days` when the law does not allow it, and on `expires_on` when that day passed. */
    public function check(): void
    {
        $limit = $this->managementOrSpecialist ? self::SPECIALIST_PROBATION_DAYS : self::PROBATION_DAYS;

        if ($this->probationDays < 0 || $this->probationDays > $limit) {
            throw ValidationException::withMessages(['probation_days' => $this->managementOrSpecialist
                ? 'El periodo de prueba de un puesto de dirección o especializado es de 180 días a lo más.'
                : 'El periodo de prueba es de 30 días a lo más; hasta 180 solo en un puesto de dirección o especializado (art. 39-A LFT).']);
        }

        if ($this->expiresAt->isPast()) {
            throw ValidationException::withMessages(['expires_on' => 'Elige un día de vencimiento que aún no pase.']);
        }
    }

    /**
     * The columns of an offer that come from its terms.
     *
     * @return array<model-property<Offer>, mixed>
     */
    public function columns(): array
    {
        return [
            'salary_cents' => $this->salaryCents, 'salary_unit' => $this->salaryUnit, 'start_on' => $this->startOn->toDateString(),
            'contract_type' => $this->contractType, 'probation_days' => $this->probationDays, 'management_or_specialist' => $this->managementOrSpecialist,
            'conditions' => $this->conditions, 'expires_at' => $this->expiresAt,
        ];
    }
}
