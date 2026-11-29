import { usePage } from '@inertiajs/react';
import { Share2 } from 'lucide-react';
import { useState } from 'react';
import ReportShares from '@/components/compensation/report-shares';
import ShareLink from '@/components/compensation/share-link';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { store } from '@/routes/tenant/compensation/scenarios/shares';
import type { Paginated, ReportShareRow } from '@/types';

/** The days a link may last: a week at most, which the database holds too. */
const DAYS = [1, 2, 3, 5, 7];

/**
 * Opens a temporary link to the report for someone with no account: from 1 to 7 days. The dialog stays open with the link,
 * which is shown only once, over the links still open.
 */
export default function ShareDialog({
    scenarioId,
    shares,
}: {
    scenarioId: string;
    shares: Paginated<ReportShareRow>;
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);
    const link = usePage().flash.reportLink;

    return (
        <FormDialog
            open={open}
            onOpenChange={setOpen}
            trigger={
                <Button variant="outline">
                    <Share2 aria-hidden="true" />
                    Compartir
                </Button>
            }
            title="Compartir el reporte"
            description="Un enlace temporal para que alguien sin cuenta lea el reporte. Los grupos de pocas personas salen juntos como «Otros», y nunca incluye el anexo por persona. Puedes revocarlo antes de que venza."
            form={store.form({ tenant: tenantSlug, scenario: scenarioId })}
            submit="Crear enlace"
            keepOpen
            cancel="Cerrar"
        >
            {(errors) => (
                <>
                    <div className="grid gap-2">
                        <Label htmlFor="share-days">Dura</Label>
                        <Select name="days" defaultValue="3">
                            <SelectTrigger
                                id="share-days"
                                aria-describedby="share-days-error"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {DAYS.map((days) => (
                                    <SelectItem key={days} value={String(days)}>
                                        {days === 1 ? '1 día' : `${days} días`}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError
                            id="share-days-error"
                            message={errors['days']}
                        />
                    </div>
                    {link !== undefined && <ShareLink link={link} />}
                    <ReportShares scenarioId={scenarioId} shares={shares} />
                </>
            )}
        </FormDialog>
    );
}
