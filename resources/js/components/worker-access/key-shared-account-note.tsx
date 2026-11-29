import { Users } from 'lucide-react';
import Notice from '@/components/humetria/notice';

/** The one warning before creating a key: a family iCloud or Google account shares its keys with everyone in it. */
export default function KeySharedAccountNote() {
    return (
        <Notice size="portal" icon={Users}>
            Si comparte su cuenta de iCloud o de Google con su familia, ellos
            también tendrán esta llave. Úsela solo en una cuenta personal.
        </Notice>
    );
}
