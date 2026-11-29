import Notice from '@/components/humetria/notice';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

/** The center was put on a map zoomed far out: it may be a slip, so saving waits for RH to say it is where they want it. */
export default function ZoneFarNotice({
    confirmed,
    onConfirm,
}: {
    confirmed: boolean;
    onConfirm: (confirmed: boolean) => void;
}) {
    return (
        <Notice
            action={
                <div className="flex items-center gap-2">
                    <Checkbox
                        id="zone-far-confirm"
                        checked={confirmed}
                        onCheckedChange={(value) => onConfirm(value === true)}
                        className="bg-card"
                    />
                    <Label htmlFor="zone-far-confirm">
                        Confirmo que el centro está donde lo quiero
                    </Label>
                </div>
            }
        >
            Pusiste el centro con el mapa muy alejado: puede quedar a kilómetros
            del lugar. Acércate para ubicarlo, o confirma que es aquí.
        </Notice>
    );
}
