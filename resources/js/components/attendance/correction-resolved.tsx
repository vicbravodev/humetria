import { Link } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import Notice from '@/components/humetria/notice';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { resolvedText } from '@/lib/attendance/correction-resolved-text';
import { correctionsQuery } from '@/lib/attendance/corrections';
import { index } from '@/routes/tenant/attendance/corrections';
import type { CorrectionDetail } from '@/types';

/** How a day ended, what was approved and rejected, RH's note and who resolved it; and the way on. */
export default function CorrectionResolved({
    detail,
    pending,
    q,
}: {
    detail: CorrectionDetail;
    /** How many days still wait. */
    pending: number;
    q: string;
}) {
    const tenantSlug = useTenantSlug();
    const text = resolvedText(detail);

    return (
        <Notice tone="info" icon={ShieldCheck} role="status">
            <p className="flex flex-wrap items-center gap-2">
                <strong className="font-semibold">{text.title}</strong>
                <Badge
                    variant={
                        detail.status === 'approved'
                            ? 'success'
                            : detail.status === 'partial'
                              ? 'warning'
                              : 'secondary'
                    }
                >
                    {text.badge}
                </Badge>
            </p>
            <p className="text-pretty tabular-nums">{text.summary}</p>
            {text.note !== null && (
                <p className="ph-mask text-pretty">
                    Tu nota para la persona: «{text.note}»
                </p>
            )}
            {text.who !== null && (
                <p className="text-muted-foreground">{text.who}</p>
            )}
            <Button asChild variant="outline">
                <Link
                    href={index(tenantSlug, {
                        query: correctionsQuery({
                            q,
                            status: pending > 0 ? 'pending' : 'approved',
                        }),
                    })}
                >
                    {pending > 0 ? 'Pasar a la siguiente' : 'Ver aprobadas'}
                </Link>
            </Button>
        </Notice>
    );
}
