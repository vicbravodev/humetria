import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

/**
 * Above the days while they are cards (up to 1280 px), where the table's header with its box is hidden: choose every day
 * of the page to decide them together.
 */
export default function OvertimeChooseAll({
    all,
    onToggleAll,
}: {
    all: boolean;
    onToggleAll: (checked: boolean) => void;
}) {
    return (
        <div className="flex items-center gap-2.5 xl:hidden">
            <Checkbox
                id="overtime-choose-all"
                checked={all}
                onCheckedChange={(value) => onToggleAll(value === true)}
            />
            <Label htmlFor="overtime-choose-all">
                Elegir todos los días de la página
            </Label>
        </div>
    );
}
