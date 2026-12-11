import { useCurrentUrl } from '@/hooks/use-current-url';
import { useNavSections } from '@/hooks/use-nav-sections';
import { type PageTabs, pageTabs } from '@/lib/page-tabs';

/** The tabs of the page in view, when it is one of the pages of a menu entry (lib/page-tabs); null otherwise. */
export function usePageTabs(): PageTabs | null {
    const sections = useNavSections();
    const { currentUrl } = useCurrentUrl();

    return pageTabs(sections, currentUrl);
}
