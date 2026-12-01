import PrivacyAnswerDialog from '@/components/recruitment/privacy-answer-dialog';
import PrivacyCancelDialog from '@/components/recruitment/privacy-cancel-dialog';
import PrivacyDeliveryDialog from '@/components/recruitment/privacy-delivery-dialog';
import PrivacyRectifyDialog from '@/components/recruitment/privacy-rectify-dialog';
import type { DataRequestRow, PrivacyAction } from '@/types';

/** The dialog of what RH chose to do with a request from its menu or the urgent notice. */
export default function PrivacyActionDialog({
    acting,
    today,
    blockDays,
    onClose,
}: {
    acting: { request: DataRequestRow; action: PrivacyAction };
    today: string;
    blockDays: number;
    onClose: () => void;
}) {
    const { request, action } = acting;

    switch (action) {
        case 'answer':
            return <PrivacyAnswerDialog request={request} onClose={onClose} />;
        case 'deliver':
            return (
                <PrivacyDeliveryDialog
                    request={request}
                    today={today}
                    onClose={onClose}
                />
            );
        case 'rectify':
            return <PrivacyRectifyDialog request={request} onClose={onClose} />;
        case 'cancel':
            return (
                <PrivacyCancelDialog
                    request={request}
                    blockDays={blockDays}
                    onClose={onClose}
                />
            );
    }
}
