# Levantamiento de plantillas de WhatsApp (2026-11-28)

**Estado:** Victor aprobó las 5 decisiones y los textos el 2026-11-28. Las 50 se mandaron a Meta ese mismo día (cuenta «Humetría»), todas como UTILITY y en revisión. `proof_code_v1` falta: se crea a mano en WhatsApp Manager. Los textos de abajo son los que se mandaron; Meta pidió que ninguno terminara en variable, así que algunos llevan una frase final.

Fuentes: plantillas en Meta (cuenta «Humetría», negocio de Mariana Rdz), `TemplateRegistry` en `origin/main` y las ramas
`claude/expenses-module`, `claude/recruitment-module-research-e111d5` y `claude/custom-surveys`.

Reglas que siguen todas las propuestas:
- Solo a la persona trabajadora, candidata o de nuevo ingreso. RH, dueños, contabilidad y jefes con cuenta: correo (y push sin contenido).
- Nunca el canal de denuncias: rompería el anonimato.
- Trato de «usted», saludo «Hola, buen día.», sin nombres de personas, sin motivos, calificaciones, sueldos ni documentos en el texto: el detalle vive en el portal o en el enlace.
- Variables con nombre (`{{empresa}}`, `{{fecha}}`…), como las ya aprobadas. Pie «Humetría». Categoría UTILITY.
- Botón «Dejar de recibir» en todas, salvo las que avisan una obligación o una respuesta a algo que la persona pidió.

## Estado de hoy

| | Cuántas |
|---|---|
| Aprobadas en Meta | 6 (3 quedaron MARKETING: `engagement_invite_v1`, `seating_invite_v1`, `worker_invite_v1`) |
| Con envío conectado en el código | 3: `survey_invite_v1`, `engagement_invite_v1`, `worker_invite_v1` (esta última detrás de `WHATSAPP_WORKER_INVITE`, apagada) |
| Declaradas en el código pero nunca mandadas a Meta | 14 (13 de avisos del portal + `proof_code_v1` de autenticación) |
| Por inventar (huecos de main y de los 3 módulos nuevos) | 37 |

Hallazgos:
1. **Bug:** las invitaciones de Ley Silla y de Guía I por evento traumático salen por WhatsApp con `survey_invite_v1`, que dice «Como parte de la NOM-035». `seating_invite_v1` está aprobada y nunca se usa.
2. **Bloqueo de los avisos del portal:** Meta solo acepta la variable al final de la URL y las páginas del portal llevan la empresa en medio (`/me/{slug}/…`). Por eso las 13 declaradas tienen el botón «pendiente».
3. Los recordatorios (`survey_reminder_v1`, `engagement_reminder_v1`) están aprobados, pero el código decidió no mandarlos nunca por WhatsApp: a quien solo tiene celular no le llega ningún recordatorio.
4. Reclutamiento no guarda consentimiento de WhatsApp de la persona candidata, y su aviso de privacidad solo habla de correo.

## Lo que hay que decidir antes de mandar

1. **Una sola dirección corta para todos los avisos del portal y de Reclutamiento:** `https://humetria.com.mx/m/{{1}}`.
   La variable es un código del aviso; al abrirlo, la app lleva a la página exacta (pide la llave o la sesión, como hoy).
   La dirección queda fija en Meta al aprobarse, así que se decide ahora y se construye después.
   *Recomendación: sí.*
2. **Recordatorios por WhatsApp a quien recibió la invitación por WhatsApp.** Hoy no se mandan nunca.
   *Recomendación: sí, con el mismo enlace y una sola vez por recordatorio que RH pida.*
3. **Volver a mandar las 3 que quedaron MARKETING** como `_v2`, con un texto de aviso y no de invitación: cuestan menos y la persona no las ve como publicidad. Las `_v1` se archivan cuando las `_v2` se aprueben.
   *Recomendación: sí.*
4. **Reclutamiento:** las plantillas se mandan ya, pero no se envía ningún mensaje a una persona candidata hasta tener la casilla de consentimiento (desmarcada) y el aviso de privacidad actualizado.
   *Recomendación: sí.*
5. `proof_code_v1` es de autenticación y el MCP no la crea: se da de alta en WhatsApp Manager con el enlace que dé la herramienta.

## A. Volver a mandar como UTILITY (3)

| Plantilla | Texto | Botones |
|---|---|---|
| `engagement_invite_v2` | Hola, buen día. {{empresa}} le envió una encuesta anónima de clima laboral. Tiene hasta el {{fecha_limite}} para contestarla. Su enlace es personal y nadie verá sus respuestas individuales. | Contestar ahora · Aviso de privacidad · Dejar de recibir |
| `seating_invite_v2` | Hola, buen día. {{empresa}} le envió la encuesta de Ley Silla sobre los asientos y las pausas de su puesto. Tiene hasta el {{fecha_limite}} para contestarla. Su enlace es personal y solo sirve una vez. | Contestar ahora · Aviso de privacidad · Dejar de recibir |
| `worker_invite_v2` | Hola, buen día. {{empresa}} dio de alta su acceso al portal de personal. Para activarlo, abra su enlace personal; solo sirve una vez. | Activar mi acceso |

