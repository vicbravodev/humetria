import SubscriptionPlanFields from '@/components/billing/subscription-plan-fields';
import SubscriptionPreviewPanel from '@/components/billing/subscription-preview-panel';
import SubscriptionPriceFields from '@/components/billing/subscription-price-fields';
import SubscriptionSizeFields from '@/components/billing/subscription-size-fields';
import type { PlanDefaults } from '@/lib/billing-form';
import type {
    AccountKind,
    Plan,
    PriceProfile,
    SubscriptionPreview,
    SubscriptionStatus,
} from '@/types';

/** The fields of a company's plan and the price beside them: what the panel shows, with its state held above. */
export default function SubscriptionFormBody({
    defaults,
    accountKind,
    union,
    choice,
    status,
    preview,
    errors,
    onChoice,
    onStatus,
}: {
    defaults: PlanDefaults;
    accountKind: AccountKind;
    union: boolean;
    choice: { plan: Plan; profile: PriceProfile };
    status: SubscriptionStatus;
    preview: SubscriptionPreview | null;
    errors: Partial<Record<string, string>>;
    onChoice: (next: { plan: Plan; profile: PriceProfile }) => void;
    onStatus: (status: SubscriptionStatus) => void;
}) {
    return (
        <>
            <div className="grid gap-5">
                <SubscriptionPlanFields
                    accountKind={accountKind}
                    union={union}
                    plan={choice.plan}
                    profile={choice.profile}
                    onChange={onChoice}
                    errors={errors}
                />
                <SubscriptionSizeFields
                    union={union}
                    seats={defaults.seats}
                    centers={defaults.centers}
                    status={status}
                    onStatus={onStatus}
                    errors={errors}
                />
                <SubscriptionPriceFields
                    startsOn={defaults.startsOn}
                    price={defaults.price}
                    validUntil={defaults.validUntil}
                    errors={errors}
                />
            </div>
            <SubscriptionPreviewPanel preview={preview} />
        </>
    );
}
