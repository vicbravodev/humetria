import { usePage } from '@inertiajs/react';
import { Share2 } from 'lucide-react';
import { useState } from 'react';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import ReportLink from '@/components/results/report-link';
import ReportShares from '@/components/results/report-shares';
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
import { store } from '@/routes/tenant/campaigns/shares';
import type { Paginated, ReportShareRow, ShareDurationOption } from '@/types';

/**
 * Opens a temporary link to the report for someone with no account: from 15 minutes to 48 hours. The dialog stays open
 * with the link, which is shown only once, over the links still open.
 */
export default function ShareDialog({
    campaignId,
    durations,
    shares,
}: {
    campaignId: string;
    durations: ShareDurationOption[];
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
            title="Compartir el informe"
            description="Un enlace temporal para que alguien sin cuenta lea el informe. Nunca incluye la Guía I. Puedes revocarlo antes de que venza."
            form={store.form([tenantSlug, campaignId])}
            submit="Crear enlace"
            keepOpen
            cancel="Cerrar"
        >
            {(errors) => (
                <>
                    <div className="grid gap-2">
                        <Label htmlFor="share-duration">Dura</Label>
                        <Select name="duration" defaultValue="24h">
                            <SelectTrigger
                                id="share-duration"
                                aria-describedby="share-duration-error"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {durations.map((duration) => (
                                    <SelectItem
                                        key={duration.value}
                                        value={duration.value}
                                    >
                                        {duration.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError
                            id="share-duration-error"
                            message={errors['duration']}
                        />
                    </div>
                    {link !== undefined && <ReportLink link={link} />}
                    <ReportShares campaignId={campaignId} shares={shares} />
                </>
            )}
        </FormDialog>
    );
}
