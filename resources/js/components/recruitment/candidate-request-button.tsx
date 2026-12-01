import type { LucideIcon } from 'lucide-react';
import SettingRow from '@/components/humetria/setting-row';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { filedLine } from '@/lib/recruitment/candidate-requests';
import type { DataRequestKind } from '@/types';

/**
 * One ARCO right on the personal link, as a row: what it does and its button, or, while the request is on its way, «En
 * camino» with when they asked and until when the company answers.
 */
export default function CandidateRequestButton({
    kind,
    icon,
    title,
    description,
    filed,
    disabled,
    onClick,
    children,
}: {
    kind: DataRequestKind;
    icon: LucideIcon;
    title: string;
    description: string;
    filed: { receivedOn: string; dueOn: string } | null;
    disabled: boolean;
    onClick: () => void;
    children: string;
}) {
    if (filed !== null) {
        return (
            <SettingRow
                icon={icon}
                title={title}
                status={<Badge variant="warning">En camino</Badge>}
                description={filedLine(kind, filed)}
            />
        );
    }

    return (
        <SettingRow
            icon={icon}
            title={title}
            description={description}
            action={
                <Button
                    variant="outline"
                    className="max-md:h-12 max-md:text-base"
                    disabled={disabled}
                    onClick={onClick}
                >
                    {children}
                </Button>
            }
        />
    );
}
