import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { builder } from '@/routes/tenant/surveys';
import { store as startVersion } from '@/routes/tenant/surveys/versions';
import type { SurveyVersionRow } from '@/types';

function versionNote(version: SurveyVersionRow): string {
    const questions =
        version.questions === 1
            ? '1 pregunta'
            : `${version.questions} preguntas`;
    const applications =
        version.applications === 1
            ? '1 aplicación'
            : `${version.applications} aplicaciones`;
    const state =
        version.frozenOn === null
            ? 'Borrador'
            : `Congelada desde el ${version.frozenOn}`;

    return `${state} · ${questions} · ${applications}`;
}

/**
 * «Versiones»: the newest first. A version freezes with its first application; a new one starts only once the latest is
 * frozen (while it is a draft, it is edited instead).
 */
export default function VersionsCard({
    surveyId,
    versions,
    canManage,
}: {
    surveyId: string;
    versions: SurveyVersionRow[];
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const latest = versions[0];
    // Busy while it goes: a second click would be refused (the version is already new).
    const [busy, setBusy] = useState(false);

    return (
        <section
            className="flex flex-col gap-4 card p-5"
            aria-labelledby="versiones"
        >
            <div className="flex items-center justify-between gap-3">
                <h2 id="versiones" className="text-card-title">
                    Versiones
                </h2>
                {canManage && latest?.frozen === true && (
                    <Button
                        variant="outline"
                        size="sm"
                        loading={busy}
                        onClick={() =>
                            router.post(
                                startVersion.url([tenantSlug, surveyId]),
                                {},
                                {
                                    onStart: () => setBusy(true),
                                    onFinish: () => setBusy(false),
                                },
                            )
                        }
                    >
                        Crear versión nueva
                    </Button>
                )}
            </div>
            <ul className="flex flex-col divide-y">
                {versions.map((version) => (
                    <li key={version.id} className="flex flex-col gap-1 py-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <Link
                                href={builder.url([
                                    tenantSlug,
                                    surveyId,
                                    version.id,
                                ])}
                                className="relative font-medium text-primary before:absolute before:inset-x-0 before:-inset-y-2.5 hover:text-foreground"
                            >
                                Versión {version.number}
                            </Link>
                            {version.id === latest?.id && (
                                <Badge variant="secondary">
                                    {version.frozen ? 'En uso' : 'Borrador'}
                                </Badge>
                            )}
                        </div>
                        <span className="text-sm text-muted-foreground">
                            {versionNote(version)}
                        </span>
                    </li>
                ))}
            </ul>
            <p className="text-sm text-muted-foreground">
                Una versión se congela al lanzar su primera aplicación. Las
                preguntas que no cambian de tipo ni de opciones se siguen
                comparando entre versiones.
            </p>
        </section>
    );
}
