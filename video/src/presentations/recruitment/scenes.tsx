import type { CSSProperties } from 'react';
import { easeInOut, enter, lerp, tween } from '../../ease';
import { Cursor, FlyDot, easeBack, pop, swapIn, swapOut } from '../../kit/fx';
import type { SceneProps } from '../../kit/schema';
import { useTheme } from '../../kit/themes';
import { dur, radius, stagger } from '../../kit/tokens';
import { Button, Card, CheckBadge, Icon, Phone, Tag } from '../../kit/ui';

const Label = ({ children }: { children: string }) => {
    const c = useTheme();
    return <div style={{ fontSize: 26, color: c.mutedFg }}>{children}</div>;
};

/** Píldora de estado: `warn` para lo que espera, acento para lo hecho. */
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
        <div style={{ height: 64, boxSizing: 'border-box', padding: '0 26px', display: 'flex', alignItems: 'center', justifyContent: 'center', borderRadius: radius.control, border: `2px solid color-mix(in srgb, ${c.fg} 38%, transparent)`, fontSize: 28, fontWeight: 600, whiteSpace: 'nowrap', ...style }}>
            {label}
        </div>
    );
};

const press = (f: number, at: number): number => tween(f, at - 3, 6) * (1 - tween(f, at + 3, 6));

// ───────────────────────── 1. Del jefe a tu página de empleos ─────────────────────────
// El jefe que contrata pide la plaza en «Contratación» de su portal; RH la aprueba (se crea la vacante) y la publica en
// la página de empleos de la empresa (/empleos/{empresa}).
const PH = { left: 170, top: 236, w: 360, h: 574 } as const;

