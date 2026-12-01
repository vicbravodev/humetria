import { Link } from '@inertiajs/react';
import IconTile from '@/components/humetria/icon-tile';
import ToolIcon from '@/components/humetria/tool-icon';
import type { SettingsTool } from '@/lib/settings-tools';
import { toPath } from '@/lib/utils';

/**
 * One tool in «Por herramienta»: its icon (its own drawing, or its menu entry's icon where it has none: Gastos,
 * Reclutamiento, Ingresos) and name, what is set there, and the way into each of its settings pages.
 */
export default function SettingsToolCard({ tool }: { tool: SettingsTool }) {
    return (
        <section className="flex flex-col gap-3 card p-6">
            <h3 className="flex items-center gap-3 text-card-title">
                <IconTile
                    mark={
                        typeof tool.mark === 'string' ? (
                            <ToolIcon tool={tool.mark} className="size-5" />
                        ) : (
                            <tool.mark aria-hidden className="size-5" />
                        )
                    }
                />
                {tool.name}
            </h3>
            <p className="text-sm text-muted-foreground">{tool.about}</p>
            <div className="flex flex-wrap gap-x-5">
                {tool.links.map((link) => (
                    <Link
                        key={toPath(link.href)}
                        href={link.href}
                        className="inline-flex min-h-11 items-center text-sm font-medium text-primary underline-offset-4 hover:underline"
                    >
                        {link.title}
                    </Link>
                ))}
            </div>
        </section>
    );
}
