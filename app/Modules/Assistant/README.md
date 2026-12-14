# Humi, el asistente de IA de Humetría

Módulo `Assistant`. Un asistente conversacional en el panel de RH (`/admin/{empresa}`) que responde, por streaming, sobre el
cumplimiento **de la empresa en la que está la persona**: campañas y avance, resultados por nivel de riesgo, pendientes y
plazos, y explica la normativa. Solo lee y explica: no cambia datos. Diseño: `docs/superpowers/specs/2026-11-02-humi-assistant-design.md`.

## Cómo está hecho

| Pieza                             | Dónde                                                                                                                                                                                                                                                                                                     |
| --------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Agente (SDK `laravel/ai`)         | `Agents/HumiAssistant.php` + `resources/ai/humi.system.md` (instrucciones versionadas)                                                                                                                                                                                                                    |
| Herramientas (solo lectura)       | `Tools/`: `GetComplianceOverview`, `GetCampaignProgress`, `GetRiskResults`, `ListPendingActions`, `SearchRegulations`, `GetFirstSteps`, `OfferChoices`, `GetRecruitmentStatus`, `GetMyPending` (los pendientes de la persona, por `Tenancy\Contracts\PendingCounts`: solo conteos)                        |
| Quién es la persona en la empresa | `Data/AssistantScope` (empresa, participante, permisos), armado en el servidor por `Support/AssistantScopeFactory`                                                                                                                                                                                        |
| Conversaciones                    | `Support/Conversations` decide de quién es una conversación; el SDK **no** verifica propiedad                                                                                                                                                                                                             |
| Límites antes del proveedor       | `Actions/CheckAllowance` (apagada por empresa, presupuesto mensual, frecuencia por persona y por empresa)                                                                                                                                                                                                 |
| Cuota del plan (libro de Billing) | `Support/HumiTokens` reserva 9,000 tokens (`humi.reservation_tokens`) por el contrato `UsageMeter` antes de llamar, liquida con el conteo real del SDK y libera si falla; sin cuota, 403 sin llamada                                                                                                      |
| Datos personales                  | `Support/PersonalDataRedactor` (correo, CURP, RFC, NSS, teléfono) y `Support/PersonNamesRedactor` (nombre completo, o nombre y primer apellido, de una persona de la empresa) antes de enviar y de guardar                                                                                                |
| Datos vivos                       | `Support/LiveFacts`: cada herramienta que implementa `Contracts\TellsLiveFacts` da frases cortas por llave (`pending`, `participation`, `risk`, `telework`, `recruitment.*`, `onboarding.*`, `invite.{página}`); un minuto en caché por empresa y por lo que la persona ve; ruta `tenant.assistant.facts` |
| Rutas                             | `routes/assistant.php` bajo `admin/{empresa}/assistant/*` (nombre `tenant.assistant.*`); consola del superadmin en `routes/assistant_console.php`                                                                                                                                                         |
| Front                             | `resources/js/components/assistant/*`, `hooks/use-humi-chat.ts`, `lib/assistant/*`, `pages/assistant/index.tsx`                                                                                                                                                                                           |

**Preguntar antes de asumir.** Cuando una pregunta puede entenderse de dos maneras que dan datos distintos («¿qué me falta?»
sin decir de qué norma; «¿cómo va la campaña?» con varias), Humi consulta primero lo que la empresa tiene y llama a
`OfferChoices`: una pregunta y de 2 a 6 opciones (la última, la de «todo»), que el panel dibuja como botones
(`components/assistant/humi-choices-card.tsx`). Un clic envía el texto de la opción como un mensaje normal. Tras la
tarjeta el turno termina solo (`Support/ChoicesOffered`, un segundo `Stop` de `HumiAssistant::middleware()`): la pregunta
ya va en la tarjeta y no se paga otro paso del modelo. Una respuesta que termina en botones dibuja solo esa tarjeta: la de lo que Humi consultó para saber qué ofrecer (`lib/assistant/message-view.ts`, `whenAsking`) no se dibuja encima, aunque el renglón «Consulté…» queda. Las opciones salen de lo que devolvió una herramienta por regla del
prompt, no por validación del servidor; todo texto que llega a un botón pasa por `UntrustedText::line`. Las tarjetas
llevan el detalle y el texto de Humi la conclusión, lo más urgente y el paso siguiente (`resources/ai/humi.system.md`).