export const RequisitionScene = ({ f, audioAt }: SceneProps) => {
    const c = useTheme();
    const ASK = audioAt + 22;
    const asked = tween(f, ASK + 6, dur.morph, easeInOut);
    const APPROVE = audioAt + 112;
    const approved = tween(f, APPROVE + 6, dur.morph, easeBack);
    const published = tween(f, APPROVE + 30, dur.morph, easeBack);
    return (
        <>
            <Phone style={{ left: PH.left, top: PH.top, width: PH.w, height: PH.h, ...enter(f, 2, { dur: dur.scene, x: -30, y: 0 }) }}>
                <div style={{ position: 'absolute', left: 24, right: 24, top: 66 }}>
                    <div style={{ fontSize: 34, fontWeight: 600 }}>Contratación</div>
                    <div style={{ marginTop: 18, fontSize: 22, letterSpacing: 1, color: c.mutedFg }}>PLAZAS QUE PIDIÓ</div>
                    <div style={{ marginTop: 12, height: 168, boxSizing: 'border-box', borderRadius: 16, border: `1px solid ${c.border}`, background: c.card, padding: '16px 18px', opacity: swapIn(asked), transform: `translateY(${(1 - asked) * 10}px)` }}>
                        <div style={{ fontSize: 27, fontWeight: 600, lineHeight: 1.25 }}>Inspector de calidad</div>
                        <div style={{ marginTop: 6, fontSize: 26, color: c.mutedFg }}>1 plaza · la pidió hoy</div>
                        <div style={{ marginTop: 12 }}>{approved > 0.5 ? <Pill label="Aprobada" /> : <Pill label="Esperando a RH" warn />}</div>
                    </div>
                    <Outline label="Pedir una plaza" style={{ marginTop: 18, transform: `scale(${1 - 0.04 * press(f, ASK)})` }} />
                </div>
            </Phone>
            <Card style={{ left: 600, top: 250, width: 1210, height: 230, ...enter(f, 8, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, fontSize: 34, fontWeight: 600 }}>Requisiciones</div>
                <div style={{ position: 'absolute', left: 40, top: 100, opacity: 1 - tween(f, ASK + 30, dur.micro) }}>
                    <Label>Las plazas que piden los jefes desde su portal llegan aquí.</Label>
                </div>
                <div style={{ position: 'absolute', left: 40, right: 40, top: 92, height: 104, boxSizing: 'border-box', borderRadius: radius.control, background: c.muted, border: `1px solid ${approved > 0.5 ? c.primary : c.border}`, display: 'flex', alignItems: 'center', gap: 20, padding: '0 22px', opacity: tween(f, ASK + 40, dur.enter) }}>
                    <div style={{ flex: 1 }}>
                        <div style={{ fontSize: 28, fontWeight: 600 }}>Inspector de calidad</div>
                        <div style={{ fontSize: 26, color: c.mutedFg }}>Planta Querétaro · Calidad · La pidió Paola Esquivel</div>
                    </div>
                    <div style={{ position: 'relative', width: 390, height: 64 }}>
                        <div style={{ position: 'absolute', inset: 0, display: 'flex', gap: 14, opacity: swapOut(approved) }}>
                            <Outline label="Rechazar" style={{ flex: 1 }} />
                            <Button label="Aprobar" pressed={press(f, APPROVE)} style={{ flex: 1, justifyContent: 'center' }} />
                        </div>
                        <div style={{ position: 'absolute', right: 0, top: 0, height: 64, display: 'flex', alignItems: 'center', gap: 12, fontSize: 28, fontWeight: 600, opacity: swapIn(approved) }}>
                            <CheckBadge size={38} /> Vacante abierta
                        </div>
                    </div>
                </div>
            </Card>
            <Card style={{ left: 600, top: 510, width: 1210, height: 280, ...enter(f, 14, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, display: 'flex', alignItems: 'center', gap: 14, fontSize: 28, color: c.mutedFg }}>
                    <Icon name="arrowRight" size={30} color={c.primary} /> Empleos en Alba del Bajío
                </div>
                <div style={{ position: 'absolute', left: 40, top: 100, opacity: 1 - tween(f, APPROVE + 24, dur.micro) }}>
                    <Label>Aún no hay vacantes publicadas.</Label>
                </div>
                <div style={{ position: 'absolute', left: 40, right: 40, top: 88, height: 156, boxSizing: 'border-box', borderRadius: radius.control, border: `${published > 0.5 ? 2 : 1}px solid ${published > 0.5 ? c.primary : c.border}`, background: c.muted, padding: '20px 24px', opacity: published, transform: `translateY(${(1 - published) * 16}px)` }}>
                    <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between' }}>
                        <div style={{ fontSize: 32, fontWeight: 600 }}>Inspector de calidad</div>
                        <div style={pop(f, APPROVE + 44)}>
                            <Tag label="Publicada" />
                        </div>
                    </div>
                    <div style={{ marginTop: 8, fontSize: 26, color: c.mutedFg }}>Planta Querétaro · Presencial · Tiempo completo</div>
                    <div style={{ marginTop: 4, fontSize: 26, color: c.mutedFg }}>Lunes a sábado de 6:00 a 14:00</div>
                </div>
            </Card>
            {Array.from({ length: 6 }, (_, k) => (
                <FlyDot key={k} f={f} start={ASK + 34 + k * 3} len={26} from={{ x: PH.left + 180, y: 420 }} to={{ x: 820 + k * 30, y: 394 }} lift={80} size={16} />
            ))}
            {Array.from({ length: 6 }, (_, k) => (
                <FlyDot key={`p${k}`} f={f} start={APPROVE + 14 + k * 3} len={24} from={{ x: 1500, y: 394 }} to={{ x: 760 + k * 60, y: 660 }} lift={50} size={16} />
            ))}
            <Cursor f={f} path={[{ at: ASK - 16, x: 470, y: 760 }, { at: ASK - 2, x: 350, y: 640 }, { at: APPROVE - 30, x: 1100, y: 600 }, { at: APPROVE - 2, x: 1690, y: 400 }]} clicks={[ASK, APPROVE]} />
        </>
    );
};

// ───────────────────────── 2. Avanza cuando alguien lo mueve ─────────────────────────
// Tablero de la vacante: una postulación avanza solo cuando alguien de RH la mueve («Mover a…»); su historial guarda quién.
const COLS = ['Postulación', 'Filtro', 'Entrevista con RH', 'Entrevista con el área'] as const;
const CW = 407;
const CG = 24;
const colX = (i: number): number => 110 + i * (CW + CG);
const CARD_Y = (k: number): number => 250 + 74 + k * 150;
const PEOPLE = [
    { name: 'Rubén Castañeda', src: 'Página de empleos', col: 0, row: 0 },
    { name: 'Daniela Ibarra', src: 'Computrabajo', col: 0, row: 1 },
    { name: 'Yesenia Carrillo', src: 'Recomendación', col: 1, row: 1 },
    { name: 'Marisol Quintero', src: 'Página de empleos', col: 2, row: 0 },
] as const;

const Candidate = ({ name, src, style, on = 0 }: { name: string; src: string; style: CSSProperties; on?: number }) => {
    const c = useTheme();
    return (
        <div style={{ position: 'absolute', width: CW - 36, height: 130, boxSizing: 'border-box', borderRadius: radius.control, background: c.card, border: `${on > 0.5 ? 2 : 1}px solid ${on > 0.5 ? c.primary : c.border}`, padding: '18px 20px', ...style }}>
            <div style={{ fontSize: 28, fontWeight: 600, whiteSpace: 'nowrap' }}>{name}</div>
            <div style={{ marginTop: 6, fontSize: 26, color: c.mutedFg, whiteSpace: 'nowrap' }}>{src}</div>
        </div>
    );
};

export const StagesScene = ({ f, audioAt }: SceneProps) => {
    const c = useTheme();
    const OPEN = audioAt + 34;
    const PICK = audioAt + 60;
    const menu = tween(f, OPEN + 2, dur.micro + 2) * (1 - tween(f, PICK + 4, dur.micro));
    const move = tween(f, PICK + 6, dur.morph, easeInOut);
    const from = { x: colX(1) + 18, y: CARD_Y(0) };
    const to = { x: colX(2) + 18, y: CARD_Y(1) };
    const x = lerp(from.x, to.x, move);
    const y = lerp(from.y, to.y, move) - Math.sin(move * Math.PI) * 40;
    return (
        <>
            {COLS.map((name, i) => (
                <Card key={name} style={{ left: colX(i), top: 250, width: CW, height: 540, background: c.muted, ...enter(f, 2 + i * stagger, { dur: dur.scene, y: 18 }) }}>
                    <div style={{ position: 'absolute', left: 18, top: 20, fontSize: 28, fontWeight: 600, whiteSpace: 'nowrap' }}>{name}</div>
                </Card>
            ))}
            {PEOPLE.map((p, i) => (
                <Candidate key={p.name} name={p.name} src={p.src} style={{ left: colX(p.col) + 18, top: p.col === 1 ? lerp(CARD_Y(1), CARD_Y(0), tween(f, PICK + 30, dur.morph, easeInOut)) : CARD_Y(p.row), ...enter(f, 10 + i * stagger, { dur: dur.enter, y: 10 }) }} />
            ))}
            <Candidate name="Gerardo Villaseñor" src="OCC Mundial" on={move} style={{ left: x, top: y, zIndex: 2, boxShadow: `0 ${18 * Math.sin(move * Math.PI)}px 40px rgba(0,0,0,${0.3 * Math.sin(move * Math.PI)})`, ...enter(f, 12, { dur: dur.enter, y: 10 }) }} />
            <div style={{ position: 'absolute', left: colX(1) + 40, top: CARD_Y(0) + 138, width: 360, zIndex: 3, boxSizing: 'border-box', borderRadius: radius.control, background: c.card, border: `1px solid ${c.border}`, boxShadow: '0 18px 40px rgba(0,0,0,.28)', padding: '10px 10px', opacity: menu, transform: `translateY(${(1 - menu) * -8}px)` }}>
                <div style={{ padding: '6px 12px', fontSize: 26, color: c.mutedFg }}>Mover a…</div>
                <div style={{ marginTop: 4, height: 52, boxSizing: 'border-box', borderRadius: 10, background: c.accent, display: 'flex', alignItems: 'center', padding: '0 12px', fontSize: 26, fontWeight: 600 }}>Entrevista con RH</div>
            </div>
            <div style={{ position: 'absolute', left: colX(2) + 18, top: CARD_Y(1) + 150, width: CW - 36, zIndex: 3, ...pop(f, PICK + 40) }}>
                <div style={{ fontSize: 26, lineHeight: 1.3, color: c.mutedFg }}>Lo movió Mariana Ochoa, de RH</div>
            </div>
            <div style={{ position: 'absolute', left: colX(3) + 18, top: CARD_Y(0), width: CW - 36, fontSize: 26, lineHeight: 1.3, color: c.mutedFg, ...enter(f, 22, { dur: dur.enter, y: 8 }) }}>Nadie en esta etapa.</div>
            <Cursor f={f} path={[{ at: OPEN - 20, x: 900, y: 760 }, { at: OPEN - 2, x: colX(1) + 330, y: CARD_Y(0) + 100 }, { at: PICK - 2, x: colX(1) + 200, y: CARD_Y(0) + 200 }]} clicks={[OPEN, PICK]} />
        </>
    );
};

// ───────────────────────── 3. Misma guía, cada quien califica ─────────────────────────
// Kit de entrevista por etapa: mismas preguntas y criterios; cada quien califica de 1 a 4 sin ver a los demás.
const CRITERIA = [
    { name: 'Experiencia con prensas', score: 4 },
    { name: 'Seguridad en la línea', score: 3 },
    { name: 'Disponibilidad de turno', score: 4 },
] as const;

export const InterviewScene = ({ f, audioAt }: SceneProps) => {
    const c = useTheme();
    const clickAt = (i: number): number => audioAt + 22 + i * 16;
    return (
        <>
            <Card style={{ left: 110, top: 250, width: 900, height: 540, ...enter(f, 2, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, fontSize: 34, fontWeight: 600 }}>Kit de entrevista · Entrevista con RH</div>
                <div style={{ position: 'absolute', left: 40, top: 80 }}>
                    <Label>Mismas preguntas, en el mismo orden, para cada candidato</Label>
                </div>
                {CRITERIA.map((k, i) => (
                    <div key={k.name} style={{ position: 'absolute', left: 40, right: 40, top: 140 + i * 124, height: 108, boxSizing: 'border-box', borderRadius: radius.control, background: c.muted, border: `1px solid ${c.border}`, display: 'flex', alignItems: 'center', justifyContent: 'space-between', padding: '0 22px', ...enter(f, 8 + i * stagger, { dur: dur.enter, y: 8 }) }}>
                        <div style={{ fontSize: 28, fontWeight: 600 }}>{k.name}</div>
                        <div style={{ display: 'flex', gap: 10 }}>
                            {[1, 2, 3, 4].map((n) => {
                                const on = n === k.score ? tween(f, clickAt(i) + 2, dur.micro, easeBack) : 0;
                                return (
                                    <div key={n} style={{ width: 60, height: 60, boxSizing: 'border-box', borderRadius: 12, border: `2px solid ${on > 0.5 ? c.primary : `color-mix(in srgb, ${c.fg} 38%, transparent)`}`, background: `color-mix(in srgb, ${c.primary} ${on * 100}%, transparent)`, color: on > 0.5 ? c.primaryFg : c.fg, display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 28, fontWeight: 600, transform: `scale(${1 + 0.08 * Math.sin(on * Math.PI)})` }}>{n}</div>
                                );
                            })}
                        </div>
                    </div>
                ))}
            </Card>
            <Card style={{ left: 1050, top: 250, width: 760, height: 540, ...enter(f, 8, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, fontSize: 34, fontWeight: 600 }}>Evaluaciones</div>
                <div style={{ position: 'absolute', left: 40, right: 40, top: 80 }}>
                    <Label>Cada quien manda la suya sin ver las demás</Label>
                </div>
                {[
                    { who: 'Arturo Núñez', rec: 'Definitivamente sí', avg: '3.7 de 4', at: clickAt(2) + 16 },
                    { who: 'Mariana Ochoa', rec: 'Sí', avg: '3.3 de 4', at: clickAt(2) + 30 },
                ].map((r, i) => {
                    const g = tween(f, r.at, dur.enter, easeBack);
                    return (
                        <div key={r.who} style={{ position: 'absolute', left: 40, right: 40, top: 150 + i * 150, height: 130, boxSizing: 'border-box', borderRadius: radius.control, background: c.muted, border: `1px solid ${c.border}`, padding: '18px 22px', opacity: g, transform: `translateX(${(1 - g) * 24}px)` }}>
                            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
                                <div style={{ fontSize: 28, fontWeight: 600 }}>{r.who}</div>
                                <div style={{ fontSize: 30, fontWeight: 600, color: c.primary }}>{r.avg}</div>
                            </div>
                            <div style={{ marginTop: 10 }}>
                                <Pill label={r.rec} />
                            </div>
                        </div>
                    );
                })}
                <div style={{ position: 'absolute', left: 40, right: 40, bottom: 36, display: 'flex', alignItems: 'center', justifyContent: 'space-between', ...pop(f, clickAt(2) + 44) }}>
                    <div style={{ fontSize: 28, color: c.mutedFg }}>Promedio del candidato</div>
                    <div style={{ fontSize: 40, fontWeight: 600, color: c.primary }}>3.5 de 4</div>
                </div>
            </Card>
            {Array.from({ length: 5 }, (_, k) => (
                <FlyDot key={k} f={f} start={clickAt(2) + 4 + k * 3} len={22} from={{ x: 900, y: 600 }} to={{ x: 1300 + k * 40, y: 470 }} lift={60} size={16} />
            ))}
            <Cursor f={f} path={[{ at: audioAt + 8, x: 700, y: 760 }, ...CRITERIA.flatMap((k, i) => [{ at: clickAt(i) - 4, x: 700 + (k.score - 1) * 70, y: 250 + 140 + i * 124 + 54 }, { at: clickAt(i) + 4, x: 700 + (k.score - 1) * 70, y: 250 + 140 + i * 124 + 54 }])]} clicks={CRITERIA.map((_, i) => clickAt(i))} />
        </>
    );
};

// ───────────────────────── 4. Contratada sin capturarla otra vez ─────────────────────────
// «Contratar» llega tras la oferta aceptada; la persona entra a Organización con lo que ya tenía su postulación y su oferta.
const ROSTER = [
    { name: 'Raúl Zamora Tovar', job: 'Técnico de mantenimiento' },
    { name: 'Lucía Hernández Ruiz', job: 'Operadora de producción' },
    { name: 'Jorge Villarreal Ibarra', job: 'Supervisor de producción' },
] as const;
const FIELDS = [
    ['Puesto', 'Operadora de producción'],
    ['Centro', 'Planta Querétaro'],
    ['Salario', '$420.00 MXN al día'],
] as const;

export const HireScene = ({ f, audioAt }: SceneProps) => {
    const c = useTheme();
    const HIRE = audioAt + 34;
    const hired = tween(f, HIRE + 6, dur.morph, easeBack);
    const slide = tween(f, HIRE + 30, dur.morph, easeInOut);
    return (
        <>
            <Card style={{ left: 110, top: 250, width: 760, height: 540, ...enter(f, 2, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, fontSize: 34, fontWeight: 600 }}>Marisol Quintero Aguayo</div>
                <div style={{ position: 'absolute', left: 40, top: 86 }}>
                    <Pill label="Oferta aceptada" />
                </div>
                {FIELDS.map(([k, v], i) => (
                    <div key={k} style={{ position: 'absolute', left: 40, right: 40, top: 160 + i * 70, height: 60, display: 'flex', alignItems: 'center', justifyContent: 'space-between', borderBottom: `1px solid ${c.border}`, ...enter(f, 8 + i * stagger, { dur: dur.enter, y: 8 }) }}>
                        <div style={{ fontSize: 26, color: c.mutedFg }}>{k}</div>
                        <div style={{ fontSize: 28, fontWeight: 600 }}>{v}</div>
                    </div>
                ))}
                <div style={{ position: 'absolute', left: 40, bottom: 40, opacity: swapOut(hired) }}>
                    <Button label="Contratar" pressed={press(f, HIRE)} />
                </div>
                <div style={{ position: 'absolute', left: 40, bottom: 40, display: 'flex', alignItems: 'center', gap: 12, height: 64, padding: '0 22px', borderRadius: radius.control, background: c.accent, border: `1px solid ${c.primary}`, fontSize: 28, fontWeight: 600, opacity: swapIn(hired), transform: `scale(${lerp(0.9, 1, hired)})`, transformOrigin: 'left center' }}>
                    <CheckBadge size={34} /> Contratada
                </div>
            </Card>
            <Card style={{ left: 910, top: 250, width: 900, height: 540, ...enter(f, 8, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, fontSize: 34, fontWeight: 600 }}>Plantilla · Planta Querétaro</div>
                <div style={{ position: 'absolute', left: 40, right: 40, top: 100, height: 96, boxSizing: 'border-box', borderRadius: radius.control, background: `color-mix(in srgb, ${c.accent} ${slide * 100}%, ${c.muted})`, border: `2px solid ${c.primary}`, display: 'flex', alignItems: 'center', gap: 18, padding: '0 22px', opacity: slide, transform: `translateY(${(1 - slide) * -20}px)` }}>
                    <div style={{ flex: 1 }}>
                        <div style={{ fontSize: 28, fontWeight: 600 }}>Marisol Quintero Aguayo</div>
                        <div style={{ fontSize: 26, color: c.mutedFg }}>Operadora de producción</div>
                    </div>
                    <div style={pop(f, HIRE + 50)}>
                        <Tag label="Nueva" />
                    </div>
                </div>
                {ROSTER.map((r, i) => (
                    <div key={r.name} style={{ position: 'absolute', left: 40, right: 40, top: lerp(100, 212, slide) + i * 108, height: 96, boxSizing: 'border-box', borderRadius: radius.control, background: c.muted, border: `1px solid ${c.border}`, display: 'flex', flexDirection: 'column', justifyContent: 'center', padding: '0 22px', ...enter(f, 12 + i * stagger, { dur: dur.enter, y: 8 }) }}>
                        <div style={{ fontSize: 28, fontWeight: 600 }}>{r.name}</div>
                        <div style={{ fontSize: 26, color: c.mutedFg }}>{r.job}</div>
                    </div>
                ))}
            </Card>
            {Array.from({ length: 6 }, (_, k) => (
                <FlyDot key={k} f={f} start={HIRE + 10 + k * 3} len={24} from={{ x: 700, y: 480 + (k % 3) * 70 }} to={{ x: 1200 + k * 40, y: 398 }} lift={70} size={16} />
            ))}
            <Cursor f={f} path={[{ at: HIRE - 22, x: 600, y: 600 }, { at: HIRE - 2, x: 230, y: 718 }]} clicks={[HIRE]} />
        </>
    );
};
