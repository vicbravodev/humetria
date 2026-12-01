import { Sparkles } from 'lucide-react';
import SettingRow from '@/components/humetria/setting-row';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

/** The review of the CV with AI (C-11): the opposition, or that they opposed it and a person reads their CV. */
export default function CandidateAiRow({
    opposesAi,
    disabled,
    onOppose,
}: {
    opposesAi: boolean;
    disabled: boolean;
    onOppose: () => void;
}) {
    if (opposesAi) {
        return (
            <SettingRow
                icon={Sparkles}
                title="Revisión de su CV con IA"
                status={<Badge variant="secondary">Se opuso</Badge>}
                description="Una persona revisa su CV, sin herramientas de IA."
            />
        );
    }

    return (
        <SettingRow
            icon={Sparkles}
            title="Revisión de su CV con IA"
            description="Una herramienta compara su CV con la vacante. Una persona siempre revisa; puede pedir que solo una persona lo lea."
            action={
                <Button
                    variant="outline"
                    className="max-md:h-12 max-md:text-base"
                    disabled={disabled}
                    onClick={onOppose}
                >
                    Me opongo a la revisión con IA
                </Button>
            }
        />
    );
}
