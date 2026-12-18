<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Http\Controllers\MyRecordController;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Support\AuthorityPdf;
use App\Modules\Attendance\Support\MyRecord;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Enums\EntryVia;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Log;
use Smalot\PdfParser\Parser;

mutates(MyRecordController::class, MyRecord::class, AuthorityPdf::class);

// «Mi registro» (Disposiciones de la STPS, Séptima V and Sexta; board «Asistencia — 2026-12-16», 5): from «Mi semana» the
// person downloads their own record as a PDF, as the authority reads it, for this week, last month or the last 12 months.
// Only with a session opened with their key; never where a mark was taken nor from which device.

beforeEach(function (): void {
    // Wednesday 10 February 2027, noon in Mexico City.
    $this->travelTo(CarbonImmutable::parse('2027-02-10 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'legal_name' => 'Autopartes Acme, S.A. de C.V.', 'trade_name' => 'Acme', 'rfc' => 'AAC010101AB1', 'employer_registration' => 'Y5412345101']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López', 'job_title' => 'Operadora']);
    $this->key = WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
});

/** A day of `$person` in `$center`, from 08:00 to 17:00 of Mexico City, with where each mark was taken. */
function recordDay(Employee $person, WorkCenter $center, string $date): void
{
    foreach ([[MarkType::Start, '08:00'], [MarkType::End, '17:00']] as [$type, $time]) {
        AttendanceMark::factory()->create([
            'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $center->id, 'type' => $type,
            'marked_at' => CarbonImmutable::parse("{$date} {$time}", 'America/Mexico_City')->utc(), 'latitude' => '19.432712', 'longitude' => '-99.133298',
            'credential_id' => WorkerCredential::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id])->id,
        ]);
    }
}

/** The text of the PDF the person downloads for `$period`. */
function myRecordText(string $period): string
{
    $response = test()->get(route('attendance.device.week.record', ['acme', 'period' => $period]))->assertOk();

    return (new Parser)->parseContent((string) $response->getContent())->getText();
}

it('lives at /me/{company}/week/record', function (): void {
    expect(route('attendance.device.week.record', ['acme', 'period' => 'week'], absolute: false))->toBe('/me/acme/week/record?period=week');
});

it('downloads the person\'s own record as the authority reads it, with no position, kept by no cache', function (): void {
    resolve(IdentityDocuments::class)->record($this->ana->id, new IdentityDocumentsData('HEGG560427MVZRRL04', null, null));
    recordDay($this->ana, $this->plant, '2027-02-08');
    $bruno = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Bruno Salas']);
    recordDay($bruno, $this->plant, '2027-02-08');
    Log::spy();
    enteredAs($this->ana->id, EntryVia::Key, $this->key->id);

    $response = $this->get(route('attendance.device.week.record', ['acme', 'period' => 'week']))->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename=mi-registro-2027-02-08-al-2027-02-14.pdf');
    $text = (new Parser)->parseContent((string) $response->getContent())->getText();

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($text)->toContain('Registro electrónico de la jornada laboral')
        ->and($text)->toContain('8 feb 2027 al')
        ->and($text)->toContain('14 feb 2027')
        ->and($text)->toContain('Autopartes Acme, S.A. de C.V.')
        ->and($text)->toContain('AAC010101AB1 · Y54-12345-10-1')
        ->and($text)->toContain('Planta Norte')
        ->and($text)->toContain('Ana López')
        ->and($text)->toContain('HEGG560427MVZRRL04')
        ->and($text)->toContain('08:00')
        ->and($text)->toContain('17:00')
        // Only theirs: never a coworker.
        ->and($text)->not->toContain('Bruno Salas')
        ->and($text)->not->toContain('19.432712')
        ->and($text)->not->toContain('-99.133298');
    Log::shouldHaveReceived('info')->with('attendance.my_record_downloaded', ['employee_id' => $this->ana->id, 'period' => 'week', 'centers' => 1])->once();
});

