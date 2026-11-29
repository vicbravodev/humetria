import { Scale } from 'lucide-react';
import Notice from '@/components/humetria/notice';

/** The notice that goes with every draft, on screen and on paper: the model is not legal advice. It has no close button. */
export default function RegulationNotice({ text }: { text: string }) {
    return <Notice icon={Scale}>{text}</Notice>;
}
