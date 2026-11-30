import { Head, usePage } from '@inertiajs/react';
import { Smartphone } from 'lucide-react';
import CompanySettingsFrame from '@/components/company-settings-frame';
import Notice from '@/components/humetria/notice';
import PageHeader from '@/components/humetria/page-header';
import BrandAppCard from '@/components/tenancy/brand-app-card';
import BrandColorCard from '@/components/tenancy/brand-color-card';
import BrandLogoCard from '@/components/tenancy/brand-logo-card';
import BrandMailCard from '@/components/tenancy/brand-mail-card';
import BrandPreview from '@/components/tenancy/brand-preview';
import BrandSealCard from '@/components/tenancy/brand-seal-card';
import type { BrandPage } from '@/types';

/** «Configuración › Marca» (the owner's): what the company's panel, portal, surveys and emails wear, with a preview. */
export default function Brand(props: BrandPage) {
    const name = usePage().props.brand?.name ?? '';

    return (
        <CompanySettingsFrame>
            <Head title="Marca" />
            <PageHeader
                caption="Configuración"
                title="Marca"
                description={`Tu logo, tu color y el ícono de la app: así ven tu gente y tu equipo el panel, el portal, las encuestas y los correos de ${name}.`}
            />
            {props.appIcon === null && (
                <Notice tone="info" icon={Smartphone}>
                    <strong>Empieza por el ícono de la app.</strong> En iPhone
                    el ícono no cambia después de instalar la app: súbelo antes
                    de invitar a tu gente a instalarla.
                </Notice>
            )}
            <div className="grid items-start gap-8 min-[1440px]:grid-cols-[minmax(0,1fr)_300px]">
                <div className="flex min-w-0 flex-col gap-6">
                    <BrandLogoCard
                        logo={props.logo}
                        darkLogo={props.darkLogo}
                    />
                    <BrandColorCard color={props.color} accent={props.accent} />
                    <BrandAppCard page={props} />
                    <BrandMailCard page={props} />
                    <BrandSealCard />
                </div>
                <BrandPreview name={name} page={props} />
            </div>
        </CompanySettingsFrame>
    );
}
