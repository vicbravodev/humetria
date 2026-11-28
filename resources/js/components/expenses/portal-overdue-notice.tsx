import Notice from '@/components/humetria/notice';
import { shortDate } from '@/lib/leave/format';

/** An advance in review past its day that waits on the person: a rejected receipt to replace, or to talk with accounting. */
export default function PortalOverdueNotice({ dueOn }: { dueOn: string }) {
    return (
        <Notice>
            <strong>Su anticipo venció el {shortDate(dueOn)}</strong> con un
            comprobante rechazado. Reemplácelo o quítelo cuanto antes, o hable
            con contabilidad para resolverlo.
        </Notice>
    );
}
