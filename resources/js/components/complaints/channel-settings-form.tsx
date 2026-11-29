import { Form } from '@inertiajs/react';
import ChannelSettingsFields from '@/components/complaints/channel-settings-fields';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { activate } from '@/routes/tenant/complaints/channel';
import type { ChannelBounds, ChannelSettings } from '@/types';

/** The written procedure and the deadlines of a channel that is not active yet; saving them activates it. */
export default function ChannelSettingsForm({
    settings,
    bounds,
}: {
    settings: ChannelSettings;
    bounds: ChannelBounds;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <Form
            {...activate.form(tenantSlug)}
            options={{ preserveScroll: true }}
            noValidate
            className="flex flex-col gap-6"
        >
            {({ processing, errors, recentlySuccessful }) => (
                <>
                    <ChannelSettingsFields
                        settings={settings}
                        bounds={bounds}
                        errors={errors}
                    />
                    <div className="flex justify-end border-t pt-4">
                        <Button loading={processing} done={recentlySuccessful}>
                            Activar el canal
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
