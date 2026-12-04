import { easeInOut, enter, tween } from '../../ease';
import { Cursor, FlyDot, easeBack, pop } from '../../kit/fx';
import { QrCode } from '../../kit/qr';
import type { SceneProps } from '../../kit/schema';
import { useTheme } from '../../kit/themes';
import { dur, radius, stagger } from '../../kit/tokens';
import { Button, Card, Icon, Phone, Tag } from '../../kit/ui';

const Pill = ({ label, warn = false, on = true }: { label: string; warn?: boolean; on?: boolean }) => {
    const c = useTheme();
    return (
        <div style={{ display: 'inline-flex', alignItems: 'center', gap: 8, height: 40, padding: '0 14px', borderRadius: 99, background: !on ? c.muted : warn ? c.warnBg : c.accent, color: !on ? c.mutedFg : warn ? c.warnFg : c.primary, border: on ? 'none' : `1px solid ${c.border}`, fontSize: 26, fontWeight: 500, whiteSpace: 'nowrap' }}>
            <span style={{ width: 8, height: 8, borderRadius: 99, background: !on ? c.mutedFg : warn ? c.warn : c.primary }} />
            {label}
        </div>
    );
};

const press = (f: number, at: number): number => tween(f, at - 3, 6) * (1 - tween(f, at + 3, 6));

// ───────────────────────── 1. Tus propias preguntas ─────────────────────────
// Constructor: escalas, opciones y texto; vista previa en celular, una sección por pantalla.
const SURVEYS = ['Curso de seguridad en prensas', 'Comedor de planta', 'Cambio de turno'] as const;
const QUESTIONS = [
    { text: 'La comida tiene buen sabor', kind: 'Escala de 1 a 5' },
    { text: 'El menú es variado', kind: 'Escala de 1 a 5' },
    { text: '¿Qué cambiarías del comedor?', kind: 'Texto libre' },
] as const;

