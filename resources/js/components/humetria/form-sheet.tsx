import { Form } from '@inertiajs/react';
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

type Errors = Partial<Record<string, string>>;

/**
 * The side panel that holds the form to add or edit a record, with its list still in view behind it (pantalla
 * Empleados-Alta; docs/design-system/componentes/Sheet.md). The whole width of a phone, 520 px from the tablet up. It
 * closes when the server accepts the form; the page behind keeps its scroll. Closed with changes, it asks first.
 */
export default function FormSheet({
    open,
    onOpenChange,
    title,
    description,
    form,
    submit,
    trigger,
    children,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: ReactNode;
    form: { action: string; method: 'post' | 'put' };
    submit: string;
    /** The button that opens it, wrapped in a `SheetTrigger`; without one the page opens it through `open`. */
    trigger?: ReactNode;
    children: (errors: Errors) => ReactNode;
}) {
    // Opened from a menu or a row, not from its own trigger: Escape gives the focus back to what had it (the menu's
    // button), not to the page.
    const returnTo = useRef<HTMLElement | null>(null);
    const {
        form: formRef,
        asking,
        setAsking,
        remember,
        requestOpenChange,
        discard,
    } = useDiscardGuard(onOpenChange);

    return (
        <>
            <Sheet open={open} onOpenChange={requestOpenChange}>
                {trigger}
                <SheetContent
                    onOpenAutoFocus={() => {
                        // An item of a menu goes away with the menu: the button that opened the menu takes its place.
                        const active = document.activeElement;
                        const menu = active?.closest('[role="menu"]');
                        const origin = menu
                            ? document.querySelector(
                                  `[aria-controls="${menu.id}"]`,
                              )
                            : active;
                        returnTo.current =
                            origin instanceof HTMLElement ? origin : null;
                        remember();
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
                    className="w-full gap-0 bg-popover sm:inset-y-2 sm:right-2 sm:h-auto sm:max-w-[520px] sm:rounded-xl sm:border-0 sm:shadow-float"
                >
                    <SheetHeader className="gap-0.5 border-b px-6 pt-5 pb-4">
                        <SheetTitle className="text-lg leading-[26px]">
                            {title}
                        </SheetTitle>
                        <SheetDescription>{description}</SheetDescription>
                    </SheetHeader>
                    <Form
                        {...form}
                        ref={formRef}
                        noValidate
                        options={{ preserveScroll: true }}
                        onSuccess={() => onOpenChange(false)}
                        className="flex min-h-0 flex-1 flex-col"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid flex-1 content-start gap-6 overflow-y-auto px-6 py-5">
                                    {children(errors)}
                                </div>
                                <SheetFooter className="flex-row justify-end gap-2 border-t px-6 py-4">
                                    <SheetClose asChild>
                                        <Button variant="outline">
                                            Cancelar
                                        </Button>
                                    </SheetClose>
                                    <Button loading={processing} type="submit">
                                        {submit}
                                    </Button>
                                </SheetFooter>
                            </>
                        )}
                    </Form>
                </SheetContent>
            </Sheet>
            <DiscardChangesDialog
                open={asking}
                onOpenChange={setAsking}
                onDiscard={discard}
            />
        </>
    );
}
