<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Support;

use Webauthn\Counter\CounterChecker;
use Webauthn\CredentialRecord;

/**
 * A counter check that checks nothing, for `StoredAssertion`: an acta is verified again long after it was signed, when the
 * key's counter has moved on (or the key is gone); its counter was checked when it was signed.
 */
final readonly class IgnoreCounter implements CounterChecker
{
    public function check(CredentialRecord $credentialRecord, int $currentCounter): void {}
}
