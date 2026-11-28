<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Controllers\Panel;

use App\Modules\Assistant\Contracts\AiAccess;
use App\Modules\Recruitment\Actions\ArchiveCatalogEntry;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\SaveCatalogEntry;
use App\Modules\Recruitment\Actions\SavePipelineTemplate;
use App\Modules\Recruitment\Actions\UpdateRecruitmentSettings;
use App\Modules\Recruitment\Enums\Catalog;
use App\Modules\Recruitment\Enums\EmailTemplate;
use App\Modules\Recruitment\Http\Requests\CatalogEntryRequest;
use App\Modules\Recruitment\Http\Requests\EmailTemplateRequest;
use App\Modules\Recruitment\Http\Requests\PipelineTemplateRequest;
use App\Modules\Recruitment\Http\Requests\UpdateSettingsRequest;
use App\Modules\Recruitment\Support\CareersSettingsPage;
use App\Modules\Recruitment\Support\SettingsPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What the company adjusts of Reclutamiento: whoever sees recruitment reads it; whoever configures it changes the settings,
 * the catalogs, the emails and the pipeline. An entry or a pipeline of another company is a 404.
 */
final readonly class SettingsController
{
    public function show(Request $request, EnsureRecruitmentDefaults $defaults, SettingsPage $page, CareersSettingsPage $careers, AiAccess $ai): Response
    {
        Gate::authorize('view-recruitment');

        return Inertia::render('recruitment/settings', [
            ...$page->show($request->string('tab')->toString(), $defaults->handle()),
            ...$careers->show(),
            'canManage' => Gate::allows('manage-recruitment-settings'),
            // The company's switch only counts while Humi is on for it and has budget left this month.
            'aiAvailable' => $ai->available(),
        ]);
    }

    public function update(UpdateSettingsRequest $request, UpdateRecruitmentSettings $update): RedirectResponse
    {
        $update->handle($request->changes());

        return $this->done('Ajustes guardados.');
    }

    public function updateEmail(EmailTemplateRequest $request, mixed $tenant, EmailTemplate $type, UpdateRecruitmentSettings $update): RedirectResponse
    {
        $update->saveEmail($type, $request->subject(), $request->body());

        return $this->done('Correo guardado.');
    }

    public function storeEntry(CatalogEntryRequest $request, mixed $tenant, Catalog $catalog, SaveCatalogEntry $save): RedirectResponse
    {
        $save->handle($catalog, $request->name());

        return $this->done('Agregado al catálogo.');
    }

    public function updateEntry(CatalogEntryRequest $request, mixed $tenant, Catalog $catalog, string $entry, SaveCatalogEntry $save): RedirectResponse
    {
        $save->handle($catalog, $request->name(), $entry);

        return $this->done('Nombre guardado.');
    }

    public function archiveEntry(mixed $tenant, Catalog $catalog, string $entry, ArchiveCatalogEntry $archive): RedirectResponse
    {
        Gate::authorize('manage-recruitment-settings');
        $archive->handle($catalog, $entry);

        return $this->done('Archivado. Las postulaciones que lo usaron lo conservan.');
    }

    public function updatePipeline(PipelineTemplateRequest $request, mixed $tenant, string $template, SavePipelineTemplate $save): RedirectResponse
    {
        $save->handle($template, $request->name(), $request->stages());

        return $this->done('Proceso guardado. Las vacantes que ya existen conservan sus etapas.');
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
