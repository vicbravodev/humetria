<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Enums;

/**
 * The Spatie roles a user can have inside a company (its team). What each allows lives in Spatie's permissions:
 * manage-organization (owner, hr) and manage-members (owner); a viewer only looks; the committee (Comisión de seguridad e higiene) sees only NOM-037, Ley Silla and the complaints channel; the handler of complaints
 * (an outsider: a lawyer, a trusted person) only the channel; accounting (Contabilidad) views expenses and approves them as accounting;
 * the recruiter only Reclutamiento: vacancies, candidates, requisitions and offers, not its settings nor the privacy of candidates.
 */
enum TenantRole: string
{
    case Owner = 'owner';
    case Hr = 'hr';
    case Viewer = 'viewer';
    case Committee = 'committee';
    case Complaints = 'complaints';
    case Accounting = 'accounting';
    case Recruiter = 'recruiter';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Administra todo',
            self::Hr => 'Ayuda con las rutas',
            self::Viewer => 'Solo consulta',
            self::Committee => 'Comisión de seguridad e higiene',
            self::Complaints => 'Atención de quejas',
            self::Accounting => 'Contabilidad',
            self::Recruiter => 'Reclutamiento',
        };
    }

    /** How the invitation link page says what the person is joining as. */
    public function invitedAs(string $tradeName): string
    {
        return match ($this) {
            self::Owner => "Te invitaron como owner de {$tradeName}",
            self::Hr => "Te invitaron como RH de {$tradeName}",
            self::Viewer => "Te invitaron a consultar {$tradeName}",
            self::Committee => "Te invitaron a la Comisión de seguridad e higiene de {$tradeName}",
            self::Complaints => "Te invitaron a atender el canal de quejas de {$tradeName}",
            self::Accounting => "Te invitaron a Contabilidad de {$tradeName}",
            self::Recruiter => "Te invitaron a reclutar en {$tradeName}",
        };
    }
}
