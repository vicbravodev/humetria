# Roadmap Humetría

> **Fuente de verdad del estado del producto.** Verificado contra código y commits — no contra checkboxes de planes.
> Los planes completos viven en `docs/superpowers/archive/`; los diseños aprobados en `docs/superpowers/archive/specs/`.
> Cada nuevo trabajo nace aquí antes de tener un plan.

Última verificación: 2026-12-07

---

## En producción (completo y en main)

| Módulo                             | Qué hace                                                                                     | PR(s) clave              |
| ---------------------------------- | -------------------------------------------------------------------------------------------- | ------------------------ |
| **Tenancy**                        | Empresas, centros, miembros, roles, límites por plan                                         | Base del sistema         |
| **Organization**                   | Áreas, empleados, niveles, organigrama                                                       | Base del sistema         |
| **WorkerAccess**                   | Identidad de la persona sin cuenta: llaves, enlaces de un solo uso, portal `/me/{slug}`      | Base del sistema         |
| **Campaigns / NOM-035**            | Evaluaciones NOM-035: campañas, participantes, encuesta Guías I/II/III                       | #—                       |
| **Responses + Results**            | Respuestas anónimas, tamizaje Guía I, agregados con mínimo por grupo                         | #—                       |
| **Instruments**                    | Catálogo de instrumentos (Guías I/II/III, NOM-037, Ley Silla)                                | #—                       |
| **Telework / NOM-037**             | Lista de verificación, documentos, comité, portal de teletrabajadores                        | #—                       |
| **Seating / Ley Silla**            | Asientos, evaluación de riesgo, encuesta                                                     | #—                       |
| **Interventions**                  | Programa de intervención: acciones, avance, evidencia                                        | #—                       |
| **Leave**                          | Vacaciones y permisos: políticas, saldos, solicitudes, festivos                              | #—                       |
| **Engagement**                     | Encuestas de clima y pulso, anónimas                                                         | #—                       |
| **Organization (organigrama)**     | Áreas, empleados, niveles de puesto, líneas de reporte                                       | #—                       |
| **Attendance**                     | Asistencia: checadores, kiosco, horarios, retardo, horas extra, correcciones, marcas offline | #239 #240 #251 #253 #255 |
| **Compensation**                   | Prestaciones, salarios por nivel, escenarios y su costo                                      | #—                       |
| **Complaints**                     | Canal de denuncias público, seguimiento anónimo, gestores                                    | #—                       |
| **Disclosure**                     | Difusión: documentos, políticas, acuses, publicación de resultados                           | #—                       |
| **Expenses**                       | Anticipos y reembolsos, aprobación por línea de mando, comprobación con CFDI/SAT             | #—                       |
| **Recruitment**                    | Requisiciones, vacantes, página pública, candidatos, entrevistas, ofertas, IA de apoyo       | #—                       |
| **Onboarding**                     | Expediente, documentos, contrato art. 25 LFT, acuse con llave                                | #—                       |
| **Surveys**                        | Encuestas personalizadas: constructor, anónimas/identificadas, QR, kiosco, resultados        | #—                       |
| **Messaging**                      | Gateway de WhatsApp y eventos de correo (Meta/Resend), plantillas, consentimiento            | #—                       |
| **Notifications**                  | Avisos push (Web Push/VAPID) a la persona trabajadora                                        | #—                       |
| **Conversations**                  | Bandeja de WhatsApp del equipo Humetría con quienes piden demo                               | #246 #248                |
| **Demos**                          | Solicitudes de demo, sala con sesiones, demo guiada interactiva, empresa demo                | #—                       |
| **Billing**                        | Cuentas, suscripciones, cargos, estados de cuenta, pagos                                     | #—                       |
| **Sso**                            | Inicio de sesión único OIDC (plan Integral)                                                  | #—                       |
| **FirstSteps**                     | Recorrido de primeros pasos del dueño                                                        | #—                       |
| **Assistant (Humi)**               | Asistente de IA: compliance overview, herramientas, lectores por módulo                      | #—                       |
| **Blog**                           | Blog público SEO: artículos en `content/blog/*.md`, SSR                                      | #—                       |
| **Announcements**                  | Avisos de la plataforma a empresas, modo mantenimiento                                       | #—                       |
| **Operations**                     | Consola superadmin: salud de colas, scheduler, webhooks                                      | #—                       |
| **Granular permissions**           | Roles propios, permisos directos, catálogo por módulo                                        | #—                       |
| **WhatsApp avisos y preferencias** | Avisos por WhatsApp además del correo, preferencias por empresa y por persona                | #238                     |
| **Menú por área**                  | Navegación por área de RH, bandeja de pendientes                                             | #204                     |
| **Landing nuevos módulos**         | Reclutamiento, Ingreso, Gastos y Encuestas como herramientas en el sitio                     | #249                     |
| **Signatures**                     | Firma por documento: acta con llave o tableta, verificación pública `/v/{código}`            | #257                     |

---

## Deuda técnica activa

| Qué                                                                    | Prioridad | Notas                                                          |
| ---------------------------------------------------------------------- | --------- | -------------------------------------------------------------- |
| **PR #252** — API de la app de la persona (registro, entrada e inicio) | Alta      | Abierto desde 4-dic, CI cancelado. Revisar si aplica o cerrar. |
| **`shards.json`** — tiempos de CI desactualizados                      | Media     | Actualizar con tiempos del CI de #257 cuando corra el semanal. |
| **Mutación semanal** — `mutation.yml`                                  | Rutina    | Corre cada lunes. Ver resultados en GitHub Actions.            |

---

## Próximo trabajo

> Vacío intencionalmente. El siguiente trabajo lo define Victor en la sesión de trabajo.
> Cada nuevo ítem entra aquí con: qué problema resuelve, su diseño aprobado (artefacto Claude) y estimación.

---

## Convenciones de este archivo

- **Solo entra lo verificado en código**, no lo planeado. Si está en el plan pero no en `app/Modules/`, no es "en producción".
- **"Próximo trabajo"** solo tiene ítems con diseño aprobado por Victor. Sin diseño = sin implementación.
- **Deuda técnica** es lo que ya existe pero está incompleto o roto, no features nuevas.
- Cuando un trabajo termina (CI verde, merge a main): se mueve de "Próximo trabajo" a "En producción".
- Los planes detallados van en `docs/superpowers/plans/` con su spec de diseño en `docs/superpowers/specs/`.
  Al terminar, se archivan en `docs/superpowers/archive/`.