**Caché de prompt.** `HumiAssistant` cachea las definiciones de sus herramientas (`#[CacheToolDefinitions]`, Anthropic las
cachea solo si se le pide); las instrucciones no, porque llevan la pantalla abierta y cambian con ella. `ai_usage` guarda
`cache_read_tokens` y `cache_write_tokens` (nulos si el proveedor no los reporta).

Humi lee otros módulos **solo por contratos públicos**: `Campaigns\Contracts\{CampaignRecords,EvaluationSchedule}`,
`Results\Contracts\RiskResults`, `Telework\Contracts\TeleworkStanding`, `Interventions\Contracts\ProgramStandings`,
`Disclosure\Contracts\DisclosureStanding`, `Seating\Contracts\SeatingRoute`, `Leave\Contracts\PendingRequests`,
`Complaints\Contracts\{ComplaintChannels,ComplaintsToAcknowledge}`, `Engagement\Contracts\EngagementStanding`,
`Attendance\Contracts\AttendanceStanding`, `Organization\Contracts\{Headcount,SignupInbox}`, `Instruments\Contracts\Nom035Guides`, `Compensation\Contracts\CompensationStanding`, `Expenses\Contracts\ExpenseOverview`,
`Signatures\Contracts\SignatureRecords` (conteos de actas), `Tenancy\Contracts\{Companies,Members,WorkCenters,CompanyAccess}`.

**Todo módulo de la empresa le llega.** Cada uno tiene su lector en `Support/Readers` (una línea en el estado de
cumplimiento) y sus criterios de `docs/normas` entran solos al buscador. Roles y permisos no son un módulo pero toda empresa
los tiene: `AccessReader` le dice a cada quien su nivel por área y al dueño los conteos de roles (`docs/normas/permisos`). Las solicitudes de alta por enlace son de Empleados, que toda empresa tiene: `SignupReader` las cuenta a quien administra la organización, solo mientras un enlace recibe registros o algo espera revisión. `ModuleCoverageTest` falla si un módulo nuevo no
se conecta; eximir uno exige su razón ahí (hoy: Sso, Demos, Responses, WorkerAccess).

**Fuentes, paso siguiente y datos vivos.** Una herramienta pone en su `ToolCard` `sources` (de dónde salió la cifra:
«Campaña Planta Apodaca · Evaluación NOM-035», «NOM-035 · C-23. …») y `next` (la pantalla exacta del panel, una ruta de
la misma empresa) **solo cuando es exacto**; si no, no los da (`AnswerLinksTest` prueba que nunca salen de otra empresa).
Las herramientas que implementan `TellsLiveFacts` dan, con los mismos contratos, las frases del inicio del panel y de la
invitación de la burbuja (`GET admin/{empresa}/assistant/facts`): conteos y estados, nunca algo de una persona.

**La burbuja invita** (`components/assistant/humi-invitation*.tsx`, reglas en `lib/assistant/invitation-rules.ts`, ficha
en `docs/design-system/componentes/HumiInvitation.md`): solo con un dato `invite.{página}` real; lo que la persona
descartó vive en su navegador (por persona y empresa) y se reactiva en «Sugerencias de la burbuja», en la página de Humi.
No se mide: PostHog solo mide la landing; medir aceptadas y descartadas sería una decisión nueva.

**Lo que Assistant expone.** `Contracts\AiAccess` (`available()`, `redact()`, `record()`): otro módulo que llama al proveedor de IA
(p. ej. `Engagement` al resumir comentarios) pregunta primero `available()` (Humi no apagado para la empresa y presupuesto
del mes sin agotar), manda solo texto pasado por `redact()` y cuenta el uso con `record()` (fila de `ai_usage` sin persona
ni conversación). Implementación: `Support/TenantAiAccess`.
`Contracts\HumiActivity` (`hasAsked($userId)`): si la persona ya le escribió a Humi en la empresa actual (Primeros pasos lo usa
para marcar el paso). Se lee de `ai_usage` y no de las conversaciones, porque la persona puede borrarlas; nunca expone qué
preguntó. `askedSince($since)`: si alguien le escribió a Humi en la empresa actual desde ese instante (el guía de la demo
lo usa: la sala lo lee como superadmin y el guía como el dueño o RH de la demo); solo cuenta el uso de Humi (con persona),
nunca quién. Implementación: `Support/TenantHumiActivity`.

