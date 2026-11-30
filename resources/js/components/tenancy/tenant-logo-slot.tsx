import { ImageUp } from 'lucide-react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import FileDropZone from '@/components/humetria/file-drop-zone';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import { OptionalMark } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import type { RouteFormDefinition } from '@/wayfinder';

/**
 * One logo of a company in its brand form: the one it has (shown on the page it is made for: the dark version on a dark
 * one), the way to take it off, and the file to change it.
 */
export default function TenantLogoSlot({
    id,
    name,
    label,
    hint,
    current,
    remove,
    onDark = false,
    error,
    optional = false,
}: {
    id: string;
    name: string;
    label: string;
    hint: string;
    current: string | null;
    remove: RouteFormDefinition<'post'>;
    onDark?: boolean;
    error: string | undefined;
    /** Marks it «opcional», as a Label does. */
    optional?: boolean;
}) {
    return (
        <div className="grid gap-2">
            <p className="text-base font-medium">
                {label}
                {optional && <OptionalMark />}
            </p>
            {current !== null && (
                <div
                    className={cn(
                        'flex items-center justify-between gap-4 rounded-lg border bg-card p-4',
                        // Each version is shown where it will be read, whatever the theme: the dark one on a dark surface, the
                        // light one on a white plate (where a dark page without a dark logo shows it).
                        onDark
                            ? 'dark bg-background text-foreground'
                            : 'light text-foreground',
                    )}
                >
                    <img
                        src={current}
                        alt={label}
                        className="h-10 w-auto max-w-48 min-w-0 object-contain object-left"
                    />
                    <ConfirmDialog
                        trigger={
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                aria-label={`Quitar: ${label}`}
                            >
                                Quitar
                            </Button>
                        }
                        title="¿Quitar el logo?"
                        description="Deja de mostrarse en el panel, las encuestas, los reportes y los correos. Puedes subir otro cuando quieras."
                        confirmLabel="Quitar logo"
                        form={remove}
                        preserveScroll
                    />
                </div>
            )}
            <FileDropZone
                id={id}
                name={name}
                accept="image/png,image/jpeg,image/webp"
                icon={ImageUp}
                title={
                    current === null
                        ? 'Arrastra aquí el archivo o elígelo'
                        : 'Cambiar: arrástralo o elígelo'
                }
                hint={hint}
                invalid={error !== undefined}
                describedBy={`${id}-error`}
            />
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}
