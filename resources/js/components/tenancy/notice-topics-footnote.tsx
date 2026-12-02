import { messagePrice } from '@/lib/notice-topics';
import type { CompanyChannelsPage } from '@/types';

/** What the cost of «Avisos» is made of, where the notices stop, and that only counts are shown. */
export default function NoticeTopicsFootnote({
    page,
}: {
    page: CompanyChannelsPage;
}) {
    return (
        <div className="grid max-w-[620px] gap-1 text-sm text-muted-foreground">
            <p>
                El costo es aproximado: los avisos aceptados de cada tema en los
                últimos 30 días, a {messagePrice(page.whatsAppPrice)} más IVA
                cada uno. Algunos avisos e invitaciones Meta los cobra como
                marketing, a ≈ {messagePrice(page.marketingPrice)} más IVA, y
                entran a esa tarifa. «—»: sin envíos todavía.
            </p>
            <p>
                Los avisos se detienen al 80 % del tope del mes; lo demás queda
                para invitaciones y lanzamientos. Solo verás cuántas personas
                apagaron un tema, nunca quiénes.
            </p>
        </div>
    );
}
