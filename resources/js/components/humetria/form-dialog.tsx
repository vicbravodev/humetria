import { Form } from '@inertiajs/react';
import { refused } from '@/lib/flash-toast';
import type { ReactNode } from 'react';
import DiscardChangesDialog from '@/components/humetria/discard-changes-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useDiscardGuard } from '@/hooks/use-discard-guard';
import { cn } from '@/lib/utils';
import type { RouteFormDefinition } from '@/wayfinder';

type Errors = Partial<Record<string, string>>;

type FormDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: ReactNode;
    form: RouteFormDefinition<'post'>;
    submit: string;
    tone?: 'default' | 'destructive';
    /** For a form that needs room beside its fields (a map): wider from the tablet up. */
    wide?: boolean;
    /** The main action waits for something the form asks for (a confirmation) before it can be sent. */
    blocked?: boolean;
    /** The dialog stays open when the server accepts the form, to show what it gave back (a link to copy). */
    keepOpen?: boolean;
    /** The safe action: «Cerrar» when the dialog stays open with what the form gave back. */
    cancel?: string;
    /** The button that opens it, when it has one: focus goes back to it when the dialog closes. */
    trigger?: ReactNode;
    /** When the server refuses the form: to bring the focus back to the field it refused (a password to retype). */
    onError?: () => void;
    /** When the server accepts the form, before it closes: tells that closing apart from giving up. */
    onAccepted?: () => void;
    children: (errors: Errors) => ReactNode;
};

/**
 * A dialog that holds one form (pantallas: Canalizacion, a dialog with its fields, Cancelar and the main action). It
 * closes when the server accepts the form, unless `keepOpen` shows what it gave back; the page behind keeps its scroll.
 * Closed with changes, it asks first.
 */
export default function FormDialog({
    open,
    onOpenChange,
    title,
    description,
    form,
    submit,
    tone = 'default',
    wide = false,
    blocked = false,
    keepOpen = false,
    cancel = 'Cancelar',
    trigger,
    onError,
    onAccepted,
    children,
}: FormDialogProps) {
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
            <Dialog open={open} onOpenChange={requestOpenChange}>
                {trigger !== undefined && (
                    <DialogTrigger asChild>{trigger}</DialogTrigger>
                )}
                <DialogContent
                    onOpenAutoFocus={remember}
                    className={cn(
                        'max-h-[90svh] overflow-y-auto',
                        wide ? 'sm:max-w-lg md:max-w-4xl' : 'sm:max-w-lg',
                    )}
                >
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                    <Form
                        {...form}
                        ref={formRef}
                        options={{ preserveScroll: true }}
                        onSuccess={(page) => {
                            // Refused with its reason in a notice: stays open with what was written.
                            if (refused(page.flash)) {
                                return;
                            }

                            // What the server accepted is no longer a change to lose: closing after it does not ask.
                            remember();
                            onAccepted?.();
                            onOpenChange(keepOpen);
                        }}
                        {...(onError === undefined ? {} : { onError })}
                        noValidate
                        className="grid gap-6"
                    >
                        {({ processing, errors }) => (
                            <>
                                {children(errors)}
                                <DialogFooter className="gap-2">
                                    <DialogClose asChild>
                                        <Button variant="outline">
                                            {cancel}
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        loading={processing}
                                        type="submit"
                                        variant={tone}
                                        disabled={blocked}
                                    >
                                        {submit}
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
            <DiscardChangesDialog
                open={asking}
                onOpenChange={setAsking}
                onDiscard={discard}
            />
        </>
    );
}
