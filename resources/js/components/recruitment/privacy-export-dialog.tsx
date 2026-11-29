import { useState } from 'react';
import Combobox from '@/components/humetria/combobox';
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
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { serverSource } from '@/lib/server-options';
import { candidates, exportMethod } from '@/routes/tenant/recruitment/privacy';

/**
 * «Exportar datos de un candidato»: anyone not blocked, searched by name or email; the copy downloads as a ZIP. A download
 * is a plain visit, not a form of Inertia.
 */
export default function PrivacyExportDialog() {
    const tenant = useTenantSlug();
    const [candidate, setCandidate] = useState<string | null>(null);

    return (
        <Dialog onOpenChange={() => setCandidate(null)}>
            <DialogTrigger asChild>
                <Button variant="outline">
                    Exportar datos de un candidato
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-lg">
                <DialogTitle>Exportar datos de un candidato</DialogTitle>
                <DialogDescription>
                    Un ZIP con datos.json (contacto, postulaciones, respuestas,
                    notas, evaluaciones y la de la IA) y sus archivos. La copia
                    queda en la bitácora.
                </DialogDescription>
                <div className="grid gap-2">
                    <Label htmlFor="privacy-candidate">Candidato</Label>
                    <Combobox
                        id="privacy-candidate"
                        name="candidate"
                        source={serverSource(candidates.url(tenant))}
                        placeholder="Busca por nombre o correo"
                        onChange={(option) => setCandidate(option.value)}
                    />
                </div>
                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="outline">Cancelar</Button>
                    </DialogClose>
                    <Button
                        disabled={candidate === null}
                        onClick={() =>
                            candidate !== null &&
                            window.location.assign(
                                exportMethod.url({ tenant, candidate }),
                            )
                        }
                    >
                        Exportar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
