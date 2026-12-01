# Plan de cierre de la auditoría 2026-11-30

Fuente: los reportes `audit-*.md` de esta carpeta. Cada hallazgo tiene dueño. Estado: ⏳ pendiente · 🔧 en curso · ✅ hecho.
Las sesiones paralelas tocan módulos disjuntos, cada una en su worktree, rama y PR. El orquestador (sesión «auditoría») hace
push, PR y auto-merge (memoria «PR orchestration protocol»): máximo 2 suites pesadas a la vez. Desde las 9 sesiones,
el push, los PR y los turnos de suite pesada los lleva la sesión «Orquestador de PRs y sesiones de Humetría»; cada
sesión le avisa «lista: <rama> @ <sha>».

## Decisiones tomadas (Victor, 2026-11-30)
- NOM-035 tramo: ámbar «te toca la Guía II/III» (C-58). NOM-037 5.7: justificación de RH = «Falta». NOM-037 alta: fecha real + capacitación de 12 meses previos.

## Decisiones por omisión (recomendación aceptada al pedir «levanta todo»; Victor puede cambiarlas)
- D1 Asistencia, salida olvidada: al día siguiente se puede marcar Entrada; la jornada anterior queda «sin salida» para corrección de RH, sin horas extra.
- D2 Cobro: registrar un pago extiende «Activa hasta» al fin del periodo pagado; aviso al dueño 7 y 1 días antes de vencer.
  Corregida (Victor): además, cada noche `billing:renew` extiende al fin del mes a toda empresa con suscripción activa sin
  estados vencidos; solo cae quien debe un estado vencido o terminó su plan. Nunca levanta una suspensión manual.
- D3 Importación: quien estaba de baja no se reactiva solo; la vista previa lo señala y RH lo reactiva con un botón.
- D4 Reclutamiento ARCO: se construyen las solicitudes de rectificación, cancelación, oposición y revocación (obligación LFPDPPP).
- D5 Clima: el piso de comentarios cuenta autores distintos, no textos.
- D7 Gastos (Victor): quien decide en contabilidad necesita empleado activo con su mismo correo; el vínculo explícito cuenta↔empleado en Miembros va después, en otro PR.
- D8 Gastos SAT (Victor): solo informativo, nunca bloquea (C-10 se queda); producción con `EXPENSES_SAT_ENABLED=true`.
- D9 ARCO de candidatos (Victor): cancelación = bloqueo inmediato + supresión a 30 días; rectificación por texto libre cifrado y RH corrige nombre/teléfono (el correo no); oposición por texto libre que RH responde; salir de la bolsa de talento con un botón inmediato.
- D10 Asistencia (Victor): botón «Agregar salida» en los días «Sin marca de fin» del reporte (lienzo primero); sin horario, el domingo es descanso (art. 69/73). Construido con recomendación: 16 h salida olvidada, mixta 7 h 30, turno por semana, festivos propios art. 75, año del domingo, ventana nocturna 4 h.
- Estado PRs: #209 R2 en main; #211 encuestas-privacidad con auto-merge; personas-acceso «lista» (evento EmployeeStartDateChanged incluido; B3 de Attendance va después en fix-asistencia).
- D6 Asistencia art. 61: jornada nocturna máxima 7 h; lo que pase es extra. Se corrige el criterio 2.9.

## Aquí, en serie (rama claude/fable-project-audit-7b67af, PR «Hallazgos STPS»)
| Estado | Tarea | Reporte |
|---|---|---|
| ✅ | NOM-035 N35-1 tramo, N35-2 canalización 5.5 | normas |
| 🔧 | NOM-037 5.7 equipo, fecha de alta real, capacitación 12 meses | 037-silla A2, A3 |
| ⏳ | Ley Silla R2: puestos «sin asiento por naturaleza» se evalúan | 037-silla A1 |
| ⏳ | NOM-035 medios/bajos: N35-3 informe 7.7, N35-4 evaluación con 0 respuestas, tarjeta del centro (WorkCenterController), `followUpSuggestion` | normas |
| ⏳ | NOM-037 medios/bajos: M1 listado 5.1, M2 lactancia (sin tocar TODO-LEGAL), B8 | 037-silla |
| ✅ | Ley Silla A1 + M3–M5, B2, B3, B4, B6 (10 commits) | 037-silla |
| ⏳ | Ley Silla ronda 2 (Victor): R7 medida Planeada/En curso cuenta solo con responsable y fecha, la anterior a la evaluación solo si está Hecha; C-07 dice «la plataforma fija 12 meses»; C-11 documenta que solo f=3 canaliza; mostrar `nature_reason` en la evaluación; «No aplica» con su motivo en centro e inspección | 037-silla B1, B5, M4 |
| ⏳ | Ley Silla: historial de evidencia y fotos, nunca borrar (C-17); necesita tabla de versiones y diseño aprobado primero | 037-silla B7 |
| ⏳ | Ley Silla, decidir después: versiones del reglamento depositado (B4) y si R3 pide el acta solo de la evaluación vigente | 037-silla |
| ⏳ | Cierre: tests de navegador NOM, `composer mutate:changed`, revisar `RememberDemoAttributionTest` | — |

