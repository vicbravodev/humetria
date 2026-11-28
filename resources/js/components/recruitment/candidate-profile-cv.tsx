import { Download, FileText } from 'lucide-react';
import IconTile from '@/components/humetria/icon-tile';
import CandidateProfileSection from '@/components/recruitment/candidate-profile-section';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { shortDate } from '@/lib/calendar-date';
import { formatAmount } from '@/lib/usage';
import { show } from '@/routes/tenant/recruitment/candidates/files';
import type { ProfileCv } from '@/types';

/**
 * The current CV, the latest one sent, with its download; the older versions under it, never overwritten. Every download
 * goes to the audit trail.
 */
export default function CandidateProfileCv({
    candidateId,
    cvs,
}: {
    candidateId: string;
    cvs: ProfileCv[];
}) {
    const tenantSlug = useTenantSlug();
    const [current, ...older] = cvs;
    const href = (cv: ProfileCv) =>
        show.url({ tenant: tenantSlug, candidate: candidateId, file: cv.id });

    return (
        <CandidateProfileSection id="cv" title="CV">
            {current === undefined ? (
                <p className="text-sm text-muted-foreground">
                    Aún no hay CV. Llega cuando la persona lo manda al
                    postularse o cuando RH lo agrega.
                </p>
            ) : (
                <>
                    <div className="flex items-center gap-3">
                        <IconTile icon={FileText} />
                        <span className="flex min-w-0 flex-col">
                            <span className="font-medium [overflow-wrap:anywhere]">
                                {current.name}
                            </span>
                            <span className="text-sm text-muted-foreground">
                                {formatAmount(current.bytes, 'bytes')} · versión{' '}
                                {cvs.length} de {cvs.length} ·{' '}
                                {current.readable
                                    ? 'texto legible'
                                    : 'sin texto legible'}
                            </span>
                        </span>
                    </div>
                    <Button variant="outline" asChild>
                        <a href={href(current)} download>
                            <Download aria-hidden />
                            Descargar CV
                        </a>
                    </Button>
                </>
            )}
            {older.length > 0 && (
                <ul className="flex flex-col text-sm">
                    {older.map((cv, index) => (
                        <li
                            key={cv.id}
                            className="flex items-center justify-between gap-3 border-t py-2.5"
                        >
                            <span className="min-w-0 text-muted-foreground">
                                Versión {older.length - index} ·{' '}
                                {shortDate(cv.uploadedOn)}
                            </span>
                            <a
                                href={href(cv)}
                                download
                                className="relative font-medium underline-offset-4 after:absolute after:inset-x-0 after:-inset-y-3.5 after:content-[''] hover:underline"
                            >
                                Descargar
                            </a>
                        </li>
                    ))}
                </ul>
            )}
            <p className="text-sm text-muted-foreground">
                Abrir o descargar el CV queda en la bitácora.
            </p>
        </CandidateProfileSection>
    );
}
