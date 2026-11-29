import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Draft } from '@/lib/complaints/form';

/** Who files a confidential complaint: the name the handlers read and, optional, how to reach them. */
export default function ReporterFields({
    draft,
    onChange,
}: {
    draft: Draft;
    onChange: (changes: Partial<Draft>) => void;
}) {
    return (
        <div className="grid gap-4">
            <div className="grid gap-2">
                <Label htmlFor="reporter-name">Su nombre</Label>
                <Input
                    id="reporter-name"
                    value={draft.reporterName}
                    maxLength={150}
                    autoComplete="off"
                    onChange={(event) =>
                        onChange({ reporterName: event.target.value })
                    }
                />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="reporter-contact">
                    Cómo contactarle (opcional)
                </Label>
                <Input
                    id="reporter-contact"
                    value={draft.reporterContact}
                    maxLength={200}
                    autoComplete="off"
                    onChange={(event) =>
                        onChange({
                            reporterContact: event.target.value,
                        })
                    }
                />
            </div>
        </div>
    );
}
