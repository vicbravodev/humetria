import { overviewQuery, weekLinkLabel } from '@/lib/attendance/overview';
import { deadlineText } from '@/lib/attendance/setup';
import type { OverviewFilters } from '@/lib/attendance/overview';
import { centers, index, center, setup } from '@/routes/tenant/attendance';
import { index as corrections } from '@/routes/tenant/attendance/corrections';
import type { AttendanceOverviewProps, OverviewView } from '@/types';

/** What the overview knows that may ask RH for something. */
export type AttentionInput = {
    /** The Monday of the week shown. */
    week: string;
    over: boolean;
    /** The center the overview is narrowed to; empty for every center. */
    center: string;
    counts: AttendanceOverviewProps['counts'];
    pendingCorrections: number;
    /** What the last closed week still lacks, while the one shown is under way; null otherwise. */
    lastClosed: AttendanceOverviewProps['lastClosed'];
    /** Marks made without a connection that nobody reviewed and have flags or are over a week old. */
    offlineNeedsReview: number;
    centersWithoutZones: number;
    /** The people whose week in view went past the internal cap of their base center (criterio 2.3). */
    internalCapExceeded: number;
    findings: AttendanceOverviewProps['setup']['findings'];
    /** How many of the steps of the puesta en marcha are done and the days left to the day it is mandatory. */
    setup: { done: number; total: number; daysLeft: number };
};

/** A thing that asks for RH: how loud it is, what it says and the way to settle it. */
export type AttentionItem = {
    key: string;
    /** `alert` waits for a decision of RH; `warn` is a risk or something missing; `info` only tells (the internal cap). */
    tone: 'alert' | 'warn' | 'info';
    title: string;
    text: string;
    action: string;
    /** A page, or an anchor of this one (`#…`). */
    href: string;
};

const plural = (count: number, one: string, many: string): string =>
    `${count} ${count === 1 ? one : many}`;

/**
 * What needs RH's attention, in the order it blocks most (board A1 «Necesita tu atención»): first what waits for a
 * decision of RH, then the weeks at risk or unanswered, then the centers that cannot take a mark well. Empty when nothing.
 */
export function attentionItems(
    tenantSlug: string,
    input: AttentionInput,
): AttentionItem[] {
    const { counts } = input;
    const tab = (status: OverviewView, week = input.week): string =>
        index(tenantSlug, {
            query: overviewQuery({
                q: '',
                status,
                week,
                center: input.center,
            } satisfies OverviewFilters),
        }).url;
    const closed = closedItems(input.lastClosed, tab);
    const items: (AttentionItem | null)[] = [
        input.pendingCorrections > 0
            ? {
                  key: 'corrections',
                  tone: 'alert',
                  title: `${plural(input.pendingCorrections, 'corrección de día', 'correcciones de día')} por resolver`,
                  text: 'Esperan una decisión tuya: cada una trae las marcas de un día.',
                  action: 'Revisar correcciones',
                  href: corrections(tenantSlug).url,
              }
            : null,
        counts.disputed > 0
            ? {
                  key: 'disputed',
                  tone: 'alert',
                  title:
                      counts.disputed === 1
                          ? '1 persona objetó su semana'
                          : `${counts.disputed} personas objetaron su semana`,
                  text: 'Cada objeción dice qué no está bien: léela y corrige lo que proceda.',
                  action: 'Ver objeciones',
                  href: tab('disputed'),
              }
            : null,
        closed.disputed,
        input.offlineNeedsReview > 0
            ? {
                  key: 'offline',
                  tone: 'alert',
                  title: `${plural(input.offlineNeedsReview, 'marca', 'marcas')} sin conexión por verificar`,
                  text: 'Tienen banderas o llevan más de 7 días. Cuentan en las horas mientras tanto.',
                  action: 'Verificar marcas',
                  href: corrections(tenantSlug, {
                      query: { status: 'offline' },
                  }).url,
              }
            : null,
        counts.at_risk > 0
            ? {
                  key: 'at_risk',
                  tone: 'warn',
                  title: `${plural(counts.at_risk, 'persona', 'personas')} cerca o por encima de un tope legal`,
                  text: 'Más de 4 h extra en un día, extra en más de 4 días o más de 12 h al día.',
                  action: 'Ver quiénes',
                  href: tab('at_risk'),
              }
            : null,
        input.over && counts.pending > 0
            ? {
                  key: 'pending',
                  tone: 'warn',
                  title:
                      counts.pending === 1
                          ? '1 persona no ha confirmado su semana'
                          : `${counts.pending} personas no han confirmado su semana`,
                  text: 'El silencio no cuenta como conformidad: la semana queda sin confirmar.',
                  action: 'Ver quiénes',
                  href: tab('pending'),
              }
            : null,
        closed.pending,
    ];

    return [
        ...items.filter((item) => item !== null),
        ...zoneItems(tenantSlug, input),
        ...capItems(input.internalCapExceeded),
        ...setupItems(tenantSlug, input.setup),
    ];
}

