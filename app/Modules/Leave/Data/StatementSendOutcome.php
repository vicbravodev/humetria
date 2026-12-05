<?php

declare(strict_types=1);

namespace App\Modules\Leave\Data;

/**
 * What «Enviar constancia» did, in people: told their statement is ready, invited to their portal, with a key and nothing to
 * confirm, and the ones nothing can be sent to.
 */
final readonly class StatementSendOutcome
{
    public function __construct(
        public int $notified,
        public int $invited,
        public int $covered,
        public int $unreached,
    ) {}
}
