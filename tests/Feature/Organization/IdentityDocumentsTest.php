<?php

declare(strict_types=1);

use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Support\EloquentIdentityDocuments;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

mutates(EloquentIdentityDocuments::class);

const IDENTITY_CURP = 'HEGG560427MVZRRL04';
const IDENTITY_RFC = 'HEGG560427AB1';
const IDENTITY_NSS = '12345678903';

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'gender' => null]);
    $this->documents = resolve(IdentityDocuments::class);
});

it('stores the documents encrypted, normalized, and reads them back', function (): void {
    $outcome = $this->documents->record($this->ana->id, new IdentityDocumentsData(' hegg560427mvzrrl04 ', 'hegg560427ab1', '123-4567-890-3'));

    $raw = DB::table('employees')->where('id', $this->ana->id)->first(['curp', 'rfc', 'nss', 'curp_hash']);

    expect($outcome->status)->toBe('saved')
        ->and($outcome->field)->toBeNull()
        ->and($raw->curp)->not->toBe(IDENTITY_CURP)->not->toContain(IDENTITY_CURP)
        ->and($raw->rfc)->not->toContain(IDENTITY_RFC)
        ->and($raw->nss)->not->toContain(IDENTITY_NSS)
        ->and($raw->curp_hash)->toBe(hash_hmac('sha256', IDENTITY_CURP, config()->string('app.key')))
        ->and($this->documents->for($this->ana->id))->toEqual(new IdentityDocumentsData(IDENTITY_CURP, IDENTITY_RFC, IDENTITY_NSS));
});

it('records only what it is given and leaves the rest as it was', function (): void {
    $this->documents->record($this->ana->id, new IdentityDocumentsData(IDENTITY_CURP, null, null));
    $this->documents->record($this->ana->id, new IdentityDocumentsData(null, null, IDENTITY_NSS));

    expect($this->documents->for($this->ana->id))->toEqual(new IdentityDocumentsData(IDENTITY_CURP, null, IDENTITY_NSS));
});

it('does nothing when it is given nothing', function (): void {
    Log::spy();

    $outcome = $this->documents->record($this->ana->id, new IdentityDocumentsData(null, null, null));

    expect($outcome->status)->toBe('saved')
        ->and($this->documents->for($this->ana->id))->toEqual(new IdentityDocumentsData(null, null, null));
    Log::shouldNotHaveReceived('info');
});

it('fills the gender from the CURP only when the person has none', function (): void {
    $this->documents->record($this->ana->id, new IdentityDocumentsData(IDENTITY_CURP, null, null));
    $luis = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'gender' => Gender::Male]);
    $this->documents->record($luis->id, new IdentityDocumentsData('GODE561231HDFRRN00', null, null));
    $ale = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'gender' => Gender::Other]);
    $this->documents->record($ale->id, new IdentityDocumentsData('MAGA850704MNERRN06', null, null));

    expect($this->ana->refresh()->gender)->toBe(Gender::Female)
        ->and($luis->refresh()->gender)->toBe(Gender::Male)
        ->and($ale->refresh()->gender)->toBe(Gender::Other);
});

it('returns duplicate on the field another person of the company already has, and keeps nothing', function (string $field): void {
    $values = ['curp' => IDENTITY_CURP, 'rfc' => IDENTITY_RFC, 'nss' => IDENTITY_NSS];
    $this->documents->record($this->ana->id, new IdentityDocumentsData(...[...['curp' => null, 'rfc' => null, 'nss' => null], $field => $values[$field]]));
    $luis = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'gender' => null]);

    $outcome = $this->documents->record($luis->id, new IdentityDocumentsData(...[...['curp' => 'GODE561231HDFRRN00', 'rfc' => 'GODE561231XY9', 'nss' => '09876543217'], $field => $values[$field]]));

    expect($outcome->status)->toBe('duplicate')
        ->and($outcome->field)->toBe($field)
        ->and($this->documents->for($luis->id))->toEqual(new IdentityDocumentsData(null, null, null))
        ->and($luis->refresh()->gender)->toBeNull();
})->with(['curp', 'rfc', 'nss']);

it('allows the same documents in another company', function (): void {
    $this->documents->record($this->ana->id, new IdentityDocumentsData(IDENTITY_CURP, IDENTITY_RFC, IDENTITY_NSS));
    $other = Tenant::factory()->create();
    workIn($other);
    $twin = EmployeeFactory::new()->create(['tenant_id' => $other->id]);

    expect($this->documents->record($twin->id, new IdentityDocumentsData(IDENTITY_CURP, IDENTITY_RFC, IDENTITY_NSS))->status)->toBe('saved');
});

it('returns invalid on the first field that is not well formed, and saves nothing', function (string $curp, string $rfc, string $nss, string $field): void {
    $outcome = $this->documents->record($this->ana->id, new IdentityDocumentsData($curp, $rfc, $nss));

    expect($outcome->status)->toBe('invalid')
        ->and($outcome->field)->toBe($field)
        ->and($this->documents->for($this->ana->id))->toEqual(new IdentityDocumentsData(null, null, null))
        ->and($this->ana->refresh()->gender)->toBeNull();
})->with([
    'NSS' => [IDENTITY_CURP, IDENTITY_RFC, '12345678904', 'nss'],
    'RFC' => [IDENTITY_CURP, 'HEG560427AB1', IDENTITY_NSS, 'rfc'],
    'CURP' => ['HEGG560427MVZRRL05', IDENTITY_RFC, IDENTITY_NSS, 'curp'],
]);