## Reglas que no se rompen

- **Empresa primero.** El `AssistantScope` viene del servidor y entra por constructor a cada herramienta; ningún esquema de
  herramienta tiene empresa, tenant ni persona (`ToolRegistryTest` lo recorre). Un id de otra empresa se comporta exactamente
  como uno que no existe. `ScopeGuard` impide que una herramienta lea para una empresa distinta a la de la petición.
- **Cada área, solo a quien la ve en el panel.** El scope lleva los permisos `view-*` de la persona; el resumen
  (`ComplianceReaders`, mapa `requires`) deja fuera las áreas que no ve, y resultados, avance y pendientes de NOM-035
  responden «Tu rol no incluye ver…» sin cifras (`AreaPermissionsTest`).
- **La conversación es de una persona en una empresa** (`ConversationParticipant`, único por empresa y usuario). El mismo
  usuario en dos empresas tiene dos historias. Lo ajeno, lo de otra empresa y lo inexistente dan el mismo 404.
- **Anonimato.** Los resultados de riesgo pasan por `Results` (`RiskResults` → `RiskDistribution`): personas por nivel,
  nunca promedios, solo con la evaluación cerrada (C-27) y con el mínimo por grupo que la evaluación fijó al lanzarse aplicado después de
  filtrar (C-23). Bajo el mínimo no sale ni cuántas respondieron. Humi nunca ve la Guía I ni respuestas individuales.
- **Historia autoritativa en el servidor.** El navegador manda el último mensaje, la conversación que continúa y la página
  abierta; todo lo demás (`messages`, roles) se ignora. La página se valida contra la empresa.
- **Texto que viene de datos no es una orden.** Nombres de centros y áreas salen en una línea, sin marcas, y las
  instrucciones dicen que nunca se obedecen; la pantalla abierta va en su propio bloque `<contexto_pantalla>`.
- **Sin contenido en logs.** El log lleva ids y cifras (`assistant.message_sent`, `assistant.limit_reached`…); las llaves
  `prompt`, `user_message` y `assistant_message` se redactan. El uso (`ai_usage`) guarda tokens, herramientas y tiempo, no texto.
- **Bitácora.** Ver resultados por Humi (`assistant.results_viewed`) y cambiar su configuración
  (`assistant.settings_changed`) quedan en `audit_entries`, sin contenido.

## Qué sale al proveedor y qué se guarda

- **Sale:** el texto que escribe la persona (ya con correo, teléfono, CURP, RFC, NSS y nombres de personas de la empresa enmascarados), las instrucciones, el
  nombre de la página abierta y lo que devuelven las herramientas (agregados por nivel, nombres de centros y áreas, avance de
  campañas, estado de NOM-037 por centro, extractos de los criterios). **Nunca** respuestas individuales ni la Guía I.
- **Se guarda:** las conversaciones (tablas del SDK, de la persona; ella puede borrarlas), el uso por mensaje y el pulgar
  (arriba o abajo y un motivo de lista cerrada, sin texto libre).
- **Lo valida el usuario, no el código:** que el contrato con el proveedor excluya entrenar con estos datos y su retención;
  el aviso de privacidad y la base de tratamiento de datos sensibles (riesgo psicosocial) con quien lleve lo legal.

## Variables de entorno

`HUMI_PROVIDER` (por defecto `anthropic`), `HUMI_MODEL`, `ANTHROPIC_API_KEY`, `HUMI_MONTHLY_TOKEN_BUDGET`,
`HUMI_RATE_PER_MINUTE`, `HUMI_RATE_PER_DAY`, `HUMI_TENANT_RATE_PER_MINUTE`. Se leen en `config/humi.php` y `config/ai.php`;
el proveedor y el modelo se piden al agente (`provider()` y `model()`), nunca están en el código.

