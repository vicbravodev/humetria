import { usePage } from '@inertiajs/react';
import GlideChips from '@/components/humetria/glide-chips';
import { MobileTabControl } from '@/components/mobile-tab-control';
import { useSidebar } from '@/components/ui/sidebar';
import { useNavTenant } from '@/hooks/use-nav-tenant';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { currentTab, mobileTabs } from '@/lib/mobile-tabs';
import { usePendingCount } from '@/hooks/use-pending-count';

/**
 * The phone's menu: a bar of frosted glass floating at the bottom with Panel, Pendientes (with its count) and Más, as
 * the role's sidebar has them (Quejas for whoever only handles cases). Más opens the whole menu, so
 * the top bar carries no menu button on a phone. A chip in the brand color sits under the tab of where the person is and
 * glides to the next one, as the landing's sections do.
 */
export function MobileTabBar() {
    const { auth } = usePage().props;
    const pending = usePendingCount();
    const tenant = useNavTenant();
    const { setOpenMobile } = useSidebar();
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
    const tabs = mobileTabs(tenant, auth.isStaff, pending);
    const here = currentTab(
        tabs,
        (url) => isCurrentUrl(url),
        (url) => isCurrentOrParentUrl(url),
    );

    return (
        <nav
            aria-label="Menú principal"
            className="fixed inset-x-3 bottom-(--tab-bar-inset) z-30 flex gap-1 rounded-full border bg-card/85 p-1 shadow-raised backdrop-blur-xl backdrop-saturate-150 [view-transition-name:tab-bar] md:hidden print:hidden"
        >
            {tabs.map((tab) => (
                <div key={tab.key} className="relative flex flex-auto">
                    <GlideChips
                        group="tab-bar"
                        current={here === tab.key}
                        hovered={false}
                        className="rounded-full"
                    />
                    <MobileTabControl
                        tab={tab}
                        current={here === tab.key}
                        openMenu={() => setOpenMobile(true)}
                    />
                </div>
            ))}
        </nav>
    );
}
