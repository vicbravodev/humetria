<?php

declare(strict_types=1);

use App\Modules\Attendance\Actions\AcceptAgreement;
use App\Modules\Attendance\Exceptions\AgreementOutdated;
use App\Modules\Attendance\Models\AgreementAcceptance;
use App\Modules\Attendance\Models\AttendanceAgreement;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Support\AgreementStatus;
use App\Modules\Attendance\Support\CurrentAgreement;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

mutates(CurrentAgreement::class, AcceptAgreement::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
});

it('writes version 1 of the agreement on first use, in plain words, with what is recorded, who sees it and for how long', function (): void {
    $agreement = resolve(CurrentAgreement::class)->get();

    expect($agreement)->version->toBe(1)->tenant_id->toBe($this->tenant->id)
        ->and($agreement->body)
        ->toContain('inicio')->toContain('fin')->toContain('pausas')
        ->toContain('coordenadas')->toContain('solo en el momento en que usted marca')
        ->toContain('Recursos Humanos')
        ->toContain('corrección')
        ->toContain('12 meses')
        ->toContain('prueba plena')->toContain('132, fracción XXXIV')
        ->and(resolve(CurrentAgreement::class)->get()->id)->toBe($agreement->id)
        ->and(AttendanceAgreement::query()->count())->toBe(1);
});

it('tells that in a center in the field the location is kept even outside every zone, and only when marking', function (): void {
    expect(resolve(CurrentAgreement::class)->get()->body)
        ->toContain('Si su centro de trabajo marca en campo, la ubicación se guarda aunque usted marque fuera de las zonas del centro')
        ->toContain('Nunca se toma su ubicación en otro momento ni en segundo plano');
});

it('tells that the location of each mark is erased when the retention ends, and the rest of the mark stays (criterios 3.4 and 7.1)', function (): void {
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'retention_months' => 18]);

    expect(resolve(CurrentAgreement::class)->get()->body)
        ->toContain('Cuánto tiempo se guarda. Durante su relación de trabajo y 18 meses después. La ubicación de cada marca se borra 18 meses después de la marca; la hora, el tipo y la forma en que marcó se conservan.');
});

it('tells that a mark made with a connection takes the server\'s time and one made without takes the time the person gives, bounded and reviewed (criterio 5.1)', function (): void {
    expect(resolve(CurrentAgreement::class)->get()->body)
        ->not->toContain('La hora la pone el servidor, no su teléfono.')
        ->toContain('En una marca hecha con conexión, la hora la pone el servidor.')
        ->toContain('En una marca hecha sin conexión, la hora que usted indica se acota con lo que el servidor sí puede comprobar y la revisa Recursos Humanos.');
});

it('tells the way to mark at the center\'s tablet with a badge and a PIN, what it keeps and how its week is answered there (criterio 5.1, enmienda D)', function (): void {
    expect(resolve(CurrentAgreement::class)->get()->body)
        ->toContain('Cómo se registra. Usted registra el inicio y el fin de su jornada, y el inicio y el fin de sus pausas, con su dispositivo y su huella, su rostro o el PIN de su teléfono.')
        ->not->toContain('con este dispositivo')
        ->toContain('Si no usa teléfono, puede registrar en la tableta de su centro de trabajo con su gafete y un PIN de seis números que usted elige. No preste su gafete ni diga su PIN.')
        ->toContain('Cada semana usted revisa su registro y lo confirma u objeta. Quien registra en la tableta confirma u objeta ahí su semana.');
});

it('tells that the reason to return to work after the end of the day is kept and HR sees it, as a new version that whoever accepted the previous one signs again (criterio 5.2, v0.18)', function (): void {
    $sentence = 'Si después de marcar su salida regresa a trabajar el mismo día, se guarda el motivo que usted escriba; lo ve Recursos Humanos.';
    $ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $previous = AttendanceAgreement::query()->create([
        'tenant_id' => $this->tenant->id,
        'version' => 1,
        'body' => implode("\n\n", [
            'Qué se guarda. El tipo de marca, la hora y la ubicación: las coordenadas, su precisión y la zona del centro de trabajo donde marcó, tomadas solo en el momento en que usted marca. Si su centro de trabajo marca en campo, la ubicación se guarda aunque usted marque fuera de las zonas del centro. Nunca se toma su ubicación en otro momento ni en segundo plano. En la tableta no se toma su ubicación; se guarda en qué pantalla marcó.',
        ]),
    ]);
    AgreementAcceptance::query()->create(['tenant_id' => $this->tenant->id, 'agreement_id' => $previous->id, 'employee_id' => $ana->id, 'credential_id' => WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $ana->id])->id, 'accepted_at' => now()]);

    $current = resolve(CurrentAgreement::class)->get();

    expect($current->body)->toContain('Nunca se toma su ubicación en otro momento ni en segundo plano. ')
        ->toContain($sentence."\n\n")
        ->and($current)->version->toBe(2)
        ->and(resolve(AgreementStatus::class)->accepted($ana->id))->toBeFalse();
});

