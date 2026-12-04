import type { CSSProperties } from 'react';
import { easeInOut, enter, lerp, tween } from '../../ease';
import { Cursor, FlyDot, easeBack, pop, swapIn, swapOut } from '../../kit/fx';
import type { SceneProps } from '../../kit/schema';
import { useTheme } from '../../kit/themes';
import { dur, radius, stagger } from '../../kit/tokens';
import { Button, Card, CheckBadge, Icon, Phone, Tag } from '../../kit/ui';

type Tone = 'done' | 'wait' | 'bad' | 'none';

/** Píldora de estado como en el expediente: aceptado (acento), por revisar y rechazado (advertencia) y falta. */
const Pill = ({ label, tone, style }: { label: string; tone: Tone; style?: CSSProperties }) => {
    const c = useTheme();
    const look: Record<Tone, { bg: string; fg: string; dot: string }> = {
        done: { bg: c.accent, fg: c.primary, dot: c.primary },
        wait: { bg: c.warnBg, fg: c.warnFg, dot: c.warn },
        // Sin token de error en el kit: lo que la persona debe corregir lleva el tono de advertencia.
        bad: { bg: c.warnBg, fg: c.warnFg, dot: c.warn },
        none: { bg: c.muted, fg: c.mutedFg, dot: c.mutedFg },
    };
    const l = look[tone];
    return (
        <div style={{ display: 'inline-flex', alignItems: 'center', gap: 8, height: 40, padding: '0 14px', borderRadius: 99, background: l.bg, color: l.fg, border: tone === 'none' ? `1px solid ${c.border}` : 'none', fontSize: 26, fontWeight: 500, whiteSpace: 'nowrap', ...style }}>
            <span style={{ width: 8, height: 8, borderRadius: 99, background: l.dot }} />
            {label}
        </div>
    );
};

const Outline = ({ label, style }: { label: string; style?: CSSProperties }) => {
    const c = useTheme();
    return (
        <div style={{ height: 56, boxSizing: 'border-box', padding: '0 22px', display: 'flex', alignItems: 'center', justifyContent: 'center', borderRadius: radius.control, border: `2px solid color-mix(in srgb, ${c.fg} 38%, transparent)`, fontSize: 26, fontWeight: 600, whiteSpace: 'nowrap', ...style }}>
            {label}
        </div>
    );
};

const press = (f: number, at: number): number => tween(f, at - 3, 6) * (1 - tween(f, at + 3, 6));

/** Cambia de una píldora a otra sin encimarlas. */
const Swap = ({ t, from, to }: { t: number; from: { label: string; tone: Tone }; to: { label: string; tone: Tone } }) => (
    <div style={{ position: 'relative', height: 40 }}>
        <div style={{ position: 'absolute', right: 0, opacity: swapOut(t) }}>
            <Pill label={from.label} tone={from.tone} />
        </div>
        <div style={{ position: 'absolute', right: 0, opacity: swapIn(t), transform: `scale(${lerp(0.85, 1, t)})`, transformOrigin: 'right center' }}>
            <Pill label={to.label} tone={to.tone} />
        </div>
    </div>
);

const DOCS = ['Identificación oficial (INE)', 'CURP', 'Constancia de situación fiscal', 'Número de seguridad social', 'Comprobante de domicilio', 'Acta de nacimiento', 'Cuenta para nómina'] as const;

