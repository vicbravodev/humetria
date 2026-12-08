<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Enums;

/**
 * How an acta was signed: the person's key (a passkey), the key of their phone in the app, an account's key, or the badge and PIN
 * on the work center's tablet.
 */
enum SignatureMethod: string
{
    case WorkerKey = 'worker_key';
    case AppKey = 'app_key';
    case AccountKey = 'account_key';
    case Badge = 'badge';

    public function level(): EvidenceLevel
    {
        return $this === self::Badge ? EvidenceLevel::Medium : EvidenceLevel::Strong;
    }

    public function label(): string
    {
        return $this === self::Badge ? 'Firmado en la tableta' : 'Firmado con su llave';
    }
}
