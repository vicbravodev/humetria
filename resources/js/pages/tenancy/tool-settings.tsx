import { Head, setLayoutProps } from '@inertiajs/react';
import GroupedList from '@/components/humetria/grouped-list';
import ListRow from '@/components/humetria/list-row';
import PageHeader from '@/components/humetria/page-header';
import { useNavTenant } from '@/hooks/use-nav-tenant';
import { settingsTool } from '@/lib/settings-tools';
import { toolSettingsTrail } from '@/lib/tool-settings-trail';
import { toPath, toUrl } from '@/lib/utils';

/** A tool's «Ajustes», the last entry of its submenu: the way into each of its settings pages the person may open. */
export default function ToolSettings({ tool: key }: { tool: string }) {
    const tenant = useNavTenant();
    const tool = tenant === null ? undefined : settingsTool(tenant, key);
    setLayoutProps({
        breadcrumbs:
            tenant === null || tool === undefined
                ? [{ title: 'Ajustes' }]
                : toolSettingsTrail(tenant, tool),
    });
    const title = tool === undefined ? 'Ajustes' : `Ajustes de ${tool.name}`;

    return (
        <>
            <Head title={title} />
            <div className="flex w-full max-w-[880px] flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader title={title} description={tool?.about} />
                {tool !== undefined && (
                    <GroupedList label={title}>
                        {tool.links.map((link) => (
                            <ListRow
                                key={toPath(link.href)}
                                title={link.title}
                                href={toUrl(link.href)}
                            />
                        ))}
                    </GroupedList>
                )}
            </div>
        </>
    );
}
