import type { CSSProperties } from 'react';
import { easeInOut, enter, lerp, tween } from '../../ease';
import { Cursor, FlyDot, easeBack, pop, swapIn, swapOut } from '../../kit/fx';
import type { SceneProps } from '../../kit/schema';
import { useTheme } from '../../kit/themes';
import { dur, radius, stagger } from '../../kit/tokens';
import { Button, Card, CheckBadge, Icon, Phone, Tag } from '../../kit/ui';

const Pill = ({ label, warn = false }: { label: string; warn?: boolean }) => {
    const c = useTheme();
    return (
        <div style={{ display: 'inline-flex', alignItems: 'center', gap: 8, height: 40, padding: '0 14px', borderRadius: 99, background: warn ? c.warnBg : c.accent, color: warn ? c.warnFg : c.primary, fontSize: 26, fontWeight: 500, whiteSpace: 'nowrap' }}>
            <span style={{ width: 8, height: 8, borderRadius: 99, background: warn ? c.warn : c.primary }} />
            {label}
        </div>
    );
};

const Outline = ({ label, style }: { label: string; style?: CSSProperties }) => {
    const c = useTheme();
    return (
        <div style={{ height: 60, boxSizing: 'border-box', padding: '0 22px', display: 'flex', alignItems: 'center', justifyContent: 'center', borderRadius: radius.control, border: `2px solid color-mix(in srgb, ${c.fg} 38%, transparent)`, fontSize: 26, fontWeight: 600, whiteSpace: 'nowrap', ...style }}>
            {label}
        </div>
    );
};

const Row = ({ k, v, style }: { k: string; v: string; style?: CSSProperties }) => {
    const c = useTheme();
    return (
        <div style={{ height: 62, display: 'flex', alignItems: 'center', justifyContent: 'space-between', borderBottom: `1px solid ${c.border}`, ...style }}>
            <div style={{ fontSize: 26, color: c.mutedFg }}>{k}</div>
            <div style={{ fontSize: 28, fontWeight: 600 }}>{v}</div>
        </div>
    );
};

const press = (f: number, at: number): number => tween(f, at - 3, 6) * (1 - tween(f, at + 3, 6));

// ───────────────────────── 1. Pide desde su celular ─────────────────────────
// «Nueva solicitud» en el portal: Anticipo (dinero antes) o Reembolso (ya lo pagó), para qué es, fechas y cuánto estima.
const PH = { left: 250, top: 236, w: 360, h: 574 } as const;

