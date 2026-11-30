<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * A project or client of the company that a request may name (diseño §5.2): added, renamed or taken out of use. Archived,
 * never deleted, so the requests that named it keep it.
 */
final readonly class SaveProject
{
    public function __construct(private CurrentTenant $tenant) {}

    /**
     * @throws ValidationException
     */
    public function handle(string $name, ?string $projectId = null): ExpenseProject
    {
        $project = $projectId === null ? new ExpenseProject(['tenant_id' => $this->tenant->id()]) : ExpenseProject::query()->findOrFail($projectId);
        $name = trim($name);

        $error = match (true) { // @pest-mutate-ignore: TrueToFalse
            $project->archived_at !== null => 'Este proyecto está archivado: ya no se cambia.',
            ExpenseProject::query()->whereNull('archived_at')->where('name', $name)->whereKeyNot($project->id)->exists() => 'Ya hay un proyecto con ese nombre.',
            default => null,
        };

        if ($error !== null) {
            throw ValidationException::withMessages(['name' => $error]);
        }

        try {
            // Its own savepoint: a name taken in between fails only this insert, not the caller's transaction.
            DB::transaction(fn () => $project->fill(['name' => $name])->save());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Ya hay un proyecto con ese nombre.']);
        }

        Log::info('expenses.project_saved', ['project_id' => $project->id]);

        return $project;
    }

    public function archive(string $projectId): void
    {
        $project = ExpenseProject::query()->findOrFail($projectId);

        if ($project->archived_at === null) {
            $project->update(['archived_at' => now()]);
            Log::info('expenses.project_archived', ['project_id' => $project->id]);
        }
    }
}
