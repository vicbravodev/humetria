import { Scale } from 'lucide-react';
import { useState } from 'react';
import SettingRow from '@/components/humetria/setting-row';
import SettingsTextPreview from '@/components/recruitment/settings-text-preview';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

/** The statement of non-discrimination every ad carries (R6): fixed, so it is only read. */
export default function SettingsStatementRow({
    statement,
}: {
    statement: string | null;
}) {
    const [open, setOpen] = useState(false);

    return (
        <SettingRow
            icon={Scale}
            title="Declaración de no discriminación"
            status={<Badge variant="outline">Fija</Badge>}
            description="Sale en cada anuncio: no discriminar y nunca pedir certificado de no embarazo ni prueba de VIH."
            action={
                <Button
                    variant="outline"
                    aria-expanded={open}
                    aria-controls="non-discrimination-text"
                    onClick={() => setOpen(!open)}
                >
                    {open ? 'Ocultar texto' : 'Ver texto'}
                </Button>
            }
        >
            {open && (
                <SettingsTextPreview
                    id="non-discrimination-text"
                    text={statement ?? ''}
                />
            )}
        </SettingRow>
    );
}
