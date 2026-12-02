import { Form } from '@inertiajs/react';
import { closeOnAccept } from '@/lib/flash-toast';
import { useRef } from 'react';
import type { ReactNode } from 'react';
import DiscardChangesDialog from '@/components/humetria/discard-changes-dialog';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useDiscardGuard } from '@/hooks/use-discard-guard';
import { openerOf } from '@/lib/dialog-origin';
import { cn } from '@/lib/utils';

type Errors = Partial<Record<string, string>>;

/** An item of a menu goes away with the menu: the button that opened the menu takes its place. */
function opener(): HTMLElement | null {
    const origin = openerOf(document.activeElement, document);

    return origin instanceof HTMLElement ? origin : null;
}

/**
 * The side panel that holds the form to add or edit a record, with its list still in view behind it (pantalla
 * Empleados-Alta; docs/design-system/componentes/Sheet.md). The whole width of a phone, 520 px from the tablet up, and
 * 880 px from 1024 px when it is `wide`. It closes when the server accepts the form; the page behind keeps its scroll.
 * Closed with changes, it asks first.
 */
export default function FormSheet({
    wide = false,
    open,
    onOpenChange,
    title,
    description,
    form,
    submit,
    tone = 'default',
    trigger,
    onSuccess,
    children,
}: {
    /** A form with what it would do beside its fields (the plan of a company, its transfer): 880 px from 1024 px. */
    wide?: boolean;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: ReactNode;
    form: { action: string; method: 'post' | 'put' };
    submit: string;
    /** `destructive` when sending it ends something (a period of telework): the main action in red. */
    tone?: 'default' | 'destructive';
    /** The button that opens it, wrapped in a `SheetTrigger`; without one the page opens it through `open`. */
    trigger?: ReactNode;
    /** What else happens once the server accepts the form, after the panel closes (clearing a selection behind it). */
    onSuccess?: () => void;
    /** The fields, with the errors of the last try and a way to clear one while it is being corrected. */
    children: (
        errors: Errors,
        clearErrors: (...fields: string[]) => void,
    ) => ReactNode;
}) {
    // Opened from a menu or a row, not from its own trigger: Escape gives the focus back to what had it (the menu's
    // button), not to the page.
    const returnTo = useRef<HTMLElement | null>(null);
    const { form: formRef, ...guard } = useDiscardGuard(onOpenChange);

    return (
        <>
            <Sheet open={open} onOpenChange={guard.requestOpenChange}>
                {trigger}
                <SheetContent
                    onOpenAutoFocus={() => {
                        returnTo.current = opener();
                        guard.remember();
                    }}
                    onCloseAutoFocus={(event) => {
                        if (
                            trigger === undefined &&
                            returnTo.current?.isConnected === true
                        ) {
                            event.preventDefault();
                            returnTo.current.focus();
                        }
                    }}
                    className={cn(
                        'w-full gap-0 bg-popover sm:inset-y-2 sm:right-2 sm:h-auto sm:max-w-[520px] sm:rounded-xl sm:border-0 sm:shadow-float sm:[&>[data-sheet-close]]:rounded-lg',
                        wide && 'lg:max-w-[880px]',
                    )}
                >
                    <SheetHeader className="gap-0.5 border-b px-6 pt-5 pb-4">
                        <SheetTitle className="text-2xl">{title}</SheetTitle>
                        <SheetDescription>{description}</SheetDescription>
                    </SheetHeader>
                    <Form
                        {...form}
                        ref={formRef}
                        noValidate
                        options={{ preserveScroll: true }}
                        onSuccess={(page) =>
                            closeOnAccept(page.flash, onOpenChange, onSuccess)
                        }
                        className="flex min-h-0 flex-1 flex-col"
                    >
                        {({ processing, errors, clearErrors }) => (
                            <>
                                <div className="grid flex-1 content-start gap-6 overflow-y-auto px-6 py-5 [&>section:first-child]:border-t-0 [&>section:first-child]:pt-0">
                                    {children(errors, clearErrors)}
                                </div>
                                <SheetFooter className="flex-row justify-end gap-2 border-t px-6 py-4">
                                    <SheetClose asChild>
                                        <Button variant="outline">
                                            Cancelar
                                        </Button>
                                    </SheetClose>
                                    <Button
                                        loading={processing}
                                        type="submit"
                                        variant={tone}
                                    >
                                        {submit}
                                    </Button>
                                </SheetFooter>
                            </>
                        )}
                    </Form>
                </SheetContent>
            </Sheet>
            <DiscardChangesDialog
                open={guard.asking}
                onOpenChange={guard.setAsking}
                onDiscard={guard.discard}
            />
        </>
    );
}