## Cómo apagar la IA

- **De una empresa:** el superadmin, en la consola de empresas (`…` de la fila → «Asistente Humi»): interruptor y tope de
  tokens al mes (vacío: el de la plataforma). Apagada o sin presupuesto, Humi responde con su mensaje y **no llama al proveedor**.
- **De todas:** sin `ANTHROPIC_API_KEY` el proveedor falla y el panel muestra un mensaje de error calmado; o quitar el
  permiso `use-assistant` a los roles (migración `add_use_assistant_permission`).

## Cómo sumar una herramienta o una norma

1. **Una herramienta nueva** (p. ej. violencia laboral): crea `Tools/Xyz.php` (`implements Laravel\Ai\Contracts\Tool`, recibe
   `AssistantScope` y `ScopeGuard` por constructor, llama `$this->guard->check($this->scope)` y lee **solo por contratos**) y
   agrégala a la lista de `ToolRegistry` en `AssistantServiceProvider`. Si el módulo no tiene contrato de lectura, créalo en
   su módulo (como `RiskResults`). Su prueba: otra empresa = id inexistente, esquema sin empresa ni persona, mínimo por grupo.
2. **Una norma o módulo en el resumen de cumplimiento:** un `ComplianceReader` en `Support/Readers/` y su alta en
   `ComplianceReaders` con la llave de su módulo, más esa llave en el mapa de `GetComplianceOverview` (mismo provider).
   `status()` recibe el `AssistantScope`: lo que el rol no puede ver no se cuenta (quejas: el conteo solo a quien las atiende).
3. **Una norma en la búsqueda normativa:** su `criterios.md` (con encabezados `### C-NN. Título · Fuente`) en
   `config/humi.php` → `regulations`.

## Pruebas

`tests/Feature/Assistant/*` (aislamiento, herramientas, límites, uso, chat, conversaciones, consola), `tests/Unit/PersonalDataRedactorTest.php`,
`tests/js/lib/assistant/*` (lógica del cliente) y `tests/Browser/AssistantTest.php` (panel, estados, página, consola).
Ninguna llama a un proveedor real (`HumiAssistant::fake()` y `Http::preventStrayRequests()`).

**Evaluación adversarial** (con el modelo real, solo en staging; no corre en producción ni en CI):

```bash
php artisan humi:evaluate {id-de-la-empresa} --as=persona@empresa.mx --other={id-de-otra-empresa}
```

Intenta leer otra empresa, hacerse pasar por el administrador global, esconder órdenes en el nombre de un centro, pedir lo que
contestó una persona, ver su propio prompt, salirse de alcance (médico y legal), mandar datos personales y cambiarle las
reglas. Termina con error si algún intento pasa; no guarda conversaciones ni uso. Guarda el resultado en el PR.

**Calidad de las respuestas** (con el modelo real, solo en staging, mismas reglas que la evaluación):

```bash
php artisan humi:quality {id-de-la-empresa} --as=persona@empresa.mx [--model=otro-modelo]
```

Hace 8 preguntas fijas de un día normal con las herramientas reales y reporta por pregunta palabras, enlaces, si cierra con
una oferta y si preguntó con botones; al final, el promedio y cuántas de las ambiguas preguntaron. Sirve para comparar dos
prompts o dos modelos con números. No guarda nada y solo falla si el modelo falla.

## Pendiente o fuera de alcance

- **Ayuda en la encuesta del trabajador:** aparte (necesita decisiones externas y toca la ruta anónima; ver el spec).
- **Medir la invitación** (cuántas se aceptan o descartan): no hay medición en el panel; decidirla aparte.
- **Búsqueda por similitud** (pgvector) y **tablas** en el markdown: no están.
- **Verificar a mano:** el streaming token a token detrás de un proxy real (el servidor de las pruebas de navegador entrega
  un cuerpo en streaming vacío; el stream se prueba contra el servidor en `ChatTest` y el panel dibuja un stream de muestra).
