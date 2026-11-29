<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Expenses\Actions\SaveCategory;
use App\Modules\Expenses\Actions\SaveProject;
use App\Modules\Expenses\Http\Requests\CategoryRequest;
use App\Modules\Expenses\Http\Requests\ProjectRequest;
use App\Modules\Expenses\Support\CatalogPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The catalogs of Gastos, for whoever manages it: categories and projects are added, changed and archived, never deleted.
 * One of another company is a 404.
 */
final class CatalogsController extends Controller
{
    public function show(Request $request, CatalogPages $pages): Response
    {
        Gate::authorize('manage-expenses');

        return Inertia::render('expenses/catalogs', $pages->show($request->string('tab')->toString()));
    }

    public function storeCategory(CategoryRequest $request, SaveCategory $save): RedirectResponse
    {
        $save->handle($request->name(), $request->satPrefixes());

        return $this->done('Categoría agregada.');
    }

    public function updateCategory(CategoryRequest $request, mixed $tenant, string $category, SaveCategory $save): RedirectResponse
    {
        $save->handle($request->name(), $request->satPrefixes(), $category);

        return $this->done('Categoría guardada.');
    }

    public function archiveCategory(mixed $tenant, string $category, SaveCategory $save): RedirectResponse
    {
        Gate::authorize('manage-expenses');
        $save->archive($category);

        return $this->done('Categoría archivada. Las partidas que la usan la conservan.');
    }

    public function storeProject(ProjectRequest $request, SaveProject $save): RedirectResponse
    {
        $save->handle($request->name());

        return $this->done('Proyecto agregado.');
    }

    public function updateProject(ProjectRequest $request, mixed $tenant, string $project, SaveProject $save): RedirectResponse
    {
        $save->handle($request->name(), $project);

        return $this->done('Proyecto guardado.');
    }

    public function archiveProject(mixed $tenant, string $project, SaveProject $save): RedirectResponse
    {
        Gate::authorize('manage-expenses');
        $save->archive($project);

        return $this->done('Proyecto archivado. Las solicitudes que lo nombran lo conservan.');
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
