import { CircleAlert, Info, Lock } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ComponentProps, ReactNode } from 'react';
import { cn } from '@/lib/utils';

type NoticeTone = 'warning' | 'confidential' | 'info';

const TONES: Record<
    NoticeTone,
    { box: string; icon: LucideIcon; iconColor: string; role?: 'status' }
> = {
    warning: {
        box: 'bg-warning text-warning-foreground',
        icon: CircleAlert,
        iconColor: '',
        role: 'status',
    },
    confidential: {
        box: 'bg-muted text-foreground',
        icon: Lock,
        iconColor: 'text-primary',
        role: 'status',
    },
    info: {
        box: 'bg-accent text-accent-foreground',
        icon: Info,
        iconColor: 'text-primary',
    },
};

/**
 * Something on the page needs a look, without alarm (pantallas: Empleados, Eval-Borrador): "3 personas no tienen
 * correo ni celular". The sentence starts with the fact in bold; the action that fixes it goes at the right, or under it
 * when the row is too narrow for both (the sentence never shrinks below 12rem, and its icon always stays beside it). The icon says what kind of look it is
 * (a scale for a legal note, a shield for sensitive data); by default, the circle. `size="portal"` reads at 16 px, the
 * size of the person's portal and the public channel, with the icon at the first line of a text of several.
 * `tone="confidential"` says who may see what the page holds (the cases of a complaint, who needs care after Guía I): a
 * calm muted box with the lock in primary, the icon of confidentiality. `tone="info"` says something worth knowing, with
 * nothing to fix (what happens on saving, where a list was loaded): accent with its icon in primary, read with the page
 * and not announced, unless it is passed `role="status"` because it appears after something the person did. The rest of
 * the props (a `data-test`, an `id`, a `role`) go on the box; `className` only places it (its width, its alignment).
 */
export default function Notice({
    children,
    action,
    icon,
    size = 'panel',
    tone = 'warning',
    className,
    ...props
}: Omit<ComponentProps<'div'>, 'children'> & {
    children: ReactNode;
    action?: ReactNode;
    icon?: LucideIcon;
    size?: 'panel' | 'portal';
    tone?: NoticeTone;
}) {
    const portal = size === 'portal';
    const look = TONES[tone];
    const Icon = icon ?? look.icon;

    return (
        <div
            role={look.role}
            data-slot="notice"
            {...props}
            className={cn(
                'flex flex-wrap gap-x-4 gap-y-3 rounded-xl',
                look.box,
                portal
                    ? 'items-start gap-x-3 px-4 py-3 text-base'
                    : 'items-center px-5 py-3.5 text-meta',
                className,
            )}
        >
            <div
                data-slot="notice-body"
                className={cn(
                    'flex min-w-0 flex-[1_1_14.25rem] gap-x-4',
                    portal ? 'items-start gap-x-3' : 'items-center',
                )}
            >
                <Icon
                    aria-hidden
                    className={cn(
                        'size-5 shrink-0',
                        portal && 'mt-0.5',
                        look.iconColor,
                    )}
                />
                <div
                    data-slot="notice-text"
                    className="min-w-0 flex-1 space-y-2 [&_strong]:font-semibold"
                >
                    {children}
                </div>
            </div>
            {action}
        </div>
    );
}
