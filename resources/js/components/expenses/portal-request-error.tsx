import { usePage } from '@inertiajs/react';
import Notice from '@/components/humetria/notice';

/** Why what the person tried with their request could not be done (it was answered meanwhile, it is its last line…). */
export default function PortalRequestError() {
    const errors = usePage().props.errors;
    const message = errors['request'] ?? errors['lines'];

    return message === undefined ? null : (
        <div role="alert">
            <Notice>{message}</Notice>
        </div>
    );
}