it('tells that no mark goes without a location but at remote work, and that the tablet keeps its own, never the person\'s (criterio 3.4, v0.19)', function (): void {
    expect(resolve(CurrentAgreement::class)->get()->body)
        ->not->toContain('En la tableta no se toma su ubicación')
        ->toContain('En la tableta se guarda en qué pantalla marcó y la ubicación de la tableta en ese momento, nunca la de su teléfono.')
        ->toContain('Sin ubicación no se registra la marca, salvo en teletrabajo, donde no se toma.');
});

it('publishes a new version when the text changes, and whoever accepted the old one has to accept again', function (): void {
    $ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $old = AttendanceAgreement::query()->create([
        'tenant_id' => $this->tenant->id,
        'version' => 1,
        'body' => implode("\n\n", [
            'Cómo se registra. Usted registra el inicio y el fin de su jornada, y el inicio y el fin de sus pausas, con este dispositivo y su huella, su rostro o el PIN de su teléfono. La hora la pone el servidor, no su teléfono.',
        ]),
    ]);
    AgreementAcceptance::query()->create(['tenant_id' => $this->tenant->id, 'agreement_id' => $old->id, 'employee_id' => $ana->id, 'credential_id' => WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $ana->id])->id, 'accepted_at' => now()]);

    $current = resolve(CurrentAgreement::class)->get();

    expect($current)->version->toBe(2)->and($current->id)->not->toBe($old->id)
        ->and(resolve(AgreementStatus::class)->accepted($ana->id))->toBeFalse();
});

it('says the retention of the company\'s policy, and writes a new version when it changes, keeping the old one', function (): void {
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'retention_months' => 24]);
    $first = resolve(CurrentAgreement::class)->get();

    AttendancePolicy::query()->sole()->update(['retention_months' => 36]);
    $second = resolve(CurrentAgreement::class)->get();

    expect($first)->version->toBe(1)->body->toContain('24 meses')
        ->and($second)->version->toBe(2)->body->toContain('36 meses')
        ->and($first->fresh())->body->toContain('24 meses');
});

it('keeps each company\'s own agreement', function (): void {
    $mine = resolve(CurrentAgreement::class)->get();
    workIn(Tenant::factory()->create());

    expect(resolve(CurrentAgreement::class)->get())->version->toBe(1)->id->not->toBe($mine->id);
});

it('records that a person accepted the current version, on a device, and when, logging ids only', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-07 15:00:00', 'UTC'));
    $ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $credentialId = WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $ana->id])->id;
    Log::spy();

    $acceptance = resolve(AcceptAgreement::class)->handle($ana->id, $credentialId, 1);

    expect($acceptance)->employee_id->toBe($ana->id)->credential_id->toBe($credentialId)->tenant_id->toBe($this->tenant->id)
        ->and($acceptance->agreement_id)->toBe(AttendanceAgreement::query()->sole()->id)
        ->and($acceptance->accepted_at->toIso8601String())->toBe('2026-11-07T15:00:00+00:00');
    Log::shouldHaveReceived('info')->with('attendance.agreement_accepted', ['acceptance_id' => $acceptance->id, 'employee_id' => $ana->id, 'key_id' => $credentialId, 'version' => 1]);
});

it('does not record an acceptance of a version that is no longer the current one', function (): void {
    $ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'retention_months' => 24]);
    resolve(CurrentAgreement::class)->get();
    AttendancePolicy::query()->sole()->update(['retention_months' => 36]);

    expect(fn () => resolve(AcceptAgreement::class)->handle($ana->id, WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $ana->id])->id, 1))->toThrow(AgreementOutdated::class)
        ->and(fn () => resolve(AcceptAgreement::class)->handle($ana->id, WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $ana->id])->id, 3))->toThrow(AgreementOutdated::class)
        ->and(AgreementAcceptance::query()->count())->toBe(0)
        ->and(resolve(AcceptAgreement::class)->handle($ana->id, WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $ana->id])->id, 2)->agreement_id)->toBe(AttendanceAgreement::query()->where('version', 2)->sole()->id);
});

it('never changes nor deletes the text a person accepted, nor the acceptance', function (string $sql): void {
    $ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    resolve(AcceptAgreement::class)->handle($ana->id, WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $ana->id])->id, 1);

    expect(fn () => DB::statement($sql))->toThrow(QueryException::class, 'append-only');
})->with([
    'edit the text' => ["UPDATE attendance_agreements SET body = 'otro'"],
    'delete the text' => ['DELETE FROM attendance_agreements'],
    'edit an acceptance' => ['UPDATE attendance_agreement_acceptances SET accepted_at = now()'],
    'delete an acceptance' => ['DELETE FROM attendance_agreement_acceptances'],
]);

it('keeps the first acceptance when a person accepts the same version again', function (): void {
    $ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $first = resolve(AcceptAgreement::class)->handle($ana->id, WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $ana->id])->id, 1);

    $again = resolve(AcceptAgreement::class)->handle($ana->id, WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $ana->id])->id, 1);

    expect($again->id)->toBe($first->id)->and(AgreementAcceptance::query()->count())->toBe(1);
});
