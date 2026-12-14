import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { SheetClose, SheetFooter } from '@/components/ui/sheet';

/** The foot of the panel, fixed under its divider: a second way out when there is one, «Cancelar» and the action. */
export default function FormSheetFooter({
    processing,
    submit,
    tone,
    secondary,
}: {
    processing: boolean;
    submit: string;
    tone: 'default' | 'destructive';
    secondary: ReactNode;
}) {
    return (
        <SheetFooter className="flex-row justify-end gap-2 border-t px-6 py-4">
            {secondary !== undefined && (
                <div className="mr-auto">{secondary}</div>
            )}
            <SheetClose asChild>
                <Button variant="outline">Cancelar</Button>
            </SheetClose>
            <Button loading={processing} type="submit" variant={tone}>
                {submit}
            </Button>
        </SheetFooter>
    );
}
