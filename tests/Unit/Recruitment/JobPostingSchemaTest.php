<?php

declare(strict_types=1);

use App\Modules\Recruitment\Enums\EmploymentType;
use App\Modules\Recruitment\Enums\WorkMode;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\JobPostingSchema;
use App\Modules\Recruitment\Support\PublicVacancy;
use App\Modules\Recruitment\Support\VacancyPlace;
use App\Modules\Tenancy\Data\CompanyLogo;
use App\Modules\Tenancy\Data\CompanySummary;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

mutates(JobPostingSchema::class, PublicVacancy::class);

const POSTING_URL = 'https://humetria.test/empleos/acme/tecnico';

/** A vacancy as its public page reads it, never saved: the schema reads nothing from the database. */
function postingOf(array $attributes = [], ?VacancyPlace $place = null, ?CompanySummary $company = null): PublicVacancy
{
    $vacancy = Vacancy::factory()->make([
        'id' => '9b2f6a52-6f0e-4c35-9a0b-0e4f6d1c2a10',
        'tenant_id' => 'tenant',
        'title' => 'Técnico de mantenimiento eléctrico',
        'work_mode' => WorkMode::Onsite,
        'employment_type' => EmploymentType::FullTime,
        'salary_min_cents' => 1_800_050,
        'salary_max_cents' => 2_200_000,
        'salary_unit' => 'MONTH',
        'description' => 'Mantenga los tableros <script>alert(1)</script>.',
        'daily_tasks' => ['Revisar tableros.'],
        'benefits' => ['Vales de despensa'],
        'published_at' => CarbonImmutable::parse('2026-10-28 15:00:00'),
        ...$attributes,
    ]);

    return new PublicVacancy(
        $vacancy,
        $company ?? new CompanySummary('tenant', 'Acme Industrial', 'acme', false),
        $place,
        ['Constancia DC-3'],
        ['Manejo de PLC'],
        'No discriminamos.',
        POSTING_URL,
        'https://humetria.test/empleos/acme',
    );
}

function plantPlace(): VacancyPlace
{
    return new VacancyPlace('CEDIS Escobedo', 'General Escobedo', 'Nuevo León', '66050', 'Av. Las Torres 1200', null, null);
}

it('JSON-LD has every required property and baseSalary', function (): void {
    $schema = JobPostingSchema::for(postingOf(place: plantPlace()));

    expect($schema)->toMatchArray([
        '@context' => 'https://schema.org',
        '@type' => 'JobPosting',
        'title' => 'Técnico de mantenimiento eléctrico',
        'datePosted' => '2026-10-28',
        'url' => POSTING_URL,
        'hiringOrganization' => ['@type' => 'Organization', 'name' => 'Acme Industrial'],
        'jobLocation' => [
            '@type' => 'Place',
            'name' => 'CEDIS Escobedo',
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => 'Av. Las Torres 1200',
                'addressLocality' => 'General Escobedo',
                'addressRegion' => 'Nuevo León',
                'postalCode' => '66050',
                'addressCountry' => 'MX',
            ],
        ],
        'employmentType' => 'FULL_TIME',
        'baseSalary' => [
            '@type' => 'MonetaryAmount',
            'currency' => 'MXN',
            'value' => ['@type' => 'QuantitativeValue', 'minValue' => 18000.5, 'maxValue' => 22000, 'unitText' => 'MONTH'],
        ],
        'identifier' => ['@type' => 'PropertyValue', 'name' => 'Acme Industrial', 'value' => '9b2f6a52-6f0e-4c35-9a0b-0e4f6d1c2a10'],
        'directApply' => true,
    ])->and($schema)->not->toHaveKeys(['jobLocationType', 'applicantLocationRequirements', 'validThrough']);
});

it('writes the description as HTML from escaped text: summary, tasks, requirements, benefits and the statement', function (): void {
    $description = JobPostingSchema::for(postingOf(place: plantPlace()))['description'];

    expect($description)->toBe(
        '<p>Mantenga los tableros &lt;script&gt;alert(1)&lt;/script&gt;.</p>'
        .'<p>Lo que hará día a día:</p><ul><li>Revisar tableros.</li></ul>'
        .'<p>Indispensable:</p><ul><li>Constancia DC-3</li></ul>'
        .'<p>Deseable:</p><ul><li>Manejo de PLC</li></ul>'
        .'<p>Prestaciones:</p><ul><li>Vales de despensa</li></ul>'
        .'<p>No discriminamos.</p>',
    );
});

it('a remote vacancy is TELECOMMUTE from Mexico, without a place', function (): void {
    $schema = JobPostingSchema::for(postingOf(['work_mode' => WorkMode::Remote], plantPlace()));

    expect($schema['jobLocationType'])->toBe('TELECOMMUTE')
        ->and($schema['applicantLocationRequirements'])->toBe(['@type' => 'Country', 'name' => 'México'])
        ->and($schema)->not->toHaveKey('jobLocation');
});

it('names the place of a remote vacancy as anywhere in Mexico, whatever its center', function (): void {
    expect(postingOf(['work_mode' => WorkMode::Remote], plantPlace())->placeName())->toBe('Desde cualquier lugar de México');
});

it('places an onsite vacancy without a center in Mexico, and a center without a public address without its street', function (): void {
    expect(JobPostingSchema::for(postingOf())['jobLocation'])->toBe(['@type' => 'Place', 'address' => ['@type' => 'PostalAddress', 'addressCountry' => 'MX']])
        ->and(JobPostingSchema::for(postingOf(place: new VacancyPlace('Planta', 'Apodaca', 'Nuevo León', '66600', null, null, null)))['jobLocation']['address'])
        ->toBe(['@type' => 'PostalAddress', 'addressLocality' => 'Apodaca', 'addressRegion' => 'Nuevo León', 'postalCode' => '66600', 'addressCountry' => 'MX']);
});

it('names the company logo, and leaves out what the vacancy does not say', function (): void {
    $company = new CompanySummary('tenant', 'Acme Industrial', 'acme', false, new CompanyLogo('https://humetria.test/storage/logo.png', 120, 40));
    $schema = JobPostingSchema::for(postingOf(['employment_type' => null, 'daily_tasks' => [], 'benefits' => []], company: $company));

    expect($schema['hiringOrganization']['logo'])->toBe('https://humetria.test/storage/logo.png')
        ->and($schema)->not->toHaveKey('employmentType')
        ->and($schema['description'])->not->toContain('día a día')->not->toContain('Prestaciones');
});

it('names every type of contract and every salary unit the panel offers', function (string $type, string $unit, string $contract, string $per): void {
    $posting = postingOf(['contract_type' => $type, 'probation_days' => null, 'salary_unit' => $unit]);

    expect($posting->contract())->toBe($contract)->and($posting->salaryUnit())->toBe($per);
})->with([
    ['indefinite', 'MONTH', 'Por tiempo indeterminado', 'al mes'],
    ['fixed_term', 'DAY', 'Por tiempo determinado', 'al día'],
    ['specific_work', 'HOUR', 'Por obra determinada', 'por hora'],
    ['seasonal', 'MONTH', 'De temporada', 'al mes'],
    ['initial_training', 'MONTH', 'De capacitación inicial', 'al mes'],
]);
