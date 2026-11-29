import { Badge } from '@/components/ui/badge';
import type { Tag } from '@/lib/onboarding';

const VARIANTS = {
    yes: 'default',
    no: 'secondary',
    pending: 'outline',
} as const satisfies Record<Tag['tone'], 'default' | 'secondary' | 'outline'>;

/** Whether a standard applies to a center, in the summary of the setup (board V3-Onboarding). */
export default function OnboardingTag({ tag }: { tag: Tag }) {
    return <Badge variant={VARIANTS[tag.tone]}>{tag.label}</Badge>;
}
