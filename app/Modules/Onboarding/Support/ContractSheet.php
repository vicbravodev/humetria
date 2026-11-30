<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Support;

use App\Modules\Onboarding\Enums\MaritalStatus;
use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\Recruitment\Contracts\HiredOffers;
use App\Modules\Recruitment\Data\HiredOfferData;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterProfile;
use App\Support\Mxn;
use Carbon\CarbonImmutable;

/**
 * Writes the contract of art. 25 LFT of a file, fractions I to X: the accepted offer (Recruitment's HiredOffers), what the
 * person captured in «Mi ingreso» (their CURP and RFC in Organization, the rest on the contract) and what RH wrote, which wins
 * over the offer. A hire by hand has no offer: RH writes it all. The sex and the age come from the CURP, the age on the first
 * day, so the text does not change on a birthday. A fraction with something missing says what, and has no text.
 */
final readonly class ContractSheet
{
    public const array TYPES = [
        'indefinite' => 'Por tiempo indeterminado', // @pest-mutate-ignore: RemoveArrayItem
        'fixed_term' => 'Por tiempo determinado', // @pest-mutate-ignore: RemoveArrayItem
        'specific_work' => 'Por obra determinada', // @pest-mutate-ignore: RemoveArrayItem
        'seasonal' => 'Por temporada', // @pest-mutate-ignore: RemoveArrayItem
        'initial_training' => 'Sujeto a capacitación inicial', // @pest-mutate-ignore: RemoveArrayItem
    ];

    public const array UNITS = ['HOUR' => 'por hora', 'DAY' => 'diarios', 'WEEK' => 'semanales', 'MONTH' => 'mensuales', 'YEAR' => 'anuales']; // @pest-mutate-ignore: RemoveArrayItem

    /** The contracts that end on a day, which fraction II has to say. */
    private const array WITH_END = ['fixed_term', 'specific_work']; // @pest-mutate-ignore: RemoveArrayItem

    private const array SEXES = ['H' => 'hombre', 'M' => 'mujer', 'X' => 'persona no binaria']; // @pest-mutate-ignore: RemoveArrayItem

    private const string RESTS = 'Un día de descanso con goce de salario íntegro por cada seis de trabajo (art. 69). Vacaciones conforme al art. 76, con una prima vacacional de al menos 25 % (art. 80). Aguinaldo de al menos 15 días de salario (art. 87).';

    public function __construct(private HiredOffers $offers, private Newcomers $people, private IdentityDocuments $identity, private WorkCenters $centers) {}

    public function for(OnboardingFile $file): ContractDraft
    {
        $contract = EmploymentContract::query()->where('onboarding_file_id', $file->id)->first() ?? new EmploymentContract;
        $offer = $this->offers->forEmployee($file->employee_id);
        $person = $this->people->find($file->employee_id);
        $name = $person->name ?? 'la persona trabajadora';
        $centerId = $person->workCenterId ?? $offer?->workCenterId;
        $center = $centerId === null ? null : $this->centers->profile($centerId);
        $startOn = $offer->startOn ?? $person?->hiredOn;
        $type = $contract->contract_type ?? $offer?->contractType;
        $services = $contract->services ?? $offer?->description;
        $job = $person->jobTitle ?? $offer?->jobTitle;
        $schedule = $contract->schedule ?? $offer?->schedule;

        return new ContractDraft(
            title: 'Contrato individual de trabajo'.($type === null ? '' : ' '.mb_strtolower(self::typeLabel($type))),
            intro: 'Celebran este contrato, con fundamento en el artículo 25 de la Ley Federal del Trabajo, '.($center->legalName ?? 'la empresa').", y {$name}, conforme a lo siguiente:",
            closing: 'Leído el contrato, las partes lo firman por duplicado en '.($center === null ? '' : "{$center->municipality}, {$center->state}, ").'el ____ de ______________ de ______.',
            employer: $center->legalName ?? '',
            center: $center?->name,
            worker: $name,
            kind: $type === null ? null : self::typeLabel($type),
            fractions: [
                $this->parties($this->identity->for($file->employee_id), $contract, $name, $center, $startOn),
                self::duration($contract, $offer, $type, $startOn),
                self::fraction('III', 'Servicios', $services === null ? null : ($job === null || $job === '' ? $services : "{$job}: {$services}"), 'los servicios'),
                self::fraction('IV', 'Lugar de trabajo', $center === null ? null : "{$center->name}, ".self::sentence($center->address), 'el centro de trabajo'),
                self::fraction('V', 'Jornada', $schedule, 'la jornada'),
                self::salary($contract, $offer),
                self::payment($contract),
                self::fraction('VIII', 'Capacitación', 'La persona trabajadora recibirá la capacitación y el adiestramiento de los planes y programas de la empresa (art. 153-A).', ''),
                self::fraction('IX', 'Descansos, vacaciones y otras condiciones', self::RESTS.($offer?->conditions === null ? '' : ' '.$offer->conditions), ''),
                self::beneficiaries($contract, $name),
            ],
        );
    }

    public static function typeLabel(string $type): string
    {
        return self::TYPES[$type] ?? $type;
    }

    /**
     * Fraction I: the worker (their CURP gives their sex and age) and the employer, from the work center's profile.
     *
     * @return array{number: string, title: string, body: string|null, missing: string|null, byPerson: bool}
     */
    private function parties(?IdentityDocumentsData $documents, EmploymentContract $contract, string $name, ?WorkCenterProfile $center, ?CarbonImmutable $startOn): array
    {
        $curp = $documents?->curp;
        $rfc = $documents?->rfc;
        $marital = $contract->marital_status;
        $nationality = $contract->nationality;
        $address = $contract->address;
        $owed = array_keys(array_filter([
            'la CURP' => $curp === null, 'el RFC' => $rfc === null, 'el estado civil' => $marital === null, 'la nacionalidad' => $nationality === null, 'el domicilio' => $address === null,
        ]));

        if ($curp === null || $rfc === null || $marital === null || $nationality === null || $address === null) {
            return ['number' => 'I', 'title' => 'Datos de las partes', 'body' => null, 'missing' => self::listed($owed).' de '.$name, 'byPerson' => true];
        }

        if ($center === null) {
            return self::fraction('I', 'Datos de las partes', null, 'el centro de trabajo');
        }

        $status = mb_strtolower(MaritalStatus::tryFrom($marital)?->label() ?? $marital);

        return self::fraction('I', 'Datos de las partes', "Trabajador: {$name}, de nacionalidad ".mb_strtolower($nationality).', '.self::age($curp, $startOn).self::sex($curp)."{$status}, CURP {$curp}, RFC {$rfc}, con domicilio en "
            .self::sentence($address)." Patrón: {$center->legalName}, RFC {$center->rfc}, con domicilio en ".self::sentence($center->address), '');
    }

    /**
     * Fraction II: the kind of contract, from when (and until when, when it ends on a day) and its probation.
     *
     * @return array{number: string, title: string, body: string|null, missing: string|null, byPerson: bool}
     */
    private static function duration(EmploymentContract $contract, ?HiredOfferData $offer, ?string $type, ?CarbonImmutable $startOn): array
    {
        $endsOn = $contract->ends_on;

        if ($type === null || (in_array($type, self::WITH_END, true) && $endsOn === null)) {
            return self::fraction('II', 'Duración', null, $type === null ? 'el tipo de contrato' : 'la fecha de término');
        }

        $probation = $contract->probation_days ?? $offer->probationDays ?? 0;
        $when = match (true) { // @pest-mutate-ignore: TrueToFalse
            $startOn === null => '',
            $endsOn !== null && in_array($type, self::WITH_END, true) => ', del '.self::date($startOn).' al '.self::date($endsOn),
            default => ', a partir del '.self::date($startOn),
        };

        return self::fraction('II', 'Duración', self::typeLabel($type).$when.', '.($probation === 0 ? 'sin periodo de prueba.' : "con un periodo de prueba de {$probation} ".($probation === 1 ? 'día' : 'días').' (art. 39-A).'), '');
    }

    /** @return array{number: string, title: string, body: string|null, missing: string|null, byPerson: bool} */
    private static function salary(EmploymentContract $contract, ?HiredOfferData $offer): array
    {
        $cents = $contract->salary_cents ?? $offer?->salaryCents;
        $unit = $contract->salary_unit ?? $offer?->salaryUnit;

        return self::fraction('VI', 'Salario', $cents === null || $unit === null ? null : Mxn::withCode($cents).' '.(self::UNITS[$unit] ?? $unit).'.', 'el salario');
    }

    /** @return array{number: string, title: string, body: string|null, missing: string|null, byPerson: bool} */
    private static function payment(EmploymentContract $contract): array
    {
        $day = $contract->pay_day;
        $place = $contract->pay_place;
        $missing = match (true) { // @pest-mutate-ignore: TrueToFalse
            $day === null && $place === null => 'el día y el lugar de pago',
            $day === null => 'el día de pago',
            default => 'el lugar de pago',
        };

        return self::fraction('VII', 'Día y lugar de pago', $day === null || $place === null ? null : "{$day}, ".self::sentence($place), $missing);
    }

    /** @return array{number: string, title: string, body: string|null, missing: string|null, byPerson: bool} */
    private static function beneficiaries(EmploymentContract $contract, string $name): array
    {
        $people = $contract->beneficiaries ?? [];
        $named = array_map(fn (array $one): string => "{$one['name']} (".mb_strtolower($one['relationship'])."), {$one['percent']} %", $people);

        return $people === []
            ? ['number' => 'X', 'title' => 'Beneficiarios', 'body' => null, 'missing' => "los beneficiarios de {$name}", 'byPerson' => true]
            : self::fraction('X', 'Beneficiarios', 'Para el pago de los salarios y las prestaciones pendientes en caso de fallecimiento (art. 501): '.implode('; ', $named).'.', '');
    }

    /**
     * A fraction with its text, or, without one, with what it misses (that RH writes).
     *
     * @return array{number: string, title: string, body: string|null, missing: string|null, byPerson: bool}
     */
    private static function fraction(string $number, string $title, ?string $body, string $missing): array
    {
        return ['number' => $number, 'title' => $title, 'body' => $body, 'missing' => $body === null ? $missing : null, 'byPerson' => false];
    }

    /** «de 69 años, » on the first day, from the birth date in the CURP (its 17th character: a digit before 2000). */
    private static function age(string $curp, ?CarbonImmutable $on): string
    {
        $century = ctype_digit(substr($curp, 16, 1)) ? '19' : '20';
        $born = CarbonImmutable::parse($century.substr($curp, 4, 6));
        $on ??= CarbonImmutable::today();
        $years = $on->year - $born->year - ($on->format('md') < $born->format('md') ? 1 : 0);

        return "de {$years} años, ";
    }

    /** «hombre, », as the 11th character of the CURP says it. */
    private static function sex(string $curp): string
    {
        $sex = self::SEXES[substr($curp, 10, 1)] ?? null;

        return $sex === null ? '' : "{$sex}, ";
    }

    /** @param  list<string>  $parts */
    private static function listed(array $parts): string
    {
        return count($parts) < 2 ? implode('', $parts) : implode(', ', array_slice($parts, 0, -1)).' y '.end($parts);
    }

    /** The text as a sentence: one final period, never two. */
    private static function sentence(string $text): string
    {
        return rtrim(trim($text), '.').'.';
    }

    private static function date(CarbonImmutable $date): string
    {
        return $date->translatedFormat('j \d\e F \d\e Y');
    }
}
