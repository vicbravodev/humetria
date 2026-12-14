<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Actions\RecordAudit;
use App\Modules\Organization\Enums\SignupLinkStatus;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class CreateSignupLink
{
    /** How long a new or renewed link takes registrations. */
    public const int DAYS = 14;

    public const string CENTER_TAKEN = 'Elige un centro de trabajo en uso que no tenga un enlace activo.';

    public function __construct(private WorkCenters $workCenters, private CurrentTenant $tenant, private RecordAudit $audit) {}

    /**
     * A new open link for a work center in use, for fourteen days. Its token is shown only as the address: the table keeps its
     * hash to find it and an encrypted copy to draw the QR again. A center has one live link at a time: one archived or taken
     * while this one was being created is refused like any other.
     *
     * @param  string|null  $keyword  already trimmed and in capitals; null when the form asks none.
     */
    public function handle(string $workCenterId, ?string $areaId, ?string $keyword, ?int $userId): SignupLink
    {
        try {
            return DB::transaction(function () use ($workCenterId, $areaId, $keyword, $userId): SignupLink {
                // Held until the end: archiving the center waits, and finds the link to close.
                if ($this->workCenters->lockActive($workCenterId) === null) {
                    throw ValidationException::withMessages(['work_center_id' => self::CENTER_TAKEN]);
                }

                $token = Str::random(32);
                $link = SignupLink::query()->create([
                    'tenant_id' => $this->tenant->id(),
                    'work_center_id' => $workCenterId,
                    'area_id' => $areaId,
                    'status' => SignupLinkStatus::Open,
                    'expires_at' => now()->addDays(self::DAYS),
                    'keyword' => $keyword,
                    'token_hash' => hash('sha256', $token),
                    'token_encrypted' => $token,
                    'created_by_user_id' => $userId,
                ]);

                $this->audit->handle('signup_link.created', $link, ['work_center_id' => $workCenterId]);
                DB::afterCommit(fn () => Log::info('signup_link.created', ['signup_link_id' => $link->id]));

                return $link;
            });
        } catch (UniqueConstraintViolationException) {
            // Another request gave the center its link first.
            throw ValidationException::withMessages(['work_center_id' => self::CENTER_TAKEN]);
        }
    }
}
