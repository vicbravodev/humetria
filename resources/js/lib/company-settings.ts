import {
    IdCard,
    Landmark,
    Layers,
    LogIn,
    MessageCircle,
    Palette,
    ShieldCheck,
    SlidersHorizontal,
    UserCog,
} from 'lucide-react';
import { plan } from '@/routes/tenant';
import { edit as brand } from '@/routes/tenant/brand';
import { edit as channels } from '@/routes/tenant/channels';
import { index as members } from '@/routes/tenant/members';
import { edit as legal } from '@/routes/tenant/legal';
import { edit as privacy } from '@/routes/tenant/privacy';
import { index as roles } from '@/routes/tenant/roles';
import { tools } from '@/routes/tenant/settings';
import { show as sso } from '@/routes/tenant/sso';
import { toPath } from '@/lib/utils';
import type { NavItem, NavTenant } from '@/types';

/**
 * «Configuración»: what holds for the whole company, in the order of its own menu. The owner's (manage_members). A union
 * keeps its people, roles, brand and plan: the rest are compliance routes, which answer it 404 (ComplianceRoutes).
 */
export const companySettingsItems = (tenant: NavTenant | null): NavItem[] => {
    if (tenant === null || !tenant.can.manage_members) {
        return [];
    }

    const { slug } = tenant;
    const company = tenant.type !== 'union';
    const items: [visible: boolean, item: NavItem][] = [
        [true, { title: 'Usuarios', href: members(slug), icon: UserCog }],
        [true, { title: 'Roles y permisos', href: roles(slug), icon: IdCard }],
        [true, { title: 'Marca', href: brand(slug), icon: Palette }],
        [
            company,
            { title: 'Inicio de sesión único', href: sso(slug), icon: LogIn },
        ],
        [
            company,
            {
                title: 'Canales de comunicación',
                href: channels(slug),
                icon: MessageCircle,
            },
        ],
        [
            company,
            {
                title: 'Privacidad de resultados',
                href: privacy(slug),
                icon: ShieldCheck,
            },
        ],
        [
            company,
            { title: 'Datos legales', href: legal(slug), icon: Landmark },
        ],
        [true, { title: 'Plan y uso', href: plan(slug), icon: Layers }],
        [
            company,
            {
                title: 'Por herramienta',
                href: tools(slug),
                icon: SlidersHorizontal,
            },
        ],
    ];

    return items.filter(([visible]) => visible).map(([, item]) => item);
};

const under = (path: string, url: string): boolean =>
    path === url || path.startsWith(`${url}/`);

/**
 * Whether a sidebar entry is lit on `path`: on its own page, on a page below it (unless it opens its siblings, as Panel
 * does) and on the pages it claims (`also`: «Configuración» on each of its settings), but never below a page it yields
 * (`yields`: a tool's «Ajustes» under «Por herramienta» is that tool's).
 */
export const entryLit = (
    item: NavItem,
    items: NavItem[],
    path: string,
): boolean => {
    const url = toPath(item.href);
    const opensSiblings = items.some((other) =>
        toPath(other.href).startsWith(`${url}/`),
    );

    if (
        (item.yields ?? []).some((href) => path.startsWith(`${toPath(href)}/`))
    ) {
        return false;
    }

    return (
        path === url ||
        (!opensSiblings && path.startsWith(`${url}/`)) ||
        (item.also ?? []).some((href) => under(path, toPath(href)))
    );
};