## B. Declaradas en el código, faltan en Meta (13 + 1)

Texto tal cual está en `TemplateRegistry`. Botón a `/m/{{1}}`.

| Plantilla | Módulo | Texto | Botones |
|---|---|---|---|
| `leave_decision_v1` | Vacaciones | Hola, buen día. {{empresa}} ya respondió su solicitud del {{fecha}}. Puede verla en su portal. | Ver respuesta · Dejar de recibir |
| `leave_to_decide_v1` | Vacaciones (jefe) | Hola, buen día. Tiene una solicitud de su equipo en {{empresa}} que le toca responder. Puede hacerlo en su portal. | Responder · Dejar de recibir |
| `policy_to_confirm_v1` | Difusión | Hola, buen día. {{empresa}} publicó su política de prevención y necesita que confirme que la leyó. Puede leerla y dar su acuse en su página. | Leer y confirmar · Dejar de recibir |
| `engagement_feedback_v1` | Clima | Hola, buen día. {{empresa}} publicó lo que hará a partir de la encuesta de clima. Puede leerlo en su página. | Leer · Dejar de recibir |
| `seating_risks_v1` | Ley Silla | Hola, buen día. {{empresa}} ya evaluó su puesto de trabajo. Puede leer el resultado y confirmar que se lo explicaron en su página. | Ver resultado · Dejar de recibir |
| `seating_questions_v1` | Ley Silla | Hola, buen día. {{empresa}} quiere hacerle dos preguntas sobre su trabajo de pie. Contestar es voluntario y toma un minuto. | Contestar · Dejar de recibir |
| `telework_invite_v1` | NOM-037 | Hola, buen día. {{empresa}} le pide completar su lista de verificación de teletrabajo. Puede hacerlo en su portal. | Completar lista · Dejar de recibir |
| `telework_reminder_v1` | NOM-037 | Hola, buen día. Tiene pendientes en su portal de teletrabajo de {{empresa}}. Puede revisarlos cuando guste. | Ver pendientes · Dejar de recibir |
| `telework_answered_v1` | NOM-037 | Hola, buen día. {{empresa}} respondió el aviso que usted envió. El detalle solo se ve en su portal. | Ver respuesta |
| `support_waiting_v1` | Resultados (Guía I) | Hola, buen día. {{empresa}} le dejó un aviso en su portal personal. Solo usted puede verlo. | Ver aviso |
| `attendance_correction_v1` | Asistencia | Hola, buen día. {{empresa}} respondió su solicitud de corrección de asistencia. Puede verla en su portal. | Ver respuesta · Dejar de recibir |
| `access_link_v1` | Acceso | Hola, buen día. Este es el enlace que pidió para entrar a su portal de {{empresa}}. Solo sirve una vez y vence en {{minutos}} minutos. | Entrar al portal |
| `key_registered_v1` | Acceso | Hola, buen día. Se registró una llave de acceso nueva en su portal de {{empresa}}. Si no fue usted, avísenos. | No fui yo |
| `proof_code_v1` | Acceso | Autenticación (código), en WhatsApp Manager. | — |

## C. Huecos de lo que ya está en producción (7)

| Plantilla | Cuándo | Texto | Botones |
|---|---|---|---|
| `trauma_invite_v1` | Guía I por evento traumático (arregla el bug) | Hola, buen día. {{empresa}} le pide contestar un cuestionario confidencial sobre su trabajo. Puede hacerlo hasta el {{fecha_limite}}. Su enlace es personal y solo sirve una vez. | Contestar ahora · Aviso de privacidad · Dejar de recibir |
| `attendance_mark_corrected_v1` | RH corrigió una marca (`CorrectMark`, `CorrectMarkDirectly`) | Hola, buen día. {{empresa}} corrigió una marca de su asistencia del {{fecha}}. Puede revisarla en su portal. | Ver mi semana · Dejar de recibir |
| `attendance_dispute_answered_v1` | RH respondió la objeción a su semana (`ResolveDispute`) | Hola, buen día. {{empresa}} respondió la objeción que hizo a su semana de asistencia. Puede verla en su portal. | Ver respuesta |
| `attendance_missing_exit_v1` | Cierre del día sin salida (`CloseDay`) | Hola, buen día. No quedó registrada su salida del {{fecha}} en {{empresa}}. Si salió, puede pedir la corrección en su portal. | Pedir corrección · Dejar de recibir |
| `attendance_week_to_confirm_v1` | Semana lista para confirmar | Hola, buen día. Su semana de asistencia en {{empresa}} está lista para que la confirme. Puede revisarla en su portal. | Confirmar semana · Dejar de recibir |
| `leave_days_granted_v1` | Aniversario (`GrantEntitlements`) | Hola, buen día. Ya tiene {{dias}} días de vacaciones disponibles en {{empresa}}. Puede consultarlos y pedirlos en su portal. | Ver mis vacaciones · Dejar de recibir |
| `leave_days_expiring_v1` | Antes de `ExpireExtraDays` | Hola, buen día. Tiene {{dias}} días de vacaciones en {{empresa}} que vencen el {{fecha}}. Puede pedirlos en su portal. | Ver mis vacaciones · Dejar de recibir |

