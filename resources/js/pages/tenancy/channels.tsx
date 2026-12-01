import { Head } from '@inertiajs/react';
import CompanySettingsFrame from '@/components/company-settings-frame';
import PageHeader from '@/components/humetria/page-header';
import ChannelsNotices from '@/components/tenancy/channels-notices';
import CompanyChannelsForm from '@/components/tenancy/company-channels-form';
import NoticeTopicsTable from '@/components/tenancy/notice-topics-table';
import type { CompanyChannelsPage } from '@/types';

/** «Canales de comunicación» (the owner's): through which channels the company's people are written to. */
export default function Channels(props: CompanyChannelsPage) {
    return (
        <CompanySettingsFrame>
            <Head title="Canales de comunicación" />
            <div className="flex w-full max-w-[880px] flex-col gap-8">
                <PageHeader
                    caption="Configuración"
                    title="Canales de comunicación"
                    description="Por dónde les escribe Humetría a las personas de tu empresa: invitaciones a las encuestas y avisos de sus trámites."
                />
                <ChannelsNotices page={props} />
                <CompanyChannelsForm page={props} />
                {props.whatsAppAvailable && <NoticeTopicsTable page={props} />}
            </div>
        </CompanySettingsFrame>
    );
}
