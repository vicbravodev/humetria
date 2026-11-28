import { useState } from "react";
import DatePicker from "@/components/humetria/date-picker";
import FormDialog from "@/components/humetria/form-dialog";
import InputError from "@/components/humetria/input-error";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { useTenantSlug } from "@/hooks/use-tenant-slug";
import { extend } from "@/routes/tenant/campaigns";

/** Gives people more days to answer; the last day only moves later. */
export default function ExtendDialog({
    campaignId,
    closesOn,
    min,
}: {
    campaignId: string;
    closesOn: string | null;
    min: string;
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);

    return (
        <>
            <Button variant="outline" onClick={() => setOpen(true)}>
                Extender fecha
            </Button>
            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title="Extender la fecha de cierre"
                description={`${closesOn === null ? "" : `Ahora cierra el ${closesOn}. `}Las personas pueden contestar hasta el final del nuevo día.`}
                form={extend.form([tenantSlug, campaignId])}
                submit="Extender"
            >
                {(errors) => (
                    <div className="grid gap-2">
                        <Label htmlFor="extend-closes_on">
                            Nuevo último día
                        </Label>
                        <DatePicker
                            id="extend-closes_on"
                            name="closes_on"
                            min={min}
                            invalid={errors["closes_on"] !== undefined}
                            describedBy="extend-closes_on-error"
                        />
                        <InputError
                            id="extend-closes_on-error"
                            message={errors["closes_on"]}
                        />
                    </div>
                )}
            </FormDialog>
        </>
    );
}
