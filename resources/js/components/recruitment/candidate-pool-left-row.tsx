import { Briefcase } from 'lucide-react';
import SettingRow from '@/components/humetria/setting-row';
import { Badge } from '@/components/ui/badge';

/** They left the talent pool (C-08): since when, and that their data now keeps only the company's period. */
export default function CandidatePoolLeftRow({ leftOn }: { leftOn: string }) {
    return (
        <SettingRow
            icon={Briefcase}
            title="Bolsa de talento"
            status={<Badge variant="secondary">Salió</Badge>}
            description={`Salió el ${leftOn}. Al terminar su proceso, sus datos se guardan solo el plazo normal y luego se borran.`}
        />
    );
}