it('does not let a company record on, or read, a person of another', function (): void {
    $foreign = EmployeeFactory::new()->create(['tenant_id' => Tenant::factory()->create()->id, 'gender' => null]);

    $outcome = $this->documents->record($foreign->id, new IdentityDocumentsData(IDENTITY_CURP, IDENTITY_RFC, IDENTITY_NSS));

    $stored = Employee::query()->withoutGlobalScopes()->findOrFail($foreign->id);
    expect($outcome->status)->toBe('invalid')
        ->and($outcome->field)->toBeNull()
        ->and($stored->curp)->toBeNull()
        ->and($stored->gender)->toBeNull()
        ->and($this->documents->for($foreign->id))->toBeNull();
});

it('writes organization.identity_recorded with what was recorded, never the values', function (): void {
    Log::spy();

    $this->documents->record($this->ana->id, new IdentityDocumentsData(IDENTITY_CURP, null, IDENTITY_NSS));

    Log::shouldHaveReceived('info')->once()->withArgs(fn (string $message, array $context): bool => $message === 'organization.identity_recorded'
        && $context === ['employee_id' => $this->ana->id, 'fields' => ['curp', 'nss'], 'gender_filled' => true]);
});

it('takes spaces, dots and dashes out of an NSS, and refuses anything else in it', function (string $nss): void {
    $outcome = $this->documents->record($this->ana->id, new IdentityDocumentsData(null, null, $nss));

    expect($outcome->status)->toBe('invalid')
        ->and($outcome->field)->toBe('nss')
        ->and($this->documents->for($this->ana->id))->toEqual(new IdentityDocumentsData(null, null, null));
})->with(['a letter inside' => '1234567890A3', 'a word before' => 'NSS 12345678903', 'a slash' => '1234567890/3']);

it('takes an NSS written with separators', function (): void {
    $this->documents->record($this->ana->id, new IdentityDocumentsData(null, null, ' 12 34.5678-9 03 '));

    expect($this->documents->for($this->ana->id)?->nss)->toBe(IDENTITY_NSS);
});

it('records on no one when the id is not a UUID', function (): void {
    $outcome = $this->documents->record('not-a-uuid', new IdentityDocumentsData(IDENTITY_CURP, null, null));

    expect($outcome->status)->toBe('invalid')
        ->and($outcome->field)->toBeNull();
});

it('reads no one when the id is not a UUID', function (): void {
    expect($this->documents->for('not-a-uuid'))->toBeNull();
});

it('reads the CURP of many people of the company in one query, by person, leaving out who has none and anyone of another company', function (): void {
    $luis = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $eva = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $this->documents->record($this->ana->id, new IdentityDocumentsData(IDENTITY_CURP, null, null));
    $this->documents->record($luis->id, new IdentityDocumentsData('GODE561231HDFRRN00', null, null));
    $this->documents->record($eva->id, new IdentityDocumentsData(null, IDENTITY_RFC, null));
    $outsider = EmployeeFactory::new()->create(['tenant_id' => Tenant::factory()->create()->id]);
    DB::table('employees')->where('id', $outsider->id)->update(['curp' => encrypt('MAPE800101MDFRRS02', false)]);

    DB::enableQueryLog();
    $curps = $this->documents->curps([$this->ana->id, $luis->id, $eva->id, $outsider->id, 'not-a-uuid']);

    expect($curps)->toBe([$this->ana->id => IDENTITY_CURP, $luis->id => 'GODE561231HDFRRN00'])
        ->and(DB::getQueryLog())->toHaveCount(1)
        ->and($this->documents->curps([]))->toBe([]);
});

it('says who of many people of the company has no CURP, in their order and in one query, without decrypting any', function (): void {
    $luis = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $eva = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $this->documents->record($luis->id, new IdentityDocumentsData(IDENTITY_CURP, null, null));
    $this->documents->record($eva->id, new IdentityDocumentsData(null, IDENTITY_RFC, null));
    $outsider = EmployeeFactory::new()->create(['tenant_id' => Tenant::factory()->create()->id]);

    DB::enableQueryLog();
    $missing = $this->documents->withoutCurp([$eva->id, $this->ana->id, $luis->id, $outsider->id, 'not-a-uuid']);

    expect($missing)->toBe([$eva->id, $this->ana->id])
        ->and(DB::getQueryLog())->toHaveCount(1)
        ->and(DB::getQueryLog()[0]['query'])->not->toContain('"curp",')
        ->and($this->documents->withoutCurp([]))->toBe([]);
});

it('finds the CURP in the text of a document, even split from its label or in lowercase, and checks its digit', function (): void {
    expect($this->documents->curpIn("CONSTANCIA DE LA CLAVE ÚNICA DE REGISTRO DE POBLACIÓN\nClave:\n".IDENTITY_CURP."\nNombre"))->toBe(IDENTITY_CURP)
        ->and($this->documents->curpIn('clave: hegg560427mvzrrl04.'))->toBe(IDENTITY_CURP)
        // The same CURP more than once, as RENAPO prints it on the page and in its QR legend, is still one.
        ->and($this->documents->curpIn(IDENTITY_CURP.' … '.IDENTITY_CURP))->toBe(IDENTITY_CURP)
        // A wrong check digit, or eighteen letters and digits that are no CURP, is none.
        ->and($this->documents->curpIn('Clave: HEGG560427MVZRRL05'))->toBeNull()
        ->and($this->documents->curpIn('Folio: ABCD1234EFGH567890'))->toBeNull()
        // Glued to more letters it is part of something else.
        ->and($this->documents->curpIn('X'.IDENTITY_CURP))->toBeNull()
        ->and($this->documents->curpIn(''))->toBeNull();
});

it('finds no CURP in a text that has two different ones, as a birth certificate with the parents\' does', function (): void {
    expect($this->documents->curpIn('Registrado: '.IDENTITY_CURP.' Padre: GODE561231HDFRRN00'))->toBeNull();
});
