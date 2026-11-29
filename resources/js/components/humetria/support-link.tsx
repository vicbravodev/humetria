import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';

/**
 * Whom to write to at Humetria: a mail link with its subject when a support address is configured, and the plain words
 * when it is not, so nobody gets a link that goes nowhere. As `button` it is the action of an empty state (EmptyState.md),
 * and without an address there is no button to give.
 */
export default function SupportLink({
    subject,
    button = false,
    children,
}: {
    subject: string;
    button?: boolean;
    children: ReactNode;
}) {
    const { support } = usePage().props;

    if (support.email === null) {
        return button ? null : <>{children}</>;
    }

    const href = `mailto:${support.email}?subject=${encodeURIComponent(subject)}`;

    return button ? (
        <Button asChild variant="outline">
            <a href={href}>{children}</a>
        </Button>
    ) : (
        <a href={href} className="font-medium underline underline-offset-4">
            {children}
        </a>
    );
}
