<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Support\ToolSettings;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The «Ajustes» of one tool. A tool the company does not have answers 404, as its own pages do; otherwise it opens for
 * whoever may see one of its settings pages (ToolSettings), and 403 for the rest.
 */
final class ToolSettingsRequest extends FormRequest
{
    public function authorize(CompanyModules $modules, CurrentTenant $tenant): bool
    {
        $tool = $this->tool();
        abort_unless($modules->enabled($tenant->id(), $tool), 404);
        $user = $this->user();

        return $user !== null && array_any(ToolSettings::PERMISSIONS[$tool] ?? [], fn (string $permission): bool => $user->can($permission));
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [];
    }

    public function tool(): string
    {
        $tool = $this->route('tool');

        return is_string($tool) ? $tool : '';
    }
}
