import { Badge } from '@/components/ui/badge';

/** Whether the screen reaches the server: a code on the wall that no longer turns must say so, as a Badge in the tone of what is blocked. */
export default function KioskStatus({ online }: { online: boolean }) {
    return (
        <p role="status" className="flex items-center gap-2 text-base">
            {online ? (
                <span className="flex items-center gap-2 text-muted-foreground">
                    <span
                        aria-hidden
                        className="size-2.5 rounded-full bg-primary"
                    />
                    Conectada
                </span>
            ) : (
                <Badge variant="destructive">Sin conexión</Badge>
            )}
        </p>
    );
}