it('covers this week, last month or the last 12 months, in the zone of the person\'s center', function (string $period, string $from, string $to, array $in, array $out): void {
    foreach ([...$in, ...$out] as $date) {
        recordDay($this->ana, $this->plant, $date);
    }
    enteredAs($this->ana->id, EntryVia::Key, $this->key->id);

    $text = myRecordText($period);

    // A day as the sheet writes it: «lun 8 feb».
    $day = fn (string $date): string => str_replace('.', '', CarbonImmutable::parse($date)->settings(['locale' => 'es'])->translatedFormat('D j M'));

    expect($text)->toContain("{$from} al ")->toContain(" {$to}");
    foreach ($in as $date) {
        expect($text)->toContain($day($date));
    }
    foreach ($out as $date) {
        expect($text)->not->toContain($day($date));
    }
})->with([
    'this week' => ['week', '8 feb 2027', '14 feb 2027', ['2027-02-08'], ['2027-02-05']],
    'last month' => ['last_month', '1 ene 2027', '31 ene 2027', ['2027-01-04', '2027-01-29'], ['2026-12-28', '2027-02-08']],
    'the last 12 months' => ['year', '11 feb 2026', '10 feb 2027', ['2026-02-11', '2027-02-08'], ['2026-02-09']],
]);

it('gives each center the person marked in its own part, with its own employer registration', function (): void {
    $warehouse = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Almacén Sur', 'employer_registration' => 'B1234567890']);
    recordDay($this->ana, $warehouse, '2027-01-11');
    recordDay($this->ana, $this->plant, '2027-01-18');
    enteredAs($this->ana->id, EntryVia::Key, $this->key->id);
    Log::spy();

    $text = myRecordText('last_month');

    expect($text)->toContain('Planta Norte')
        ->and($text)->toContain('AAC010101AB1 · Y54-12345-10-1')
        ->and($text)->toContain('Almacén Sur')
        ->and($text)->toContain('AAC010101AB1 · B12-34567-89-0')
        // Once in each center's part, and once as who generated it.
        ->and(substr_count($text, 'Ana López'))->toBe(3);
    Log::shouldHaveReceived('info')->with('attendance.my_record_downloaded', ['employee_id' => $this->ana->id, 'period' => 'last_month', 'centers' => 2])->once();
});

it('downloads a period with nothing marked as a sheet that says so', function (): void {
    enteredAs($this->ana->id, EntryVia::Key, $this->key->id);

    expect(myRecordText('week'))->toContain('Planta Norte');
});

it('is only for a session opened with the person\'s key, and asks for a period it knows', function (): void {
    $this->get(route('attendance.device.week.record', ['acme', 'period' => 'week']))->assertForbidden();

    enteredAs($this->ana->id, EntryVia::IssuedLink);
    $this->get(route('attendance.device.week.record', ['acme', 'period' => 'week']))->assertForbidden();

    enteredAs($this->ana->id, EntryVia::Key, $this->key->id);
    $this->get(route('attendance.device.week.record', ['acme', 'period' => 'forever']))->assertNotFound();
    $this->get(route('attendance.device.week.record', 'acme'))->assertNotFound();
});

it('never gives one company\'s person a record in another company', function (): void {
    Tenant::factory()->create(['slug' => 'globex']);
    enteredAs($this->ana->id, EntryVia::Key, $this->key->id);

    $this->get(route('attendance.device.week.record', ['globex', 'period' => 'week']))->assertForbidden();
});

it('gives «Mi semana» where to download the record and each period with what it covers, in the zone of the company', function (): void {
    $this->get(route('attendance.device.week.show', 'acme'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('attendance/week')
            ->where('record.url', route('attendance.device.week.record', 'acme'))
            ->where('record.periods', [
                ['value' => 'week', 'label' => 'Esta semana', 'hint' => 'Del 8 al 14 de febrero'],
                ['value' => 'last_month', 'label' => 'El mes pasado', 'hint' => 'Enero de 2027'],
                ['value' => 'year', 'label' => 'Los últimos 12 meses', 'hint' => 'Hasta 12 meses atrás'],
            ]));
});

it('says a week across two months with both of them', function (string $today, string $hint): void {
    expect(MyRecord::choices(CarbonImmutable::parse($today, 'America/Mexico_City'))[0]['hint'])->toBe($hint);
})->with([
    'two months' => ['2026-12-02 10:00', 'Del 30 de noviembre al 6 de diciembre'],
    'two years' => ['2026-12-30 23:59', 'Del 28 de diciembre al 3 de enero'],
    'one month, on its Sunday' => ['2027-02-14 23:59', 'Del 8 al 14 de febrero'],
]);
