<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Enums;

/**
 * What a company can have on or off: the keys of the catalog's modules (config/billing.php).
 */
enum Module: string
{
    case Attendance = 'attendance';
    case Vacations = 'vacations';
    case OrgChart = 'org_chart';
    case Nom035 = 'nom035';
    case Nom037 = 'nom037';
    case Seating = 'seating';
    case Complaints = 'complaints';
    case Pulse = 'pulse';
    case Climate = 'climate';
    case Compensation = 'compensation';
    case Expenses = 'expenses';
    case Recruitment = 'recruitment';
    case Onboarding = 'onboarding';
    case Sso = 'sso';
    case CustomSurveys = 'custom_surveys';

    /** The name the menu gives the tool: the console says the same thing the company sees. */
    public function label(): string
    {
        return match ($this) {
            self::Attendance => 'Asistencia',
            self::Vacations => 'Vacaciones',
            self::OrgChart => 'Organigrama',
            self::Nom035 => 'NOM-035',
            self::Nom037 => 'NOM-037',
            self::Seating => 'Ley Silla',
            self::Complaints => 'Quejas',
            self::Pulse => 'Pulso',
            self::Climate => 'Clima',
            self::Compensation => 'Compensación',
            self::Expenses => 'Gastos',
            self::Recruitment => 'Reclutamiento',
            self::Onboarding => 'Ingresos',
            self::Sso => 'Inicio de sesión único',
            self::CustomSurveys => 'Encuestas',
        };
    }

    /** Whether the tool exists in the code today, so a company without a plan keeps it. */
    public function existsInCode(): bool
    {
        // Every module of the catalog is built now: a company without a plan keeps all of them.
        return true;
    }

    /**
     * Whether a company no plan has spoken for keeps it: single sign-on comes with the Integral plan, never as a legacy one, and
     * custom surveys are in no plan at all, only granted company by company.
     */
    public function keptWithoutPlan(): bool
    {
        return $this->existsInCode() && $this !== self::Sso && $this !== self::CustomSurveys;
    }
}
