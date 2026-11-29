import { TriangleAlert } from 'lucide-react';
import type { ModulesChange } from '@/types';
import Notice from '@/components/humetria/notice';

/** The tools a plan being typed switches off (and from when) and on: said before it is saved. */
export default function ModulesNote({ modules }: { modules: ModulesChange }) {
    return (
        <>
            {modules.removed.length > 0 && (
                <Notice icon={TriangleAlert} data-test="plan-modules-removed">
                    <strong>Se quitan el {modules.removedOn}:</strong>{' '}
                    {modules.removed.join(', ')}.
                </Notice>
            )}
            {modules.added.length > 0 && (
                <p data-test="plan-modules-added" className="text-sm">
                    Se activan hoy: {modules.added.join(', ')}.
                </p>
            )}
        </>
    );
}
