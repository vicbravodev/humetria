<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Actions;

use App\Modules\Onboarding\Models\DocumentRequirement;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Adds a document to the company's catalog or changes one: its name, whether it is required and whether it is still asked
 * for (archived, a new file no longer asks for it; the files that did keep it). The catalog never asks for a pregnancy
 * certificate, an HIV test nor anything about reproductive health: the LFT forbids demanding them to hire or keep anyone
 * (art. 133 fr. XIV), so such a name is refused, however it is written. Files already open do not change.
 */
final readonly class SaveRequirement
{
    /**
     * What gives a name away, once without accents and in lower case: a stem catches its forms («embarazo», «embarazada»,
     * «no embarazo»), and the acronyms go as whole words, so «vih» never refuses a word that only contains those letters.
     */
    private const array FORBIDDEN = ['/embaraz/', '/gravidez/', '/gestaci/', '/\b(vih|hiv|sida)\b/', '/inmunodeficiencia/', '/reproductiv/', '/anticoncep/', '/fertilidad/', '/esterilizaci/', '/prenatal/', '/ginecolog/']; // @pest-mutate-ignore: RemoveArrayItem

    public function __construct(private CurrentTenant $tenant) {}

    /**
     * @throws ValidationException on `name` when it asks for something the law forbids, or the catalog already has it.
     */
    public function handle(?DocumentRequirement $requirement, string $name, bool $required, bool $active, int $by): DocumentRequirement
    {
        $name = trim($name);

        if (self::forbidden($name)) {
            throw ValidationException::withMessages(['name' => 'La ley prohíbe pedir certificados de no embarazo, pruebas de VIH o datos de salud reproductiva para contratar (LFT, art. 133, fr. XIV).']);
        }

        $taken = DocumentRequirement::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->when($requirement, fn (Builder $query, DocumentRequirement $current): Builder => $query->whereKeyNot($current->id))->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => 'Ese documento ya está en el catálogo.']);
        }

        if ($requirement === null) {
            $saved = DocumentRequirement::query()->create(['tenant_id' => $this->tenant->id(), 'name' => $name, 'required' => $required, 'position' => DocumentRequirement::query()->count(), 'archived_at' => $active ? null : now()]);
        } else {
            $requirement->update(['name' => $name, 'required' => $required, 'archived_at' => $active ? null : ($requirement->archived_at ?? now())]);
            $saved = $requirement;
        }

        Log::info($requirement === null ? 'onboarding.requirement_added' : 'onboarding.requirement_changed', ['requirement_id' => $saved->id, 'required' => $required, 'active' => $active, 'by' => $by]);

        return $saved;
    }

    private static function forbidden(string $name): bool
    {
        $plain = Str::lower(Str::ascii($name));

        foreach (self::FORBIDDEN as $pattern) {
            if (preg_match($pattern, $plain) === 1) {
                return true;
            }
        }

        return false;
    }
}