// ───────────────────────── 1. Un expediente para cada ingreso ─────────────────────────
// Al darse de alta (o al contratarse por Reclutamiento) se abre su expediente con el catálogo de documentos de la empresa.
export const FileScene = ({ f, audioAt }: SceneProps) => {
    const c = useTheme();
    const OPEN = audioAt + 16;
    const opened = tween(f, OPEN, dur.morph, easeInOut);
    return (
        <>
            <Card style={{ left: 110, top: 250, width: 760, height: 540, ...enter(f, 2, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, fontSize: 34, fontWeight: 600 }}>Ingresos</div>
                <div style={{ position: 'absolute', left: 40, right: 40, top: 100, height: 110, boxSizing: 'border-box', borderRadius: radius.control, background: `color-mix(in srgb, ${c.accent} ${opened * 100}%, ${c.muted})`, border: `2px solid ${c.primary}`, padding: '16px 22px', opacity: opened, transform: `translateY(${(1 - opened) * -16}px)` }}>
                    <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between' }}>
                        <div style={{ fontSize: 28, fontWeight: 600 }}>Marisol Quintero Aguayo</div>
                        <div style={pop(f, OPEN + 16)}>
                            <Tag label="Nuevo" />
                        </div>
                    </div>
                    <div style={{ marginTop: 6, fontSize: 26, color: c.mutedFg }}>Operadora de producción · 0 de 7</div>
                </div>
                {[
                    { name: 'María José Hernández', note: 'Operadora de producción · 4 de 7' },
                    { name: 'Iván Ríos Lara', note: 'Almacenista · 7 de 7' },
                ].map((r, i) => (
                    <div key={r.name} style={{ position: 'absolute', left: 40, right: 40, top: lerp(100, 226, opened) + i * 126, height: 110, boxSizing: 'border-box', borderRadius: radius.control, background: c.muted, border: `1px solid ${c.border}`, padding: '16px 22px', ...enter(f, 6 + i * stagger, { dur: dur.enter, y: 8 }) }}>
                        <div style={{ fontSize: 28, fontWeight: 600 }}>{r.name}</div>
                        <div style={{ marginTop: 6, fontSize: 26, color: c.mutedFg }}>{r.note}</div>
                    </div>
                ))}
            </Card>
            <Card style={{ left: 910, top: 250, width: 900, height: 540, ...enter(f, 8, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, display: 'flex', alignItems: 'center', gap: 14, fontSize: 34, fontWeight: 600 }}>
                    <Icon name="file" size={38} color={c.primary} /> Expediente de ingreso
                </div>
                {DOCS.map((d, i) => (
                    <div key={d} style={{ position: 'absolute', left: 40, right: 40, top: 96 + i * 60, height: 56, display: 'flex', alignItems: 'center', justifyContent: 'space-between', borderBottom: i < DOCS.length - 1 ? `1px solid ${c.border}` : 'none', ...enter(f, OPEN + 18 + i * 4, { dur: dur.enter, y: 8 }) }}>
                        <div style={{ fontSize: 27 }}>{d}</div>
                        <Pill label="Falta" tone="none" />
                    </div>
                ))}
            </Card>
            {Array.from({ length: 7 }, (_, k) => (
                <FlyDot key={k} f={f} start={OPEN + 10 + k * 3} len={24} from={{ x: 700, y: 405 }} to={{ x: 1600, y: 375 + k * 60 }} lift={60} size={16} />
            ))}
        </>
    );
};

// ───────────────────────── 2. Cada documento desde su portal ─────────────────────────
// «Mi ingreso» en el portal: «Tome una foto o suba el archivo»; cada documento entregado queda «Por revisar».
const PH = { left: 250, top: 236, w: 360, h: 574 } as const;

export const UploadScene = ({ f, audioAt }: SceneProps) => {
    const c = useTheme();
    const TAP = audioAt + 10;
    const up = tween(f, TAP + 6, dur.morph, easeInOut);
    const ready = Math.round(lerp(0, 1, tween(f, TAP + 30, 10)));
    return (
        <>
            <Phone style={{ left: PH.left, top: PH.top, width: PH.w, height: PH.h, ...enter(f, 2, { dur: dur.scene, x: -30, y: 0 }) }}>
                <div style={{ position: 'absolute', left: 22, right: 22, top: 62 }}>
                    <div style={{ fontSize: 32, fontWeight: 600 }}>Mi ingreso</div>
                    <div style={{ marginTop: 8, fontSize: 26, lineHeight: 1.25, color: c.mutedFg }}>{`${ready} de 7 documentos listos`}</div>
                    <div style={{ marginTop: 18, height: 300, boxSizing: 'border-box', borderRadius: 16, border: `1px solid ${c.border}`, background: c.card, padding: '16px 16px' }}>
                        <div style={{ fontSize: 27, fontWeight: 600, lineHeight: 1.25 }}>Identificación oficial (INE)</div>
                        <div style={{ position: 'relative', marginTop: 14, height: 176 }}>
                            <div style={{ position: 'absolute', inset: 0, boxSizing: 'border-box', borderRadius: 14, border: `2px dashed ${c.border}`, display: 'flex', flexDirection: 'column', alignItems: 'center', justifyContent: 'center', gap: 10, padding: '0 14px', textAlign: 'center', opacity: swapOut(up), transform: `scale(${1 - 0.03 * press(f, TAP)})` }}>
                                <Icon name="upload" size={40} color={c.primary} />
                                <div style={{ fontSize: 26, fontWeight: 600, lineHeight: 1.25 }}>Tome una foto o suba el archivo</div>
                            </div>
                            <div style={{ position: 'absolute', inset: 0, display: 'flex', flexDirection: 'column', alignItems: 'center', justifyContent: 'center', gap: 14, opacity: swapIn(up) }}>
                                <Icon name="file" size={44} color={c.primary} />
                                <div style={{ fontSize: 26 }}>INE.pdf</div>
                                <Pill label="Por revisar" tone="wait" />
                            </div>
                        </div>
                    </div>
                </div>
            </Phone>
            <Card style={{ left: 750, top: 250, width: 1060, height: 540, ...enter(f, 8, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, fontSize: 34, fontWeight: 600 }}>Marisol Quintero Aguayo</div>
                <div style={{ position: 'absolute', left: 40, right: 40, top: 96 }}>
                    <div style={{ display: 'flex', justifyContent: 'space-between', fontSize: 28 }}>
                        <span style={{ fontWeight: 600 }}>Documentos entregados</span>
                        <span style={{ color: c.mutedFg }}>{`${ready} de 7`}</span>
                    </div>
                    <div style={{ marginTop: 12, height: 14, borderRadius: 99, background: c.track }}>
                        <div style={{ width: `${(tween(f, TAP + 30, dur.morph, easeInOut) * 100) / 7}%`, height: '100%', borderRadius: 99, background: c.primary }} />
                    </div>
                </div>
                {DOCS.slice(0, 5).map((d, i) => (
                    <div key={d} style={{ position: 'absolute', left: 40, right: 40, top: 176 + i * 66, height: 60, display: 'flex', alignItems: 'center', justifyContent: 'space-between', borderBottom: i < 4 ? `1px solid ${c.border}` : 'none', ...enter(f, 10 + i * stagger, { dur: dur.enter, y: 8 }) }}>
                        <div style={{ fontSize: 27 }}>{d}</div>
                        <div style={{ width: 220 }}>{i === 0 ? <Swap t={tween(f, TAP + 30, dur.morph, easeBack)} from={{ label: 'Falta', tone: 'none' }} to={{ label: 'Por revisar', tone: 'wait' }} /> : <div style={{ display: 'flex', justifyContent: 'flex-end' }}><Pill label="Falta" tone="none" /></div>}</div>
                    </div>
                ))}
            </Card>
            {Array.from({ length: 6 }, (_, k) => (
                <FlyDot key={k} f={f} start={TAP + 12 + k * 3} len={22} from={{ x: PH.left + 180, y: 520 }} to={{ x: 1640, y: 456 }} lift={80} size={16} />
            ))}
            <Cursor f={f} path={[{ at: TAP - 14, x: 700, y: 700 }, { at: TAP - 2, x: PH.left + 190, y: 560 }]} clicks={[TAP]} />
        </>
    );
};

// ───────────────────────── 3. Aceptado, o regresado con motivo ─────────────────────────
// RH acepta o rechaza cada documento; el rechazo lleva su motivo y la persona lo lee en «Mi ingreso»: «Hay que cambiarlo».
const REASON = 'Está vencido: suba uno de los últimos tres meses.';

export const ReviewScene = ({ f, audioAt }: SceneProps) => {
    const c = useTheme();
    const ACCEPT = audioAt + 16;
    const REJECT = audioAt + 46;
    const accepted = tween(f, ACCEPT + 4, dur.morph, easeBack);
    const rejected = tween(f, REJECT + 4, dur.morph, easeBack);
    const back = tween(f, REJECT + 26, dur.morph, easeInOut);
    const rows = [
        { name: 'Identificación oficial (INE)', at: ACCEPT, t: accepted, to: { label: 'Aceptado', tone: 'done' as const }, note: 'INE.pdf' },
        { name: 'Comprobante de domicilio', at: REJECT, t: rejected, to: { label: 'Rechazado', tone: 'bad' as const }, note: REASON },
    ];
    return (
        <>
            <Card style={{ left: 110, top: 250, width: 1080, height: 540, ...enter(f, 2, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, fontSize: 34, fontWeight: 600 }}>Documentos de Marisol Quintero</div>
                {rows.map((r, i) => (
                    <div key={r.name} style={{ position: 'absolute', left: 40, right: 40, top: 104 + i * 200, height: 176, boxSizing: 'border-box', borderRadius: radius.control, background: c.muted, border: `1px solid ${c.border}`, padding: '20px 24px', ...enter(f, 6 + i * stagger, { dur: dur.enter, y: 8 }) }}>
                        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between' }}>
                            <div style={{ fontSize: 28, fontWeight: 600 }}>{r.name}</div>
                            <div style={{ width: 220 }}>
                                <Swap t={r.t} from={{ label: 'Por revisar', tone: 'wait' }} to={r.to} />
                            </div>
                        </div>
                        <div style={{ position: 'relative', marginTop: 20, height: 64 }}>
                            <div style={{ position: 'absolute', inset: 0, display: 'flex', alignItems: 'center', justifyContent: 'space-between', opacity: swapOut(r.t) }}>
                                <div style={{ fontSize: 26, color: c.mutedFg }}>{i === 0 ? 'INE.pdf' : 'Comprobante.pdf'}</div>
                                <div style={{ display: 'flex', gap: 14, width: 380 }}>
                                    <Outline label="Rechazar" style={{ flex: 1, transform: `scale(${1 - 0.04 * (i === 1 ? press(f, r.at) : 0)})` }} />
                                    <Button label="Aceptar" pressed={i === 0 ? press(f, r.at) : 0} style={{ flex: 1, height: 56, justifyContent: 'center', fontSize: 26 }} />
                                </div>
                            </div>
                            <div style={{ position: 'absolute', inset: 0, display: 'flex', alignItems: 'center', gap: 14, fontSize: 26, color: i === 0 ? c.fg : c.mutedFg, opacity: swapIn(r.t) }}>
                                {i === 0 ? <CheckBadge size={34} /> : <Icon name="arrowRight" size={30} color={c.mutedFg} />}
                                {i === 0 ? 'Revisado por Recursos Humanos' : `Motivo: ${REASON}`}
                            </div>
                        </div>
                    </div>
                ))}
            </Card>
            <Phone style={{ left: 1300, top: 236, width: 360, height: 574, ...enter(f, 8, { dur: dur.scene, x: 30, y: 0 }) }}>
                <div style={{ position: 'absolute', left: 22, right: 22, top: 62 }}>
                    <div style={{ fontSize: 32, fontWeight: 600 }}>Mi ingreso</div>
                    <div style={{ marginTop: 18, height: 340, boxSizing: 'border-box', borderRadius: 16, border: `1px solid ${back > 0.5 ? c.warn : c.border}`, background: c.card, padding: '16px 16px', ...enter(f, 14, { dur: dur.enter, y: 10 }) }}>
                        <div style={{ fontSize: 27, fontWeight: 600, lineHeight: 1.25 }}>Comprobante de domicilio</div>
                        <div style={{ position: 'relative', marginTop: 12, height: 40 }}>
                            <div style={{ position: 'absolute', left: 0, opacity: swapOut(back) }}>
                                <Pill label="Por revisar" tone="wait" />
                            </div>
                            <div style={{ position: 'absolute', left: 0, opacity: swapIn(back), transform: `scale(${lerp(0.85, 1, back)})`, transformOrigin: 'left center' }}>
                                <Pill label="Hay que cambiarlo" tone="bad" />
                            </div>
                        </div>
                        <div style={{ marginTop: 14, fontSize: 26, lineHeight: 1.3, color: c.mutedFg, opacity: swapIn(back) }}>{`Recursos Humanos dice: ${REASON}`}</div>
                    </div>
                </div>
            </Phone>
            {Array.from({ length: 5 }, (_, k) => (
                <FlyDot key={k} f={f} start={REJECT + 10 + k * 3} len={20} from={{ x: 1000, y: 600 }} to={{ x: 1480, y: 420 }} lift={60} size={16} />
            ))}
            <Cursor f={f} path={[{ at: ACCEPT - 14, x: 900, y: 760 }, { at: ACCEPT - 2, x: 1070, y: 425 }, { at: REJECT - 2, x: 880, y: 625 }]} clicks={[ACCEPT, REJECT]} />
        </>
    );
};

// ───────────────────────── 4. Contrato listo para firmar ─────────────────────────
// El contrato del art. 25 se arma con la oferta aceptada (Recruitment\Contracts\HiredOffers) y se imprime solo con sus
// diez fracciones completas; se firma en papel.
const OFFER = [
    ['Puesto', 'Operadora de producción'],
    ['Salario', '$420.00 MXN al día'],
    ['Jornada', 'Lunes a sábado, 6:00 a 14:00'],
    ['Lugar', 'Planta Querétaro'],
] as const;
const FRACTIONS = ['Datos de las partes', 'Duración', 'Servicios', 'Lugar de trabajo', 'Jornada', 'Salario', 'Día y lugar de pago', 'Capacitación', 'Descansos y vacaciones', 'Beneficiarios'] as const;
const ROMAN = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X'] as const;

export const ContractScene = ({ f, audioAt }: SceneProps) => {
    const c = useTheme();
    const tickAt = (i: number): number => audioAt + 20 + i * 5;
    const ready = tween(f, tickAt(9) + 10, dur.morph, easeBack);
    return (
        <>
            <Card style={{ left: 110, top: 250, width: 640, height: 540, ...enter(f, 2, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, fontSize: 34, fontWeight: 600 }}>Oferta aceptada</div>
                {OFFER.map(([k, v], i) => (
                    <div key={k} style={{ position: 'absolute', left: 40, right: 40, top: 100 + i * 96, height: 84, borderBottom: i < OFFER.length - 1 ? `1px solid ${c.border}` : 'none', ...enter(f, 6 + i * stagger, { dur: dur.enter, y: 8 }) }}>
                        <div style={{ fontSize: 26, color: c.mutedFg }}>{k}</div>
                        <div style={{ marginTop: 4, fontSize: 28, fontWeight: 600 }}>{v}</div>
                    </div>
                ))}
            </Card>
            <Card style={{ left: 790, top: 250, width: 1020, height: 540, ...enter(f, 8, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, fontSize: 34, fontWeight: 600 }}>Contrato individual de trabajo</div>
                {FRACTIONS.map((name, i) => {
                    const on = tween(f, tickAt(i), dur.micro + 4, easeBack);
                    return (
                        <div key={name} style={{ position: 'absolute', left: 40 + (i % 2) * 480, top: 96 + Math.floor(i / 2) * 62, width: 460, height: 54, display: 'flex', alignItems: 'center', gap: 14, ...enter(f, 12 + i * 2, { dur: dur.enter, y: 6 }) }}>
                            <div style={{ width: 58, fontSize: 26, fontWeight: 600, color: c.mutedFg }}>{ROMAN[i]}</div>
                            <div style={{ flex: 1, fontSize: 27, whiteSpace: 'nowrap' }}>{name}</div>
                            {on > 0.01 ? <CheckBadge size={34} style={{ transform: `scale(${lerp(0.5, 1, on)})`, opacity: on }} /> : <div style={{ width: 34, height: 34, boxSizing: 'border-box', borderRadius: 99, border: `2px solid ${c.border}` }} />}
                        </div>
                    );
                })}
                <div style={{ position: 'absolute', left: 40, right: 40, bottom: 36, display: 'flex', alignItems: 'center', justifyContent: 'space-between', opacity: ready, transform: `translateY(${(1 - ready) * 12}px)` }}>
                    <div style={{ fontSize: 26, color: c.mutedFg }}>Diez de diez fracciones. Se firma en papel.</div>
                    <Button label="Imprimir contrato" />
                </div>
            </Card>
            {Array.from({ length: 8 }, (_, k) => (
                <FlyDot key={k} f={f} start={audioAt + 12 + k * 4} len={24} from={{ x: 600, y: 400 + (k % 4) * 96 }} to={{ x: 1080 + (k % 2) * 480, y: 375 + Math.floor(k / 2) * 62 }} lift={50} size={16} />
            ))}
        </>
    );
};
