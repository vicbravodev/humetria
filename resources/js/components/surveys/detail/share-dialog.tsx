import { router } from '@inertiajs/react';
import Combobox from '@/components/humetria/combobox';
import Initials from '@/components/humetria/initials';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { serverSource } from '@/lib/server-options';
import { personRole } from '@/lib/surveys/detail-text';
import { destroy, options, store } from '@/routes/tenant/surveys/shares';
import type { SurveyPerson } from '@/types';

const VISIT = { preserveScroll: true, preserveState: true } as const;

/**
 * «Compartir»: whoever is added sees the survey, its applications and its results; what they may do besides depends on
 * their role. Adding or taking someone away happens at once, and goes to the audit log.
 */
export default function ShareDialog({
    survey,
    people,
    open,
    onOpenChange,
}: {
    survey: { id: string; name: string };
    people: SurveyPerson[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();
    const shared = people.filter((person) => !person.creator);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-lg">
                <DialogTitle>Compartir «{survey.name}»</DialogTitle>
                <DialogDescription>
                    Quien agregues verá la encuesta, sus aplicaciones y sus
                    resultados. Lo que puede hacer depende de su rol: ver, o
                    también gestionar.
                </DialogDescription>
                <div className="grid gap-2">
                    <Label htmlFor="share-member">Agregar a alguien</Label>
                    <Combobox
                        key={shared.length}
                        id="share-member"
                        name="user_id"
                        placeholder="Busca por nombre"
                        source={serverSource(
                            options.url([tenantSlug, survey.id]),
                        )}
                        onChange={(option) =>
                            router.post(
                                store.url([tenantSlug, survey.id]),
                                { user_id: Number(option.value) },
                                VISIT,
                            )
                        }
                    />
                    <p className="text-sm text-muted-foreground">
                        Solo aparecen las personas de la empresa con el permiso
                        de ver encuestas.
                    </p>
                </div>
                {shared.length > 0 && (
                    <ul className="flex flex-col gap-3">
                        {shared.map((person) => (
                            <li
                                key={person.id}
                                className="flex items-center gap-3"
                            >
                                <Initials
                                    name={person.name}
                                    className="size-10"
                                />
                                <div className="flex min-w-0 flex-1 flex-col">
                                    <span className="font-medium">
                                        {person.name}
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {personRole(person)}
                                    </span>
                                </div>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    aria-label={`Quitar a ${person.name}`}
                                    onClick={() =>
                                        router.delete(
                                            destroy.url([
                                                tenantSlug,
                                                survey.id,
                                                person.id,
                                            ]),
                                            VISIT,
                                        )
                                    }
                                >
                                    Quitar
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
                <p className="text-sm text-muted-foreground">
                    Compartir y dejar de compartir quedan en la bitácora.
                </p>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button>Listo</Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
