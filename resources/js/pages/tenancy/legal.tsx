import { Head } from '@inertiajs/react';
import CompanySettingsFrame from '@/components/company-settings-frame';
import PageHeader from '@/components/humetria/page-header';
import EmployerRegistrationForm from '@/components/tenancy/employer-registration-form';
import LegalCentersTable from '@/components/tenancy/legal-centers-table';
import LegalIdentityCard from '@/components/tenancy/legal-identity-card';
import type { CompanyLegalData, LegalCenterRow, Paginated } from '@/types';

/** «Datos legales»: how the record of the working day names the company (Disposiciones de la STPS, Cuarta II). */
export default function Legal({
    legal,
    employerRegistration,
    centers,
}: {
    legal: CompanyLegalData;
    employerRegistration: string | null;
    centers: Paginated<LegalCenterRow>;
}) {
    return (
        <CompanySettingsFrame>
            <Head title="Datos legales de la empresa" />
            <div className="flex w-full max-w-[880px] flex-col gap-6">
                <PageHeader
                    caption="Configuración"
                    title="Datos legales de la empresa"
                    description="Con estos datos se identifica a la empresa en el registro de la jornada que entregas a la autoridad."
                />
                <LegalIdentityCard legal={legal} />
                <EmployerRegistrationForm registration={employerRegistration} />
                {centers.total > 0 && <LegalCentersTable centers={centers} />}
            </div>
        </CompanySettingsFrame>
    );
}
