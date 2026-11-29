import { Head, Link } from '@inertiajs/react';
import { SlidersHorizontal } from 'lucide-react';
import CompanySettingsFrame from '@/components/company-settings-frame';
import EmptyState from '@/components/humetria/empty-state';
import PageHeader from '@/components/humetria/page-header';
import SettingsToolCard from '@/components/tenancy/settings-tool-card';
import { Button } from '@/components/ui/button';
import { useNavTenant } from '@/hooks/use-nav-tenant';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { settingsTools } from '@/lib/settings-tools';
import { plan } from '@/routes/tenant';

const FAMILIES = ['Cumple la norma', 'Ordena tu operación'] as const;

/** «Configuración › Por herramienta»: the way into the settings each tool keeps where it is used. */
export default function SettingsTools() {
    const tenant = useNavTenant();
    const slug = useTenantSlug();
    const tools = tenant === null ? [] : settingsTools(tenant);

    return (
        <CompanySettingsFrame>
            <Head title="Por herramienta · Configuración" />
            <PageHeader
                caption="Configuración"
                title="Por herramienta"
                description="Cada herramienta guarda sus ajustes donde se usan; desde aquí entras directo. Solo aparecen las de tu plan que tienen algo que ajustar."
            />
            {tools.length === 0 && (
                <EmptyState
                    icon={SlidersHorizontal}
                    title="Ninguna herramienta de tu plan tiene ajustes propios"
                    action={
                        <Button variant="outline" asChild>
                            <Link href={plan(slug)}>Ver tu plan</Link>
                        </Button>
                    }
                >
                    Clima, pulso, organigrama y compensación se configuran al
                    lanzar cada encuesta o escenario.
                </EmptyState>
            )}
            {FAMILIES.map((family) => {
                const own = tools.filter((tool) => tool.family === family);

                return (
                    own.length > 0 && (
                        <section key={family} className="flex flex-col gap-3">
                            <h2 className="text-caption text-muted-foreground uppercase">
                                {family}
                            </h2>
                            <div className="grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
                                {own.map((tool) => (
                                    <SettingsToolCard
                                        key={tool.name}
                                        tool={tool}
                                    />
                                ))}
                            </div>
                        </section>
                    )
                );
            })}
        </CompanySettingsFrame>
    );
}