export const BuildScene = ({ f, audioAt }: SceneProps) => {
    const c = useTheme();
    const surveyAt = (i: number): number => audioAt + 70 + i * 26;
    const PICK = surveyAt(1);
    const addAt = (i: number): number => PICK + 22 + i * 16;
    return (
        <>
            <Card style={{ left: 110, top: 250, width: 1080, height: 540, ...enter(f, 2, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, display: 'flex', gap: 14 }}>
                    {SURVEYS.map((s, i) => {
                        const on = i === 1 ? tween(f, PICK, dur.micro + 4) : 0;
                        return (
                            <div key={s} style={{ height: 52, boxSizing: 'border-box', padding: '0 18px', display: 'flex', alignItems: 'center', borderRadius: 99, fontSize: 26, fontWeight: on > 0.5 ? 600 : 500, whiteSpace: 'nowrap', background: `color-mix(in srgb, ${c.accent} ${on * 100}%, ${c.muted})`, border: `${on > 0.5 ? 2 : 1}px solid ${on > 0.5 ? c.primary : c.border}`, ...pop(f, surveyAt(i) - 50) }}>
                                {s}
                            </div>
                        );
                    })}
                </div>
                {QUESTIONS.map((q, i) => {
                    const g = tween(f, addAt(i), dur.enter, easeBack);
                    return (
                        <div key={q.text} style={{ position: 'absolute', left: 40, right: 40, top: 110 + i * 112, height: 96, boxSizing: 'border-box', borderRadius: radius.control, background: c.muted, border: `1px solid ${c.border}`, display: 'flex', alignItems: 'center', gap: 18, padding: '0 22px', opacity: g, transform: `translateY(${(1 - g) * 14}px)` }}>
                            <div style={{ width: 48, height: 48, borderRadius: 10, background: c.accent, color: c.primary, display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 26, fontWeight: 600 }}>{i + 1}</div>
                            <div style={{ flex: 1, fontSize: 28, fontWeight: 600 }}>{q.text}</div>
                            <div style={{ fontSize: 26, color: c.mutedFg }}>{q.kind}</div>
                        </div>
                    );
                })}
                <div style={{ position: 'absolute', left: 40, bottom: 36, ...enter(f, 10, { dur: dur.enter, y: 8 }) }}>
                    <Button label="Agregar pregunta" pressed={press(f, addAt(0) - 4) + press(f, addAt(1) - 4) + press(f, addAt(2) - 4)} />
                </div>
            </Card>
            <Phone style={{ left: 1310, top: 236, width: 360, height: 574, ...enter(f, 8, { dur: dur.scene, x: 30, y: 0 }) }}>
                <div style={{ position: 'absolute', left: 22, right: 22, top: 62 }}>
                    <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', fontSize: 24, color: c.mutedFg }}>
                        <span>Alba del Bajío</span>
                        <span style={{ display: 'flex', alignItems: 'center', gap: 6, color: c.primary }}>
                            <Icon name="lock" size={22} color={c.primary} /> Anónima
                        </span>
                    </div>
                    <div style={{ marginTop: 18, fontSize: 30, fontWeight: 600, opacity: tween(f, PICK + 4, dur.enter) }}>El comedor</div>
                    <div style={{ marginTop: 14, fontSize: 26, lineHeight: 1.25, opacity: tween(f, addAt(0) + 4, dur.enter) }}>La comida tiene buen sabor</div>
                    <div style={{ marginTop: 12, display: 'flex', gap: 8, opacity: tween(f, addAt(0) + 8, dur.enter) }}>
                        {[1, 2, 3, 4, 5].map((n) => (
                            <div key={n} style={{ flex: 1, height: 52, boxSizing: 'border-box', borderRadius: 10, border: `2px solid color-mix(in srgb, ${c.fg} 38%, transparent)`, display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 26 }}>{n}</div>
                        ))}
                    </div>
                    <div style={{ marginTop: 18, fontSize: 26, lineHeight: 1.25, opacity: tween(f, addAt(1) + 4, dur.enter) }}>El menú es variado</div>
                    <div style={{ marginTop: 12, display: 'flex', gap: 8, opacity: tween(f, addAt(1) + 8, dur.enter) }}>
                        {[1, 2, 3, 4, 5].map((n) => (
                            <div key={n} style={{ flex: 1, height: 52, boxSizing: 'border-box', borderRadius: 10, border: `2px solid color-mix(in srgb, ${c.fg} 38%, transparent)`, display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 26 }}>{n}</div>
                        ))}
                    </div>
                </div>
            </Phone>
            {Array.from({ length: 3 }, (_, k) => (
                <FlyDot key={k} f={f} start={addAt(k) + 2} len={22} from={{ x: 900, y: 250 + 110 + k * 112 + 48 }} to={{ x: 1490, y: 470 + k * 110 }} lift={60} size={16} />
            ))}
            <Cursor f={f} path={[{ at: PICK - 16, x: 800, y: 700 }, { at: PICK - 2, x: 640, y: 306 }, { at: addAt(0) - 6, x: 250, y: 752 }, { at: addAt(2), x: 250, y: 752 }]} clicks={[PICK, addAt(0) - 4, addAt(1) - 4, addAt(2) - 4]} />
        </>
    );
};

// ───────────────────────── 2. Enlace, QR o tableta ─────────────────────────
// Canales: enlace personal (correo o WhatsApp), enlace abierto con su QR, y modo tableta para quien no trae celular.
const CW = 540;
const CG = 40;
const cx = (i: number): number => 110 + i * (CW + CG);

export const ChannelsScene = ({ f, audioAt }: SceneProps) => {
    const c = useTheme();
    const at = (i: number): number => audioAt + 8 + i * 26;
    const count = Math.round(26 * tween(f, at(2) + 20, dur.count, easeInOut));
    return (
        <>
            {[
                { title: 'Enlace', note: 'Por correo o WhatsApp' },
                { title: 'Código QR', note: 'Para imprimir o proyectar' },
                { title: 'Tableta', note: 'Para quien no trae celular' },
            ].map((ch, i) => (
                <Card key={ch.title} style={{ left: cx(i), top: 250, width: CW, height: 400, ...pop(f, at(i)) }}>
                    <div style={{ position: 'absolute', left: 36, top: 30, fontSize: 34, fontWeight: 600 }}>{ch.title}</div>
                    <div style={{ position: 'absolute', left: 36, top: 80, fontSize: 26, color: c.mutedFg }}>{ch.note}</div>
                    <div style={{ position: 'absolute', left: 36, right: 36, top: 140, bottom: 30, display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                        {i === 0 ? (
                            <div style={{ width: '100%', boxSizing: 'border-box', borderRadius: radius.control, background: c.muted, border: `1px solid ${c.border}`, padding: '18px 20px' }}>
                                <div style={{ display: 'flex', alignItems: 'center', gap: 12, fontSize: 26, fontWeight: 600 }}>
                                    <Icon name="mail" size={30} color={c.primary} /> Encuesta del comedor
                                </div>
                                <div style={{ marginTop: 10, fontSize: 26, color: c.primary }}>humetria.com.mx/s/r/…</div>
                            </div>
                        ) : null}
                        {i === 1 ? (
                            <div style={{ padding: 14, borderRadius: 12, background: c.card, border: `2px solid ${c.border}` }}>
                                <QrCode size={180} />
                            </div>
                        ) : null}
                        {i === 2 ? (
                            <div style={{ width: 300, height: 210, boxSizing: 'border-box', borderRadius: 22, background: '#070a09', padding: 12 }}>
                                <div style={{ width: '100%', height: '100%', borderRadius: 12, background: c.bg, display: 'flex', flexDirection: 'column', alignItems: 'center', justifyContent: 'center', gap: 14 }}>
                                    <div style={{ fontSize: 26, fontWeight: 600 }}>El comedor</div>
                                    <Button label="Empezar" style={{ height: 52, fontSize: 26 }} />
                                </div>
                            </div>
                        ) : null}
                    </div>
                </Card>
            ))}
            <Card style={{ left: 110, top: 680, width: 1700, height: 110, ...enter(f, at(2) + 12, { dur: dur.enter, y: 10 }) }}>
                <div style={{ position: 'absolute', left: 36, top: 20, bottom: 20, display: 'flex', alignItems: 'center', gap: 18 }}>
                    <div style={{ fontSize: 52, fontWeight: 600, lineHeight: 1, color: c.primary, width: 80 }}>{count}</div>
                    <div style={{ fontSize: 28 }}>respuestas a «Comedor de planta, diciembre»</div>
                </div>
                <div style={{ position: 'absolute', right: 36, top: 20, bottom: 20, display: 'flex', alignItems: 'center' }}>
                    <Pill label="Abierta" />
                </div>
            </Card>
            {Array.from({ length: 9 }, (_, k) => (
                <FlyDot key={k} f={f} start={at(2) + 14 + k * 4} len={22} from={{ x: cx(k % 3) + CW / 2, y: 600 }} to={{ x: 200, y: 735 }} lift={40} size={16} />
            ))}
        </>
    );
};

// ───────────────────────── 3. Sabe antes si lleva nombre ─────────────────────────
// El aviso de cada modo se lee antes de empezar (RespondPage::ANONYMOUS_NOTICE e IDENTIFIED_NOTICE).
const MODES = [
    { mode: 'Anónima', notice: 'Sus respuestas son anónimas: no se guarda su nombre ni la hora en que contesta.', left: 470 },
    { mode: 'Identificada', notice: 'Esta encuesta registra su nombre junto con sus respuestas y RH puede verlas.', left: 1090 },
] as const;

export const NoticeScene = ({ f, audioAt }: SceneProps) => {
    const c = useTheme();
    return (
        <>
            {MODES.map((m, i) => {
                const read = tween(f, audioAt + 20 + i * 24, dur.morph, easeInOut);
                return (
                    <Phone key={m.mode} style={{ left: m.left, top: 236, width: 360, height: 574, ...enter(f, 2 + i * 8, { dur: dur.scene, y: 18 }) }}>
                        <div style={{ position: 'absolute', left: 22, right: 22, top: 62 }}>
                            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', fontSize: 24, color: c.mutedFg }}>
                                <span>Alba del Bajío</span>
                                <span style={{ display: 'flex', alignItems: 'center', gap: 6, color: i === 0 ? c.primary : c.warnFg }}>
                                    {i === 0 ? <Icon name="lock" size={22} color={c.primary} /> : null} {m.mode}
                                </span>
                            </div>
                            <div style={{ marginTop: 22, fontSize: 30, fontWeight: 600 }}>{i === 0 ? 'El comedor' : 'Cambio de turno'}</div>
                            <div style={{ marginTop: 18, boxSizing: 'border-box', borderRadius: 14, padding: '16px 16px', fontSize: 26, lineHeight: 1.3, background: i === 0 ? c.accent : c.warnBg, color: i === 0 ? c.fg : c.warnFg, border: `2px solid color-mix(in srgb, ${i === 0 ? c.primary : c.warn} ${read * 100}%, transparent)` }}>{m.notice}</div>
                            <Button label="Empezar" style={{ marginTop: 22, width: '100%', boxSizing: 'border-box', justifyContent: 'center' }} />
                        </div>
                    </Phone>
                );
            })}
        </>
    );
};

// ───────────────────────── 4. Solo grupos que llegan al mínimo ─────────────────────────
// Aplicación por plantilla, ya cerrada: los resultados se abren al cerrar y cada grupo debajo del mínimo de la empresa no se
// muestra (con supresión complementaria y sin decir cuántos tiene).
const AREAS = [
    { name: 'Producción', pct: 81, shown: true },
    { name: 'Almacén', pct: 74, shown: true },
    { name: 'Mantenimiento', pct: 0, shown: false },
    { name: 'Calidad', pct: 0, shown: false },
] as const;

export const ResultsScene = ({ f, audioAt }: SceneProps) => {
    const c = useTheme();
    return (
        <>
            <Card style={{ left: 110, top: 250, width: 1140, height: 540, ...enter(f, 2, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, display: 'flex', alignItems: 'center', gap: 16 }}>
                    <div style={{ fontSize: 34, fontWeight: 600 }}>Comedor de planta, noviembre</div>
                    <Pill label="Cerrada" on={false} />
                </div>
                <div style={{ position: 'absolute', left: 40, top: 84, fontSize: 26, color: c.mutedFg }}>Por plantilla · Anónima · % favorable por área</div>
                {AREAS.map((a, i) => {
                    const g = tween(f, audioAt + 10 + i * 10, dur.count, easeInOut);
                    return (
                        <div key={a.name} style={{ position: 'absolute', left: 40, right: 40, top: 146 + i * 92, height: 78, boxSizing: 'border-box', borderRadius: radius.control, background: c.muted, border: `1px solid ${c.border}`, display: 'flex', alignItems: 'center', gap: 22, padding: '0 22px', ...enter(f, 6 + i * stagger, { dur: dur.enter, y: 8 }) }}>
                            <div style={{ width: 220, fontSize: 28, fontWeight: 600 }}>{a.name}</div>
                            {a.shown ? (
                                <>
                                    <div style={{ flex: 1, height: 16, borderRadius: 99, background: c.track }}>
                                        <div style={{ width: `${a.pct * g}%`, height: '100%', borderRadius: 99, background: c.primary }} />
                                    </div>
                                    <div style={{ width: 90, textAlign: 'right', fontSize: 30, fontWeight: 600 }}>{`${Math.round(a.pct * g)} %`}</div>
                                </>
                            ) : (
                                <div style={{ flex: 1, display: 'flex', alignItems: 'center', gap: 12, fontSize: 26, color: c.mutedFg, opacity: tween(f, audioAt + 40 + i * 8, dur.enter) }}>
                                    <Icon name="eyeOff" size={30} color={c.mutedFg} /> No llega al mínimo: no se muestra
                                </div>
                            )}
                        </div>
                    );
                })}
            </Card>
            <Card style={{ left: 1290, top: 250, width: 520, height: 540, ...enter(f, 8, { dur: dur.scene, y: 18 }) }}>
                <div style={{ position: 'absolute', left: 40, top: 30, fontSize: 34, fontWeight: 600 }}>Mínimo por grupo</div>
                <div style={{ position: 'absolute', left: 40, top: 96, fontSize: 120, fontWeight: 600, lineHeight: 1, color: c.primary, ...pop(f, audioAt + 60) }}>5</div>
                <div style={{ position: 'absolute', left: 40, right: 40, top: 240, fontSize: 26, lineHeight: 1.35, color: c.mutedFg, opacity: tween(f, audioAt + 70, dur.enter) }}>El de tu empresa: lo cambia el dueño, de 1 a 50, y cada aplicación lo congela al lanzarse.</div>
                <div style={{ position: 'absolute', left: 40, bottom: 40, ...pop(f, audioAt + 90) }}>
                    <Tag label="Ninguna respuesta suelta" />
                </div>
            </Card>
            {Array.from({ length: 4 }, (_, k) => (
                <FlyDot key={k} f={f} start={audioAt + 62 + k * 4} len={22} from={{ x: 1360, y: 400 }} to={{ x: 900, y: 250 + 146 + (2 + (k % 2)) * 92 + 39 }} lift={60} size={16} />
            ))}
        </>
    );
};
