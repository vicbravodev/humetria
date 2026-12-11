import { usePage } from '@inertiajs/react';
import { useConversationsUnread } from '@/hooks/use-conversations-unread';
import { useNavTenant } from '@/hooks/use-nav-tenant';
import type { NavSection } from '@/lib/app-navigation';
import { navSections } from '@/lib/nav-sections';

/**
 * The menu's groups as the trail and the tabs of a page read them: the same entries and pages as the sidebar, without its
 * counts, which name nothing.
 */
export function useNavSections(): NavSection[] {
    const { auth, tenant } = usePage().props;
    const navTenant = useNavTenant();
    const conversations = useConversationsUnread();

    return navSections({
        tenant: navTenant,
        isStaff: auth.isStaff,
        isSuperadmin: auth.isSuperadmin,
        home: tenant?.trade_name ?? 'Humetría',
        conversations,
    });
}
