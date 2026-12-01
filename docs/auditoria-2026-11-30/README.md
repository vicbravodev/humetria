# Auditoría antes del primer cliente — 2026-11-30

Siete auditores Fable, solo lectura, sobre `main` en `4bd93da61`. Ningún test corrido (el worktree no tenía `vendor/`):
todo lo CONFIRMADO está trazado en código. Reportes completos en esta carpeta (`audit-*.md`).

Veredicto: **no hay fuga entre empresas ni anonimato roto en NOM-035, Ley Silla ni clima/pulso**. El riesgo grande está
en operación (respaldos, llave, aviso legal) y en reportes que dicen «Cumple» cuando no.

## P0 — antes de dar de alta al cliente (operación, casi todo fuera del código)

| # | Hallazgo | Dónde | Reporte |
|---|---|---|---|
| 1 | Archivos de empresas (INE, CV, evidencias) en volumen local sin respaldo documentado | `compose.production.yaml:32` · VERIFICAR EN DOKPLOY | ops C1 |
| 2 | Postgres sin runbook ni ensayo de restauración | `compose.production.yaml:10` | ops C2 |
| 3 | `APP_KEY` sin resguardo fuera de Dokploy (sin ella CURP/RFC/NSS ilegibles) | `EloquentIdentityDocuments.php:47` | ops C3 |
| 4 | Aviso de privacidad «pendiente de revisión legal», sin Anthropic, sin términos; contrato de encargado LFPDPPP | `privacy-notice-content.ts` | ops C4 |
| 5 | `active_until` solo se mueve a mano: un cliente al corriente cae a solo lectura (423) sin aviso | `Tenant.php:78-95`, `ActivateTenant.php:23` | money A3 |
| 6 | Alertas de PostHog pendientes: Horizon/scheduler caídos no avisan | `observability.md:102` | ops A2 |
| 7 | Correo por SMTP sin rebotes; invitación del dueño y reset de contraseña con `tries=1` | `.env.production.example:55`, `horizon.php:210` | ops A1, A5 |
| 8 | `TRUSTED_PROXIES=*` tras Cloudflare: throttles «por dirección» compartidos (confirmar `request()->ip()` en prod) | `.env.production.example:13` | security A2 |
| 9 | Cada merge a `main` despliega con corte y `migrate --force` sin respaldo previo | `deploy.yml`, `compose.production.yaml:46` | ops A3 |
| 10 | 20 `TODO-LEGAL` en políticas NOM-035/037 y constancias que el cliente presentaría | plantillas | ops A4 |

## P1 — bugs de código que el cliente verá pronto

**Reportes que afirman cumplimiento falso (STPS):**
- NOM-035: evaluación «vigente» aunque el centro creció de guía (≤15→16+, ≤50→51+) — `Tenancy/Support/Nom035Route.php:78` (normas N35-1)
- NOM-035 5.5: solo mira la última evaluación cerrada e imprime «Nadie espera valoración clínica» — `Nom035Route.php:79` (N35-2)
- NOM-037 5.7 «Cumple» con solo escribir por qué no se entregó equipo — `Telework/Support/ComplianceRows.php:358` (037-A2)
- NOM-037: fecha de alta al padrón siempre hoy → altas falsas y 5.9 «Falta» al cargar a quienes ya teletrabajan — `JoinRoster.php:52` (037-A3) **pega directo en el alta**
- Ley Silla R2 «Cumple» con puestos «sin asiento por naturaleza» nunca evaluados — `Seating/Actions/StartAssessment.php:44` (SIL-A1)

**Asistencia:**
- Salida olvidada bloquea la entrada del día siguiente → jornada de ~24 h con 960 min extra — `RecordMark.php:72-87` (worker A1 = normas ASI-A2)
- Turno nocturno con entrada tras medianoche cae al día siguiente — `EffectiveMarks.php:201` (ASI-A1)
- Criterio 2.9 vs art. 61 LFT en jornada nocturna de 8 h (lectura legal) — `HoursCalculator.php:24-48` (ASI-A3)

**Cobro:**
- WhatsApp del mes nunca se factura — `BuildStatement.php:102-123` (money A1)
- Cargo único con fecha en mes ya facturado nunca se cobra — `BuildStatement.php:154` (money A2)
- Contadora puede liberar y pagar su propio gasto si su correo de usuario ≠ correo de empleado — `AccountingStep.php:85-89` (money A4)

**Personas y acceso:**
- Importación «actualiza» a dados de baja sin reactivarlos — `PlanEmployeeImport.php:151` (worker A3)
- Invitación masiva al portal: 1 intento, se pierde si Resend falla y el reenvío la salta 48 h — `SendWorkerInvitation.php` (worker A2)
- Revocar una llave no cierra su sesión, que puede registrar otra — `RevokeCredential.php:24-30` (security A1)
- Corregir año de ingreso duplica o pierde un periodo de vacaciones — `GrantEntitlements.php:130-139` (VAC-A1, worker M3)

**Denuncias y reclutamiento:**
- Casos huérfanos si el gestor pierde `handle-complaints` — `EndAssignmentsOnRoleConflict.php:25-44` (modules A1)
- Aviso de Reclutamiento promete ARCO que solo existe como «Acceso» — `RecruitmentDefaults.php:157` (modules A2)

**Privacidad (condicional):**
- Encuestas personalizadas anónimas: restar cortes revela a 1–4 personas — `Surveys/Support/Results/ResultsBuilder.php:94-112` (privacy C1).
  Verificado: aplica el mínimo por grupo y por corte sin generalizar filas, como sí hace Engagement. Crítico **solo si el
  cliente recibe Surveys**; rompe el invariante igual.

## P2 — Medios y decisiones del dueño

Ver cada reporte. Destacan: piso de 10 comentarios de clima con 5 autores (decisión), SSO salta 2FA, registrar llave sin
prueba reciente, días adelantados de vacaciones no descontados (C-17), doble devolución al cancelar, prima dominical y
festivo trabajado sin cálculo, informe 7.7 con N congelado, formulario de denuncia que caduca a las 2 h, candidato
duplicado al repostularse, SAT apagado por omisión, suscripción terminada que conserva acceso.

## No cubierto

Reclutamiento (entrevistas, ofertas, métricas), panel RH de Teletrabajo, Disclosure (redacción, dossier), kiosco/geocerca/PWA,
reglas fiscales de Compensation, `TransferCompany`, consola del superadmin a fondo, Fortify/Horizon más allá de configuración.
