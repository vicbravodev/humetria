import { Scale } from 'lucide-react';
import Notice from '@/components/humetria/notice';

/** The fixed non-discrimination statement (R6) on every careers page and vacancy: it is the company's, not optional. */
export default function CareersStatement({ statement }: { statement: string }) {
    return (
        <Notice tone="info" icon={Scale} size="portal">
            <p>
                <strong>Igualdad de oportunidades</strong>
            </p>
            <p>{statement}</p>
        </Notice>
    );
}
