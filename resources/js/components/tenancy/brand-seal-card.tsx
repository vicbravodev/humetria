import { Award } from 'lucide-react';
import Seal from '@/components/humetria/seal';
import SettingRow from '@/components/humetria/setting-row';

/** The seal «hecho con humetría» beside the company's brand: shown, never offered to hide (it is the price of the basic brand). */
export default function BrandSealCard() {
    return (
        <div className="flex flex-col gap-6 card p-6 [&>section:first-child]:border-t-0 [&>section:first-child]:pt-0">
            <SettingRow
                icon={Award}
                title="Sello «hecho con humetría»"
                description="Acompaña a tu marca, pequeño y en gris, al pie del portal, las encuestas, los reportes y los correos. Va en todos los planes."
            >
                <div className="flex justify-center rounded-lg border bg-card p-4">
                    <Seal className="h-4" />
                </div>
            </SettingRow>
        </div>
    );
}