## Sesiones en paralelo (una rama y un PR cada una)
| Sesión | Módulos | Hallazgos |
|---|---|---|
| asistencia | Attendance | worker A1 = ASI-A2 (D1), ASI-A1 nocturno tras medianoche, ASI-A3 (D6), ASI-M1 prima dominical, M2 festivo trabajado, M3 sin día de descanso, M4 zona de la corrección, M5 semana que cruza año, M6 RH agrega marca faltante, worker M6 marcas sin conexión tras baja |
| cobro | Billing, Tenancy (`active_until`) | money A1 WhatsApp no facturado, A2 cargo único perdido, A3 (D2), medios de Billing (prorrateo del alta, `billing:renew` sin reintento, suscripción terminada con acceso, borrador sin recalcular, aviso ignora reducciones, crédito sobre estado pagado), ops M «solo lectura al día 14» |
| gastos | Expenses | money A4 autoaprobación por correo distinto, SAT apagado por omisión y revisión sin `sat_status`, reembolso con foto duplicable |
| personas-acceso | Organization, WorkerAccess | worker A3 importación de bajas (D3), A2 invitación sin reintento, M5 sin correo; security A1 revocar llave no cierra sesión, M1 registrar llave sin prueba reciente, bajos de WorkerAccess (`/tickets` `valid_after`, llave a persona sin correo) |
| vacaciones | Leave | VAC-A1 = worker M3 corregir ingreso, VAC-M1 días adelantados (C-17), worker M2 doble devolución, VAC-M2 reingreso |
| denuncias-reclutamiento | Complaints, Recruitment | modules A1 casos huérfanos, A2 ARCO (D4), medios (formulario que caduca, candidato duplicado, repostulación silenciosa, cierre doble, fotos de teletrabajo → va a la sesión de aquí) |
| encuestas-privacidad | Surveys, Engagement, Assistant | privacy C1 resta de cortes, M1 (D5), B1 Humi con mínimo congelado |
| seguridad | Sso, Kernel, Compensation | security A2 IP real tras Cloudflare, M2 SSO salta 2FA, bajos (`trustHosts`, reporte compartido sin módulo, issuer SSO a red interna, `DeliveryLedger` sin `tenant_id`, equipo de Spatie en jobs) |
| operacion | Kernel, config, docs/operations | ops A5 correos esenciales `tries=1`, A1 `MAIL_MAILER` y su test, A2 endpoint de salud (colas, scheduler) para monitoreo, runbooks: restauración Postgres, custodia y rotación de `APP_KEY`, alta de la primera empresa de punta a punta, despliegue sin respaldo previo (A3), SPF/DKIM/DMARC |
| r2-storage | filesystems | ✅ código; falta Dokploy, rclone, prueba de humo, PR |

## Solo Victor (fuera del código)
- Respaldo de Postgres activo y una restauración ensayada (ops C2); respaldo nocturno de R2.
- `APP_KEY` en el gestor de contraseñas (ops C3).
- Revisión legal del aviso de privacidad, términos, contrato de encargado LFPDPPP, mención de Anthropic (ops C4).
- Abogado para los 20+12 `TODO-LEGAL` de políticas NOM-035/037 y constancias (ops A4, 037-M2).
- Dokploy: `MAIL_MAILER`, `RESEND_API_KEY`, `TRUSTED_PROXIES`, alertas de PostHog (ops A1, A2).
- Activar al primer cliente con «Activa hasta» correcto hasta que entre D2.
