import { CircleAlert } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ComponentProps, ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * Something on the page needs a look, without alarm (pantallas: Empleados, Eval-Borrador): "3 personas no tienen
 * correo ni celular". The sentence starts with the fact in bold; the action that fixes it goes at the right, or under it
 * when the row is too narrow for both (the sentence never shrinks below 12rem). The icon says what kind of look it is
 * (a scale for a legal note, a shield for sensitive data); by default, the circle. `size="portal"` reads at 16 px, the
 * size of the person's portal and the public channel, with the icon at the first line of a text of several. The rest
 * of the props (a `data-test`, an `id`) go on the box; `className` only places it (its width, its alignment).
 */
export default function Notice({
    children,
    action,
    icon: Icon = CircleAlert,
    size = 'panel',
    className,
    ...props
}: Omit<ComponentProps<'div'>, 'children'> & {
    children: ReactNode;
    action?: ReactNode;
    icon?: LucideIcon;
    size?: 'panel' | 'portal';
}) {
    const portal = size === 'portal';

    return (
        <div
            role="status"
            data-slot="notice"
            {...props}
            className={cn(
                'flex flex-wrap gap-x-4 gap-y-3 rounded-xl bg-warning text-warning-foreground',
                portal
                    ? 'items-start gap-x-3 px-4 py-3 text-base'
                    : 'items-center px-5 py-3.5 text-meta',
                className,
            )}
        >
            <Icon
                aria-hidden
                className={cn('size-5 shrink-0', portal && 'mt-0.5')}
            />
            <div
                data-slot="notice-text"
                className="min-w-0 flex-[1_1_12rem] space-y-2 [&_strong]:font-semibold"
            >
                {children}
            </div>
            {action}
        </div>
    );
}
