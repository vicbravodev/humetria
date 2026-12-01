<?php

declare(strict_types=1);

use App\Modules\Organization\Actions\RehashIdentityDocuments;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

mutates(RehashIdentityDocuments::class);

const REHASH_CURP = 'HEGG560427MVZRRL04';
const REHASH_RFC = 'HEGG560427AB1';
const REHASH_NSS = '12345678903';

/** APP_KEY rotated: the new key signs and encrypts, the old one only decrypts (APP_PREVIOUS_KEYS). */
function rotateAppKey(): string
{
    $old = config()->string('app.key');
    $new = 'base64:'.base64_encode(random_bytes(32));
    config(['app.key' => $new, 'app.previous_keys' => [$old]]);
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstance('encrypter');

    return $new;
}

beforeEach(function (): void {
    $this->acme = Tenant::factory()->create();
    $this->globex = Tenant::factory()->create();
    workIn($this->acme);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->acme->id]);
    $this->luis = EmployeeFactory::new()->create(['tenant_id' => $this->acme->id]);
    resolve(IdentityDocuments::class)->record($this->ana->id, new IdentityDocumentsData(REHASH_CURP, REHASH_RFC, REHASH_NSS));
    workIn($this->globex);
    $this->eva = EmployeeFactory::new()->create(['tenant_id' => $this->globex->id]);
    resolve(IdentityDocuments::class)->record($this->eva->id, new IdentityDocumentsData(REHASH_CURP, null, null));
});

it('recomputes every fingerprint with the new key, in every company', function (): void {
    $new = rotateAppKey();

    $this->artisan('organization:rehash-identity-documents')->assertSuccessful();

    $ana = DB::table('employees')->where('id', $this->ana->id)->first(['curp_hash', 'rfc_hash', 'nss_hash']);
    $eva = DB::table('employees')->where('id', $this->eva->id)->first(['curp_hash', 'rfc_hash', 'nss_hash']);

    expect($ana->curp_hash)->toBe(hash_hmac('sha256', REHASH_CURP, $new))
        ->and($ana->rfc_hash)->toBe(hash_hmac('sha256', REHASH_RFC, $new))
        ->and($ana->nss_hash)->toBe(hash_hmac('sha256', REHASH_NSS, $new))
        ->and($eva->curp_hash)->toBe(hash_hmac('sha256', REHASH_CURP, $new))
        ->and($eva->rfc_hash)->toBeNull()
        ->and($eva->nss_hash)->toBeNull();
});

it('keeps a CURP unique in its company after the rotation', function (): void {
    rotateAppKey();
    $this->artisan('organization:rehash-identity-documents')->assertSuccessful();
    workIn($this->acme);

    $outcome = resolve(IdentityDocuments::class)->record($this->luis->id, new IdentityDocumentsData(REHASH_CURP, null, null));

    expect($outcome->status)->toBe('duplicate')->and($outcome->field)->toBe('curp');
});

it('leaves alone a person without documents and runs again without changing anything', function (): void {
    rotateAppKey();
    $this->artisan('organization:rehash-identity-documents')->assertSuccessful();
    $before = DB::table('employees')->orderBy('id')->get(['id', 'curp_hash', 'rfc_hash', 'nss_hash', 'updated_at']);

    $this->artisan('organization:rehash-identity-documents')->assertSuccessful();

    expect(DB::table('employees')->orderBy('id')->get(['id', 'curp_hash', 'rfc_hash', 'nss_hash', 'updated_at']))->toEqual($before)
        ->and(DB::table('employees')->where('id', $this->luis->id)->value('curp_hash'))->toBeNull();
});

it('logs how many people it went through, never a document', function (): void {
    rotateAppKey();
    Log::spy();

    $this->artisan('organization:rehash-identity-documents')->assertSuccessful();

    Log::shouldHaveReceived('info')->with('organization.identity_rehashed', ['employees' => 2])->once();
});

it('changes no fingerprint when one collides halfway, keeps every value out of the log, and ends well once the duplicate is fixed', function (): void {
    $new = rotateAppKey();
    // Before the command runs, Luis is given the CURP Ana has: with the new key the unique index does not meet hers.
    workIn($this->acme);
    expect(resolve(IdentityDocuments::class)->record($this->luis->id, new IdentityDocumentsData(REHASH_CURP, null, null))->status)->toBe('saved');
    $hashes = fn () => DB::table('employees')->orderBy('id')->get(['id', 'curp_hash', 'rfc_hash', 'nss_hash']);
    $before = $hashes();
    Log::spy();

    expect(function (): void {
        try {
            $this->artisan('organization:rehash-identity-documents');
        } catch (UniqueConstraintViolationException $exception) {
            report($exception);

            throw $exception;
        }
    })->toThrow(UniqueConstraintViolationException::class);

    expect($hashes())->toEqual($before);
    Log::shouldNotHaveReceived('info', ['organization.identity_rehashed', Mockery::any()]);
    Log::shouldHaveReceived('error')->withArgs(fn (string $event, array $context): bool => $event === 'database.query_failed'
        && array_all(['HEGG', hash_hmac('sha256', REHASH_CURP, $new)], fn (string $value): bool => ! str_contains((string) json_encode($context), $value)));

    DB::table('employees')->where('id', $this->luis->id)->update(['curp' => null, 'curp_hash' => null]);
    $this->artisan('organization:rehash-identity-documents')->assertSuccessful();

    expect(DB::table('employees')->where('id', $this->ana->id)->value('curp_hash'))->toBe(hash_hmac('sha256', REHASH_CURP, $new));
});