export const RequestScene = ({ f, audioAt }: SceneProps) => {
    const c = useTheme();
    const SEND = audioAt + 56;
    const sent = tween(f, SEND + 6, dur.morph, easeInOut);
    return (
        <>
            <Phone style={{ left: PH.left, top: PH.top, width: PH.w, height: PH.h, ...enter(f, 2, { dur: dur.scene, x: -30, y: 0 }) }}>
                <div style={{ position: 'absolute', left: 22, right: 22, top: 62, opacity: swapOut(sent) }}>
                    <div style={{ fontSize: 30, fontWeight: 600 }}>Nueva solicitud</div>
                    <div style={{ marginTop: 14, display: 'flex', gap: 8, padding: 8, borderRadius: 14, background: c.muted }}>
                        {['Anticipo', 'Reembolso'].map((t, i) => (
                            <div key={t} style={{ flex: 1, height: 50, display: 'flex', alignItems: 'center', justifyContent: 'center', borderRadius: 10, background: i === 0 ? c.card : 'transparent', fontSize: 26, fontWeight: i === 0 ? 600 : 500, color: i === 0 ? c.fg : c.mutedFg }}>{t}</div>
                        ))}
                    </div>
                    <div style={{ marginTop: 16, fontSize: 26, color: c.mutedFg }}>¿Para qué es?</div>
                    <div style={{ marginTop: 6, height: 56, boxSizing: 'border-box', borderRadius: 10, border: `1px solid ${c.border}`, display: 'flex', alignItems: 'center', padding: '0 14px', fontSize: 26, opacity: tween(f, audioAt + 10, dur.enter) }}>Curso en Monterrey</div>
                    <div style={{ marginTop: 14, fontSize: 26, color: c.mutedFg }}>Cuánto estima</div>
                    <div style={{ marginTop: 6, height: 56, boxSizing: 'border-box', borderRadius: 10, border: `1px solid ${c.border}`, display: 'flex', alignItems: 'center', justifyContent: 'space-between', padding: '0 14px', fontSize: 26, opacity: tween(f, audioAt + 24, dur.enter) }}>
                        <span>$4,950.00</span>
                        <span style={{ color: c.mutedFg }}>MXN</span>
                    </div>
                    <Button label="Enviar solicitud" pressed={press(f, SEND)} style={{ marginTop: 18, width: '100%', boxSizing: 'border-box', justifyContent: 'center' }} />
                </div>
                <div style={{ position: 'absolute', left: 26, right: 26, top: 170, textAlign: 'center', opacity: swapIn(sent) }}>
                    <CheckBadge size={96} style={{ margin: '0 auto', transform: `scale(${lerp(0.7, 1, sent)})` }} />
                    <div style={{ marginTop: 24, fontSize: 30, fontWeight: 600 }}>Solicitud enviada</div>
                    <div style={{ marginTop: 8, fontSize: 26, color: c.mutedFg }}>Ahora la ve su jefe</div>
                </div>
            </Phone>
            <Card style={{ left: 750, top: 250, width: 1060, height: 540, ...enter(f, 8, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, fontSize: 26, color: c.mutedFg }}>Anticipo · Raúl Zamora Tovar</div>
                <div style={{ position: 'absolute', left: 40, top: 70, fontSize: 36, fontWeight: 600 }}>Curso de hidráulica en Monterrey</div>
                <div style={{ position: 'absolute', left: 40, right: 40, top: 150 }}>
                    {[
                        ['Fechas', '1 al 4 de noviembre', audioAt + 12],
                        ['Hospedaje', '$2,400.00 MXN', audioAt + 20],
                        ['Transporte y comidas', '$2,550.00 MXN', audioAt + 28],
                    ].map(([k, v, at]) => (
                        <Row key={String(k)} k={String(k)} v={String(v)} style={{ opacity: tween(f, Number(at), dur.enter) }} />
                    ))}
                    <div style={{ marginTop: 18, display: 'flex', alignItems: 'center', justifyContent: 'space-between', opacity: tween(f, audioAt + 36, dur.enter) }}>
                        <div style={{ fontSize: 28, fontWeight: 600 }}>Total estimado</div>
                        <div style={{ fontSize: 40, fontWeight: 600, color: c.primary }}>$4,950.00 MXN</div>
                    </div>
                </div>
                <div style={{ position: 'absolute', left: 40, bottom: 40, ...pop(f, SEND + 30) }}>
                    <Pill label="Con su jefe" warn />
                </div>
            </Card>
            {Array.from({ length: 6 }, (_, k) => (
                <FlyDot key={k} f={f} start={SEND + 8 + k * 3} len={24} from={{ x: PH.left + 180, y: 640 }} to={{ x: 840 + k * 30, y: 745 }} lift={70} size={16} />
            ))}
            <Cursor f={f} path={[{ at: SEND - 18, x: 700, y: 760 }, { at: SEND - 2, x: PH.left + 200, y: 662 }]} clicks={[SEND]} />
        </>
    );
};

// ───────────────────────── 2. Aprueba su jefe ─────────────────────────
// La línea de mando sale del organigrama (ReportingLines); el jefe decide en «Gastos de su equipo» de su portal y, en un
// anticipo, sigue contabilidad.
const CHAIN = [
    { who: 'Raúl Zamora Tovar', role: 'Pide el anticipo' },
    { who: 'Jorge Villarreal Ibarra', role: 'Su jefe · nivel 1 de 1' },
    { who: 'Contabilidad', role: 'Lo entrega y revisa' },
] as const;
const NODE_Y = (i: number): number => 250 + 104 + i * 140;

export const ApproveScene = ({ f, audioAt }: SceneProps) => {
    const c = useTheme();
    const APPROVE = audioAt + 36;
    const ok = tween(f, APPROVE + 4, dur.morph, easeBack);
    const step = (i: number): number => (i === 0 ? 1 : i === 1 ? tween(f, audioAt + 10, dur.enter) : tween(f, APPROVE + 24, dur.enter));
    return (
        <>
            <Card style={{ left: 110, top: 250, width: 900, height: 540, ...enter(f, 2, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, fontSize: 34, fontWeight: 600 }}>Quién decide, según el organigrama</div>
                {CHAIN.map((n, i) => {
                    const on = step(i);
                    return (
                        <div key={n.who} style={{ position: 'absolute', left: 40, right: 40, top: NODE_Y(i) - 250, height: 112, boxSizing: 'border-box', borderRadius: radius.control, background: `color-mix(in srgb, ${c.accent} ${on * 100}%, ${c.muted})`, border: `${on > 0.5 ? 2 : 1}px solid ${on > 0.5 ? c.primary : c.border}`, display: 'flex', alignItems: 'center', gap: 20, padding: '0 24px', ...enter(f, 6 + i * stagger, { dur: dur.enter, y: 8 }) }}>
                            <div style={{ width: 56, height: 56, borderRadius: 99, background: c.card, border: `1px solid ${c.border}`, display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 26, fontWeight: 600, color: c.primary }}>{i + 1}</div>
                            <div style={{ flex: 1 }}>
                                <div style={{ fontSize: 28, fontWeight: 600 }}>{n.who}</div>
                                <div style={{ fontSize: 26, color: c.mutedFg }}>{n.role}</div>
                            </div>
                            {i === 1 && ok > 0.01 ? <CheckBadge size={40} style={{ opacity: ok, transform: `scale(${lerp(0.5, 1, ok)})` }} /> : null}
                        </div>
                    );
                })}
            </Card>
            <Phone style={{ left: 1200, top: 236, width: 360, height: 574, ...enter(f, 8, { dur: dur.scene, x: 30, y: 0 }) }}>
                <div style={{ position: 'absolute', left: 22, right: 22, top: 62 }}>
                    <div style={{ fontSize: 30, fontWeight: 600, lineHeight: 1.2 }}>Gastos de su equipo</div>
                    <div style={{ marginTop: 16, height: 384, boxSizing: 'border-box', borderRadius: 16, border: `1px solid ${c.border}`, background: c.card, padding: '16px 16px' }}>
                        <div style={{ fontSize: 27, fontWeight: 600 }}>Raúl Zamora Tovar</div>
                        <div style={{ marginTop: 4, fontSize: 26, lineHeight: 1.25, color: c.mutedFg }}>Anticipo · Curso en Monterrey</div>
                        <div style={{ marginTop: 10, fontSize: 30, fontWeight: 600 }}>$4,950.00</div>
                        <div style={{ position: 'relative', marginTop: 16, height: 130 }}>
                            <div style={{ position: 'absolute', inset: 0, display: 'flex', flexDirection: 'column', gap: 10, opacity: swapOut(ok) }}>
                                <Button label="Aprobar" pressed={press(f, APPROVE)} style={{ height: 60, justifyContent: 'center', fontSize: 26 }} />
                                <Outline label="Rechazar" />
                            </div>
                            <div style={{ position: 'absolute', inset: 0, display: 'flex', alignItems: 'center', gap: 12, fontSize: 28, fontWeight: 600, opacity: swapIn(ok) }}>
                                <CheckBadge size={36} /> Aprobada
                            </div>
                        </div>
                    </div>
                </div>
            </Phone>
            {Array.from({ length: 5 }, (_, k) => (
                <FlyDot key={k} f={f} start={audioAt + 4 + k * 3} len={22} from={{ x: 500, y: NODE_Y(0) + 56 }} to={{ x: 500 + k * 30, y: NODE_Y(1) + 56 }} lift={-60} size={16} />
            ))}
            {Array.from({ length: 5 }, (_, k) => (
                <FlyDot key={`a${k}`} f={f} start={APPROVE + 10 + k * 3} len={22} from={{ x: 1380, y: 560 }} to={{ x: 600 + k * 30, y: NODE_Y(2) + 56 }} lift={80} size={16} />
            ))}
            <Cursor f={f} path={[{ at: APPROVE - 16, x: 1500, y: 760 }, { at: APPROVE - 2, x: 1390, y: 572 }]} clicks={[APPROVE]} />
        </>
    );
};

// ───────────────────────── 3. La factura se lee al subirla ─────────────────────────
// Contabilidad revisa comprobante por comprobante; el XML del CFDI se lee al subirlo (emisor, RFC receptor, folio fiscal,
// total). La consulta al SAT va en segundo plano y nunca bloquea.
const RECEIPTS = [
    { what: 'Hospedaje', amount: '$2,320.00', done: true },
    { what: 'Transporte', amount: '$1,350.00', done: false },
    { what: 'Comidas', amount: '$486.00', done: false },
] as const;
const READ = [
    ['Emisor', 'Autobuses de Occidente'],
    ['RFC receptor', 'El de tu empresa'],
    ['Folio fiscal', '…4F7A-9C21'],
    ['Total', '$1,350.00 MXN'],
] as const;

export const ReceiptScene = ({ f, audioAt }: SceneProps) => {
    const c = useTheme();
    const ACCEPT = audioAt + 48;
    const readAt = (i: number): number => audioAt + 70 + i * 10;
    return (
        <>
            <Card style={{ left: 110, top: 250, width: 860, height: 540, ...enter(f, 2, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, fontSize: 34, fontWeight: 600 }}>Comprobantes · 3</div>
                {RECEIPTS.map((r, i) => {
                    const t = r.done ? 1 : i === 1 ? tween(f, ACCEPT + 4, dur.morph, easeBack) : 0;
                    return (
                        <div key={r.what} style={{ position: 'absolute', left: 40, right: 40, top: 100 + i * 140, height: 120, boxSizing: 'border-box', borderRadius: radius.control, background: c.muted, border: `${i === 1 ? 2 : 1}px solid ${i === 1 ? c.primary : c.border}`, display: 'flex', alignItems: 'center', gap: 18, padding: '0 22px', ...enter(f, 6 + i * stagger, { dur: dur.enter, y: 8 }) }}>
                            <div style={{ width: 60, height: 72, borderRadius: 8, border: `1px solid ${c.border}`, background: c.card, display: 'flex', alignItems: 'flex-end', justifyContent: 'center', paddingBottom: 6, boxSizing: 'border-box', fontSize: 18, fontWeight: 600, color: c.mutedFg }}>XML</div>
                            <div style={{ flex: 1 }}>
                                <div style={{ fontSize: 28, fontWeight: 600 }}>{r.what}</div>
                                <div style={{ fontSize: 28 }}>{`${r.amount} MXN`}</div>
                            </div>
                            {i === 1 ? (
                                <div style={{ position: 'relative', width: 200, height: 60 }}>
                                    <div style={{ position: 'absolute', inset: 0, opacity: swapOut(t) }}>
                                        <Button label="Aceptar" pressed={press(f, ACCEPT)} style={{ width: '100%', height: 60, boxSizing: 'border-box', justifyContent: 'center', fontSize: 26 }} />
                                    </div>
                                    <div style={{ position: 'absolute', right: 0, top: 10, opacity: swapIn(t) }}>
                                        <Pill label="Aceptado" />
                                    </div>
                                </div>
                            ) : (
                                <div style={{ width: 200, display: 'flex', justifyContent: 'flex-end' }}>{r.done ? <Pill label="Aceptado" /> : <Pill label="Por revisar" warn />}</div>
                            )}
                        </div>
                    );
                })}
            </Card>
            <Card style={{ left: 1010, top: 250, width: 800, height: 540, ...enter(f, 8, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, display: 'flex', alignItems: 'center', gap: 14, fontSize: 34, fontWeight: 600 }}>
                    <Icon name="file" size={38} color={c.primary} /> Leído de la factura
                </div>
                <div style={{ position: 'absolute', left: 40, top: 88, fontSize: 26, color: c.mutedFg, ...enter(f, 12, { dur: dur.enter, y: 6 }) }}>Transporte.xml, en cuanto se subió</div>
                <div style={{ position: 'absolute', left: 40, right: 40, top: 140 }}>
                    {READ.map(([k, v], i) => (
                        <Row key={k} k={k} v={v} style={{ opacity: tween(f, readAt(i), dur.enter), transform: `translateX(${(1 - tween(f, readAt(i), dur.enter)) * 16}px)` }} />
                    ))}
                </div>
                <div style={{ position: 'absolute', left: 40, right: 40, bottom: 36, fontSize: 26, lineHeight: 1.3, color: c.mutedFg, opacity: tween(f, readAt(4), dur.enter) }}>La consulta al SAT va aparte: informa, no detiene la revisión.</div>
            </Card>
            {READ.map((_, k) => (
                <FlyDot key={k} f={f} start={readAt(k) - 18} len={20} from={{ x: 260, y: 250 + 100 + 140 + 60 }} to={{ x: 1500, y: 250 + 140 + k * 62 + 31 }} lift={90} size={16} />
            ))}
            <Cursor f={f} path={[{ at: ACCEPT - 18, x: 700, y: 760 }, { at: ACCEPT - 2, x: 830, y: 552 }]} clicks={[ACCEPT]} />
        </>
    );
};

// ───────────────────────── 4. Pagado y cuadrado ─────────────────────────
// Cuadre del anticipo: entregado contra aceptado; si sobró, la persona devuelve y contabilidad confirma («Confirmar
// devolución»); si faltó, sale como reembolso. La plataforma no mueve dinero: solo registra.
export const PayScene = ({ f, audioAt }: SceneProps) => {
    const c = useTheme();
    const fill = tween(f, audioAt + 6, dur.count, easeInOut);
    const CONFIRM = audioAt + 70;
    const done = tween(f, CONFIRM + 4, dur.morph, easeBack);
    const accepted = 4156 / 4950;
    return (
        <>
            <Card style={{ left: 110, top: 250, width: 960, height: 540, ...enter(f, 2, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, fontSize: 34, fontWeight: 600 }}>Cuadre del anticipo</div>
                <div style={{ position: 'absolute', left: 40, right: 40, top: 100, height: 24, borderRadius: 99, background: c.track, overflow: 'hidden', display: 'flex' }}>
                    <div style={{ width: `${accepted * 100 * fill}%`, background: c.primary }} />
                    <div style={{ width: `${(1 - accepted) * 100 * tween(f, audioAt + 40, dur.morph)}%`, background: c.warn }} />
                </div>
                <div style={{ position: 'absolute', left: 40, right: 40, top: 150 }}>
                    <Row k="Entregado" v="$4,950.00 MXN" style={{ opacity: tween(f, audioAt + 4, dur.enter) }} />
                    <Row k="Comprobado y aceptado" v={`$${(Math.round(4156 * fill * 100) / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} MXN`} style={{ opacity: tween(f, audioAt + 10, dur.enter) }} />
                    <Row k="Sobró: lo devuelve" v="$794.00 MXN" style={{ borderBottom: 'none', opacity: tween(f, audioAt + 40, dur.enter) }} />
                </div>
                <div style={{ position: 'absolute', left: 40, right: 40, bottom: 36, display: 'flex', alignItems: 'center', justifyContent: 'space-between' }}>
                    <div style={{ fontSize: 26, color: c.mutedFg, opacity: tween(f, audioAt + 48, dur.enter) }}>Si faltara, sale como reembolso.</div>
                    <div style={{ position: 'relative', width: 330, height: 64 }}>
                        <div style={{ position: 'absolute', inset: 0, opacity: swapOut(done) * tween(f, audioAt + 46, dur.enter) }}>
                            <Button label="Confirmar devolución" pressed={press(f, CONFIRM)} style={{ width: '100%', boxSizing: 'border-box', justifyContent: 'center' }} />
                        </div>
                        <div style={{ position: 'absolute', right: 0, top: 12, opacity: swapIn(done) }}>
                            <Pill label="Liquidada" />
                        </div>
                    </div>
                </div>
            </Card>
            <Card style={{ left: 1110, top: 250, width: 700, height: 540, ...enter(f, 8, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, fontSize: 34, fontWeight: 600 }}>Lo que quedó registrado</div>
                {[
                    { what: 'Entregado el 17 de noviembre', at: audioAt + 14 },
                    { what: '3 comprobantes aceptados', at: audioAt + 30 },
                    { what: 'Devolución confirmada', at: CONFIRM + 16 },
                ].map((r, i) => {
                    const g = tween(f, r.at, dur.enter, easeBack);
                    return (
                        <div key={r.what} style={{ position: 'absolute', left: 40, right: 40, top: 100 + i * 104, height: 88, boxSizing: 'border-box', borderRadius: radius.control, background: c.muted, border: `1px solid ${c.border}`, display: 'flex', alignItems: 'center', gap: 16, padding: '0 22px', opacity: g, transform: `translateX(${(1 - g) * 24}px)` }}>
                            <CheckBadge size={38} />
                            <div style={{ fontSize: 27, fontWeight: 600 }}>{r.what}</div>
                        </div>
                    );
                })}
                <div style={{ position: 'absolute', left: 40, bottom: 40, ...pop(f, CONFIRM + 30) }}>
                    <Tag label="Registra; no mueve dinero" />
                </div>
            </Card>
            {Array.from({ length: 5 }, (_, k) => (
                <FlyDot key={k} f={f} start={CONFIRM + 6 + k * 3} len={20} from={{ x: 900, y: 720 }} to={{ x: 1300 + k * 30, y: 600 }} lift={60} size={16} />
            ))}
            <Cursor f={f} path={[{ at: CONFIRM - 18, x: 700, y: 640 }, { at: CONFIRM - 2, x: 880, y: 738 }]} clicks={[CONFIRM]} />
        </>
    );
};
