import { router } from '@inertiajs/react';
import Combobox from '@/components/humetria/combobox';
import SharedPeople from '@/components/surveys/detail/shared-people';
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
import { destroy, options, store } from '@/routes/tenant/surveys/shares';
import type { SurveyApplicationTab, SurveyPerson } from '@/types';

const VISIT = { preserveScroll: true, preserveState: true } as const;

/**
 * «Compartir»: whoever is added sees the survey, its applications and its results; what they may do besides depends on
 * their role. Adding or taking someone away happens at once, and goes to the audit log.
 */
export default function ShareDialog({
    survey,
    people,
    status,
    open,
    onOpenChange,
}: {
    survey: { id: string; name: string };
    people: SurveyPerson[];
    /** The tab of applications the detail is on: it stays there after each change. */
    status: SurveyApplicationTab;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();
    const shared = people.filter((person) => !person.creator);
    const stay = status === 'all' ? {} : { query: { status } };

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
                                store.url([tenantSlug, survey.id], stay),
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
                <SharedPeople
                    people={shared}
                    onRemove={(person) =>
                        router.delete(
                            destroy.url(
                                [tenantSlug, survey.id, person.id],
                                stay,
                            ),
                            VISIT,
                        )
                    }
                />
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