/** Of the last closed week: who disputed it, waiting for RH, and who has not confirmed it. */
function closedItems(
    week: AttentionInput['lastClosed'],
    tab: (status: OverviewView, week: string) => string,
): { disputed: AttentionItem | null; pending: AttentionItem | null } {
    if (week === null) {
        return { disputed: null, pending: null };
    }

    const said = weekLinkLabel(week.start);
    const one = week.disputed === 1;

    return {
        disputed:
            week.disputed === 0
                ? null
                : {
                      key: 'closed_disputed',
                      tone: 'alert',
                      title: `${said}: ${plural(week.disputed, 'persona objetó', 'personas objetaron')}`,
                      text: one
                          ? 'Su objeción dice qué no está bien y espera tu respuesta.'
                          : 'Cada objeción dice qué no está bien y espera tu respuesta.',
                      action: one ? 'Ver la objeción' : 'Ver las objeciones',
                      href: tab('disputed', week.start),
                  },
        pending:
            week.pending === 0
                ? null
                : {
                      key: 'closed_pending',
                      tone: 'warn',
                      title: `${said}: ${plural(week.pending, 'persona', 'personas')} sin confirmar`,
                      text: 'El silencio no cuenta como conformidad: la semana queda sin confirmar.',
                      action: 'Ver esa semana',
                      href: tab('pending', week.start),
                  },
    };
}

/**
 * Who went past the company's own weekly cap of overtime (criterio 2.3): it only tells, never a legal limit, so it comes
 * after what is at risk or missing. Each row of the list below says whose cap and of how many hours.
 */
function capItems(count: number): AttentionItem[] {
    return count === 0
        ? []
        : [
              {
                  key: 'internal_cap',
                  tone: 'info',
                  title: `${plural(count, 'persona pasó', 'personas pasaron')} tu tope interno de horas extra`,
                  text: 'Solo te avisa: no bloquea marcas ni cambia los avisos legales ni el pago doble y triple.',
                  action: 'Ver la semana',
                  href: '#personas',
              },
          ];
}

/** While the registro is not ready, the last row: how far the puesta en marcha is and the way to it. */
function setupItems(
    tenantSlug: string,
    progress: AttentionInput['setup'],
): AttentionItem[] {
    if (progress.done >= progress.total) {
        return [];
    }

    return [
        {
            key: 'setup',
            tone: 'warn',
            title: `Puesta en marcha: ${progress.done} de ${progress.total} pasos listos`,
            text:
                progress.daysLeft === 0
                    ? 'El registro de jornada ya es obligatorio: termina los pasos para que todos puedan marcar.'
                    : `El registro de jornada es obligatorio desde el 1 de enero de 2027: ${deadlineText(progress.daysLeft).toLowerCase()}.`,
            action: 'Seguir con la puesta en marcha',
            href: setup(tenantSlug).url,
        },
    ];
}

/** What is missing in the centers' zones: the ones too small for the policy's precision, and the centers with none. */
function zoneItems(tenantSlug: string, input: AttentionInput): AttentionItem[] {
    return [
        ...input.findings.map((finding): AttentionItem => ({
            key: `zone-${finding.center.id}`,
            tone: 'warn',
            title: `La zona ${finding.zone} de ${finding.center.name} es menor que la precisión de la política`,
            text: `Su radio es de ${finding.radius} m y aceptas lecturas de hasta ${finding.tolerance} m de imprecisión: una marca con señal débil podría parecer dentro sin estarlo.`,
            action: 'Ajustar la zona',
            href: center({
                tenant: tenantSlug,
                workCenter: finding.center.id,
            }).url,
        })),
        ...(input.centersWithoutZones > 0
            ? [
                  {
                      key: 'zones',
                      tone: 'warn',
                      title: `${input.centersWithoutZones} ${input.centersWithoutZones === 1 ? 'centro' : 'centros'} sin zonas`,
                      text: 'Ahí nadie puede marcar con su ubicación.',
                      action: 'Agregar zonas',
                      href: centers(tenantSlug).url,
                  } satisfies AttentionItem,
              ]
            : []),
    ];
}