## D. Encuestas personalizadas (5)

Las dos primeras ya están en la rama; el botón va al enlace de la encuesta (`surveys.respond.show`, termina en el token).

| Plantilla | Texto | Botones |
|---|---|---|
| `custom_survey_invite_anonymous_v1` | Hola, buen día. Le escribimos de parte de {{empresa}}. Tiene una encuesta anónima pendiente: nadie verá sus respuestas individuales. Puede contestarla hasta el {{fecha_limite}} y su enlace es personal. | Contestar ahora · Aviso de privacidad · Dejar de recibir |
| `custom_survey_invite_identified_v1` | Hola, buen día. Le escribimos de parte de {{empresa}}. Tiene una encuesta pendiente. Sus respuestas llevan su nombre. Puede contestarla hasta el {{fecha_limite}} y su enlace es personal. | Contestar ahora · Aviso de privacidad · Dejar de recibir |
| `custom_survey_reminder_anonymous_v1` | Hola, buen día. Le recordamos que su encuesta anónima de {{empresa}} sigue pendiente. Puede contestarla hasta el {{fecha_limite}}. Su enlace sigue siendo personal. | Continuar · Dejar de recibir |
| `custom_survey_reminder_identified_v1` | Hola, buen día. Le recordamos que su encuesta de {{empresa}} sigue pendiente. Sus respuestas llevan su nombre. Puede contestarla hasta el {{fecha_limite}}. Su enlace sigue siendo personal. | Continuar · Dejar de recibir |
| `custom_survey_extended_v1` | Hola, buen día. {{empresa}} amplió el plazo de su encuesta pendiente. Ahora puede contestarla hasta el {{fecha_limite}} con el mismo enlace personal. | Contestar · Dejar de recibir |

## E. Gastos (10)

| Plantilla | Cuándo | Texto | Botones |
|---|---|---|---|
| `expense_to_approve_v1` | Le toca al jefe (también al escalar) | Hola, buen día. Tiene una solicitud de gastos de su equipo en {{empresa}} por {{monto}} que le toca responder. Puede hacerlo en su portal. | Responder · Dejar de recibir |
| `expense_rejected_v1` | Rechazada | Hola, buen día. {{empresa}} rechazó su solicitud de gastos por {{monto}}. El motivo está en su portal. | Ver solicitud · Dejar de recibir |
| `expense_advance_released_v1` | Contabilidad liberó el anticipo | Hola, buen día. {{empresa}} liberó su anticipo de {{monto}}. Guarde sus comprobantes; tiene hasta el {{fecha}} para comprobarlo. | Ver mi anticipo · Dejar de recibir |
| `expense_proof_due_v1` | 3 días hábiles antes del plazo | Hola, buen día. Su anticipo de {{monto}} en {{empresa}} debe comprobarse a más tardar el {{fecha}}. Puede subir sus comprobantes en su portal. | Subir comprobantes · Dejar de recibir |
| `expense_proof_overdue_v1` | Venció sin comprobar | Hola, buen día. Venció el plazo para comprobar su anticipo de {{monto}} en {{empresa}}. Si tiene sus comprobantes, súbalos cuanto antes en su portal. | Ver mi anticipo |
| `expense_receipt_rejected_v1` | Contabilidad rechazó un comprobante | Hola, buen día. {{empresa}} rechazó un comprobante de su solicitud de gastos. Puede reemplazarlo o quitarlo en su portal; su solicitud sigue abierta. | Ver comprobante · Dejar de recibir |
| `expense_approved_v1` | Reembolso aprobado | Hola, buen día. {{empresa}} aprobó {{monto}} de su reembolso. Le avisaremos cuando quede pagado. | Ver solicitud · Dejar de recibir |
| `expense_paid_v1` | Reembolso pagado (hoy no avisa nada) | Hola, buen día. {{empresa}} registró el pago de su reembolso por {{monto}}. Puede ver el detalle en su portal. | Ver solicitud · Dejar de recibir |
| `expense_return_due_v1` | Debe devolver parte del anticipo (o canceló debiendo) | Hola, buen día. Tiene que devolver {{monto}} de su anticipo en {{empresa}}. Los detalles están en su portal. | Ver mi anticipo |
| `expense_settled_v1` | Anticipo liquidado | Hola, buen día. Su anticipo de {{monto}} en {{empresa}} quedó liquidado por {{forma}}. Puede ver el detalle en su portal. | Ver mi anticipo · Dejar de recibir |

