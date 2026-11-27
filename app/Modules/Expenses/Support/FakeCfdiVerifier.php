<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Contracts\CfdiVerifier;
use App\Modules\Expenses\Data\CfdiFacts;
use App\Modules\Expenses\Data\CfdiVerdict;

/** The verifier of the tests: answers the scripted verdicts in order, then `valid`, and remembers what it was asked. */
final class FakeCfdiVerifier implements CfdiVerifier
{
    /** @var list<CfdiVerdict> */
    private array $verdicts = [];

    /** @var list<CfdiFacts> */
    private array $asked = [];

    public function script(CfdiVerdict ...$verdicts): void
    {
        $this->verdicts = array_values($verdicts);
    }

    public function verify(CfdiFacts $facts): CfdiVerdict
    {
        $this->asked[] = $facts;

        return array_shift($this->verdicts) ?? new CfdiVerdict('valid');
    }

    /** @return list<CfdiFacts> */
    public function asked(): array
    {
        return $this->asked;
    }
}
