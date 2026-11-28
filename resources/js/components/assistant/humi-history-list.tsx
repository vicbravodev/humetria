import { Trash2 } from 'lucide-react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import type { DayGroup } from '@/lib/assistant/history';

/** The conversations under their day (Hoy, Esta semana, Antes): open one, or delete it after asking. */
export default function HumiHistoryList({
    groups,
    openId,
    onOpen,
    onRemove,
}: {
    groups: readonly DayGroup[];
    openId: string | null;
    onOpen: (id: string) => void;
    onRemove: (id: string) => void;
}) {
    return (
        <div className="flex flex-col gap-3">
            {groups.map((group) => (
                <section key={group.label} className="flex flex-col gap-0.5">
                    <h2 className="px-3 py-1 text-caption text-muted-foreground uppercase">
                        {group.label}
                    </h2>
                    <ul className="flex flex-col gap-0.5">
                        {group.rows.map((row) => (
                            <li
                                key={row.id}
                                className="flex items-center rounded-md hover:bg-accent has-[[aria-current=true]]:bg-accent"
                            >
                                <button
                                    type="button"
                                    onClick={() => onOpen(row.id)}
                                    aria-current={
                                        row.id === openId ? 'true' : undefined
                                    }
                                    className="min-h-11 min-w-0 flex-1 truncate rounded-md px-3 text-left text-base font-medium focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring"
                                >
                                    {row.title}
                                </button>
                                <ConfirmDialog
                                    trigger={
                                        <button
                                            type="button"
                                            aria-label={`Borrar la conversación ${row.title}`}
                                            className="flex size-11 shrink-0 items-center justify-center rounded-md text-muted-foreground hover:text-destructive focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring"
                                        >
                                            <Trash2
                                                aria-hidden
                                                className="size-4"
                                            />
                                        </button>
                                    }
                                    title="¿Borrar la conversación?"
                                    description={`«${row.title}» sale de tu historial y no se puede recuperar.`}
                                    confirmLabel="Borrar conversación"
                                    onConfirm={() => onRemove(row.id)}
                                />
                            </li>
                        ))}
                    </ul>
                </section>
            ))}
        </div>
    );
}
