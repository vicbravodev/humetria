<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\WorkerAccess\Contracts\WorkerApp;
use App\Modules\WorkerAccess\Data\WorkerAppProof;
use App\Modules\WorkerAccess\Data\WorkerAppSigner;
use App\Modules\WorkerAccess\Enums\KeyKind;
use App\Modules\WorkerAccess\Models\WorkerCredential;

/** The app's session that RequireAppSession left in this request, and the signatures of its phone. */
final readonly class RequestWorkerApp implements WorkerApp
{
    /** Seconds a challenge of the app is good for: one tap and the person's finger or face. */
    private const int CHALLENGE_SECONDS = 60;

    // The request is read when asked, never kept: a controller holding this may outlive one request (Octane, tests).
    public function __construct(private AppChallenges $challenges) {}

    public function current(): ?WorkerAppSigner
    {
        $session = $this->session();

        return $session === null ? null : new WorkerAppSigner($session->identity->employeeId, $session->identity->personName, $session->keyId);
    }

    public function challenge(string $purpose): array
    {
        return $this->challenges->issue($this->subject($purpose), self::CHALLENGE_SECONDS);
    }

    public function verify(string $purpose, string $challenge, string $signature): string
    {
        $session = $this->session();
        $bytes = $session === null ? null : $this->challenges->take($this->subject($purpose), $challenge);

        if ($bytes === null) {
            return 'challenge_expired';
        }

        return $this->proof($purpose, $bytes, $signature) === null ? 'signature_invalid' : 'signed';
    }

    public function proof(string $purpose, string $bytes, string $signature): ?WorkerAppProof
    {
        $session = $this->session();
        // RequireAppSession already found the phone in use in this request: its key is read once more only for the signature.
        $key = $session === null ? null : WorkerCredential::query()->where('kind', KeyKind::Device)->whereKey($session->keyId)->whereNull('revoked_at')->first();
        $publicKey = $key === null ? null : DeviceKeyCrypto::publicKeyFrom($key->public_key);

        return $key !== null && $publicKey !== null && DeviceKeyCrypto::verifies($publicKey, "{$purpose}:{$bytes}", $signature)
            ? new WorkerAppProof($key->employee_id, $key->id, $key->public_key)
            : null;
    }

    private function session(): ?AppSession
    {
        $session = request()->attributes->get(AppSession::ATTRIBUTE);

        return $session instanceof AppSession ? $session : null;
    }

    private function subject(string $purpose): string
    {
        return "{$purpose}:".($this->session()->keyId ?? 'none');
    }
}
