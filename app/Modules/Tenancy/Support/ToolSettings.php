<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

/**
 * The tools whose settings gather behind one «Ajustes» in their submenu (resources/js/lib/settings-tools.ts), by their
 * module key, with the permissions each of their settings pages is seen with in the menu: any one of them opens that
 * tool's «Ajustes», which shows only the pages the person may open. No role loses or gains a page.
 */
final class ToolSettings
{
    /** @var array<string, list<string>> module key => permissions, any one of which shows a settings page of the tool */
    public const array PERMISSIONS = [
        'onboarding' => ['view-onboarding'],
        'recruitment' => ['view-recruitment', 'manage-candidate-privacy'],
        'attendance' => ['view-attendance', 'manage-attendance'],
        'vacations' => ['view-vacations', 'manage-vacations'],
        'expenses' => ['manage-expenses'],
        'nom035' => ['view-disclosure'],
        'nom037' => ['manage-telework'],
        'complaints' => ['manage-complaint-channel'],
    ];
}