`{{forma}}`: «devolución», «descuento por nómina» o «registro como ingreso».

## F. Reclutamiento e Ingreso (12)

Las de candidatos solo salen con consentimiento (decisión 4). El rechazo nunca llega por WhatsApp: va en `application_update_v1`, que solo dice que hay novedades.

| Plantilla | Para | Texto | Botones |
|---|---|---|---|
| `application_update_v1` | Candidato | Hola, buen día. Hay novedades sobre su postulación a {{vacante}} en {{empresa}}. Puede consultarlas con su enlace. | Ver mi postulación · Dejar de recibir |
| `interview_scheduled_v1` | Candidato | Hola, buen día. {{empresa}} le invita a una entrevista para {{vacante}} el {{fecha}} a las {{hora}}. Los detalles y la invitación para su calendario están en su correo y en su enlace. | Ver detalles · Dejar de recibir |
| `interview_rescheduled_v1` | Candidato | Hola, buen día. Cambió la fecha de su entrevista para {{vacante}} en {{empresa}}: ahora es el {{fecha}} a las {{hora}}. Los detalles están en su enlace. | Ver detalles · Dejar de recibir |
| `interview_cancelled_v1` | Candidato | Hola, buen día. {{empresa}} canceló su entrevista para {{vacante}} del {{fecha}}. Le avisaremos si hay una nueva fecha. | Ver detalles · Dejar de recibir |
| `interview_reminder_v1` | Candidato | Hola, buen día. Le recordamos su entrevista para {{vacante}} en {{empresa}} mañana a las {{hora}}. Los detalles están en su enlace. | Ver detalles · Dejar de recibir |
| `offer_sent_v1` | Candidato | Hola, buen día. {{empresa}} le envió una propuesta para {{vacante}}. Puede responderla antes del {{fecha}} desde su enlace personal. | Ver propuesta · Dejar de recibir |
| `offer_expiring_v1` | Candidato | Hola, buen día. Su propuesta para {{vacante}} en {{empresa}} vence el {{fecha}}. Puede responderla con su enlace. | Ver propuesta · Dejar de recibir |
| `onboarding_documents_v1` | Nuevo ingreso | Hola, buen día. Para completar su ingreso a {{empresa}}, suba sus documentos en su portal. | Subir documentos · Dejar de recibir |
| `onboarding_documents_reminder_v1` | Nuevo ingreso | Hola, buen día. Le faltan {{cuantos}} documentos para completar su ingreso a {{empresa}}. Puede subirlos en su portal. | Subir documentos · Dejar de recibir |
| `onboarding_document_rejected_v1` | Nuevo ingreso | Hola, buen día. {{empresa}} necesita otra versión de uno de sus documentos de ingreso. El motivo está en su portal. | Ver documento · Dejar de recibir |
| `contract_to_acknowledge_v1` | Nuevo ingreso | Hola, buen día. {{empresa}} le pide leer su contrato y firmar el acuse en su portal. | Leer contrato |
| `first_day_reminder_v1` | Nuevo ingreso | Hola, buen día. Le recordamos que su primer día en {{empresa}} es el {{fecha}}. Si tiene dudas, consulte su portal. | Ver mi portal · Dejar de recibir |

## Lo que no va por WhatsApp

- Canal de denuncias (anonimato).
- Todo lo de RH, dueños, contabilidad, gestores y jefes con cuenta: resúmenes, alertas, cobranza, cuentas. Siguen por correo.
- Renovación de la bolsa de talento y «vacantes nuevas»: sería MARKETING y pide otro consentimiento.
- Confirmación de que se recibió una solicitud de gastos o una postulación: no aporta lo suficiente para el costo.

## Después de aprobarse (construcción)

1. Ruta corta `/m/{codigo}` y su redirección al aviso exacto del portal o del enlace de Reclutamiento.
2. Registrar las plantillas nuevas en `TemplateRegistry` y conectar el envío de cada aviso a la persona con `ChannelPicker` y `ChannelConsent`, con respaldo por correo, como hoy en Clima y Campañas.
3. Arreglar el bug de Ley Silla y Guía I por trauma.
4. Recordatorios por WhatsApp (si se aprueba la decisión 2).
5. En cada rama (Gastos, Reclutamiento, Encuestas personalizadas): su parte, en su propio PR; las plantillas se dan de alta en Meta desde ya.
