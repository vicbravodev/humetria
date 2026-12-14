# Expenses (Gastos)

Anticipos y reembolsos de gastos de viaje y operación. La persona pide desde su portal (`/me/{slug}`, sin cuenta), su
línea de mando decide, contabilidad libera, revisa cada comprobante y paga, y RH ve el tablero. La plataforma **no mueve
dinero**: solo registra lo que se decidió. Diseño: `docs/superpowers/specs/2026-11-26-expenses-design.md`; criterios con
su fuente: `docs/normas/gastos/criterios.md` (entran solos al buscador de Humi).

## Flujo

- **Anticipo:** se pide antes de gastar, con partidas estimadas → jefes → contabilidad lo **libera** (entregado: lo aprobado o
  menos, nunca más; lo entregado es lo que se cierra, `released_cents`) → la persona comprueba lo real dentro del plazo → contabilidad revisa comprobante por comprobante → si sobró, la persona
  devuelve y contabilidad lo confirma; si faltó, el faltante sale como un reembolso ligado al anticipo. Si no gastó nada,
  lo dice en su portal («No gasté nada») y el anticipo queda «Por devolver» completo.
- **Reembolso:** se pide ya con comprobantes → jefes → revisión de contabilidad → **pagado**.
- Un comprobante que pasa del tope de su política se puede **aceptar hasta el tope** (`AcceptUpToCap`, ajuste
  `accept_up_to_cap` de la política, encendido por omisión): `accepted_cents` guarda lo reconocido y que fue parcial, y lo
  reconocido es lo que cuenta en el cierre, lo que se paga, el resumen, el CSV («Aceptado (MXN)») y Humi (criterio C-21).
- Un comprobante rechazado (con motivo) regresa a la persona, que lo corrige, lo reemplaza (y contabilidad recibe el aviso
  de que vuelve a revisión) o lo quita; contabilidad nunca
  rechaza la solicitud entera en la revisión. Con uno rechazado, la persona puede cancelar; un anticipo entregado que aún
  debe dinero no se cancela: queda «Por devolver» hasta que contabilidad confirma la devolución; comprobado al centavo, se
  liquida sin devolución y lo aceptado sigue contando.

## Estados (`RequestStatus`)

`awaiting_manager` (Con su jefe) → `awaiting_accounting` (Con contabilidad, solo anticipos) → `released` (Entregado; «Vencido»
si pasó su plazo sin comprobar y nadie lo ha resuelto) → `in_review` (En revisión; «Vencido» también si pasó su plazo
esperando a la persona: un comprobante rechazado y ninguno por revisar) → `approved` (Aprobada; en un anticipo,
«Por devolver») → `settled` (Liquidada). Fuera del camino: `rejected` y `cancelled`.

## Quién decide

- **Línea de mando** (portal, como Vacaciones): sale de `Organization\Contracts\ReportingLines`. La empresa fija cuántos
  niveles (1 por omisión) y un umbral opcional que suma uno; un aprobador por persona solo como excepción. **Plan B**: si a
  quien le toca está inactivo, ausente hoy (`Leave\Contracts\Absences`) o no contesta en los días hábiles de la empresa,
  sube al siguiente jefe; sin nadie arriba, pasa a contabilidad.
- **Contabilidad** (panel, permiso `approve-expenses-accounting`, rol plantilla «Contabilidad»): un grupo, decide el primero.
  Si nadie del grupo está activo o se pasa de los días, se avisa al dueño, que decide en su lugar (bitácora).
- **Nadie aprueba su propia solicitud**: quien es de contabilidad, o el último jefe de su cadena, la deja a otro integrante
  o al dueño. Excepción: el dueño que pide sin nadie más con `approve-expenses-accounting` decide lo suyo en el paso de
  contabilidad (recibe su aviso); queda en la bitácora como `expenses.decided_by_owner` con `own: true`.
  Quien decide en contabilidad se distingue de quien pidió solo por la plantilla: una persona activa de la empresa con su
  mismo correo (`AccountingStep::ownIds`). Sin ella, no decide nada ni ve pendientes, y la solicitud le dice por qué
  (`unlinked`); el dueño decide cuando nadie más de contabilidad puede (auditoría 2026-11-30, money A4).
- `view-expenses` (dueño, RH, lector, contabilidad) lee; `manage-expenses` (dueño, RH) configura y exporta el CSV.

Niveles, umbral, días del plan B, plazo de comprobación y bloqueo de anticipos son **por empresa** (`expense_settings`);
por nivel de puesto o grupo solo van los topes de la política (pasarse no bloquea: marca «excede la política») y si se
acepta hasta el tope.

## Deshacer (C-29)

Solo `approve-expenses-accounting`, nunca en su propia solicitud (ni el dueño solo; `AccountingStep::holdToUndo`, sin la
excepción del dueño), con motivo de 5 a 500 caracteres: `UndoReceiptReview` (el comprobante vuelve a `pending` y la
solicitud a `in_review`; no si el reembolso está pagado o el anticipo cerrado de otra forma que `settled_by = proven`),
`UndoPayment` y `UndoReturn` (`settled_by` `paid` o `returned` → `approved`), `UndoRelease` (sin comprobantes ni vencido →
`awaiting_accounting`) y `UndoRejection` (la última aprobación de contabilidad, por `decided_at` e id; las partidas
estimadas vuelven a vivir; no si `block_open_advances` bloquea). `ResolveOverdue` **no** se deshace. Cada una toma el
candado de la solicitud y relee dentro de él, vuelve a contar el paso desde hoy (`step_started_on`, `owner_alerted_at`) y
nunca llama `closeIfDone` ni `settle`. El plazo es `expense_settings.undo_days` (null: sin límite; 1 a 365 días hábiles de la
Ciudad de México desde la decisión, `UndoWindow`). Cada una guarda un `expense_reversals` (tipo, partida y cómo estaba,
aprobación, motivo, quién, cuándo se decidió y cuándo se deshizo) y audita `expenses.decision_undone` con `by_owner`, nunca
el motivo. **Es interno**: la persona no recibe aviso, y los avisos en cola de la decisión revisan el estado y ya no salen;
la solicitud solo le da `undo`, `reversals` y las aprobaciones deshechas a contabilidad.

## Comprobantes y CFDI

El XML se lee al subirlo (`CfdiReader`, sin DTD ni entidades, con tamaño máximo): CFDI de ingreso timbrado, RFC receptor
del perfil del centro de la persona (`Tenancy\Contracts\WorkCenters`), UUID sin usar en la empresa y total en centavos.
Las partidas de una solicitud rechazada o cancelada quedan anuladas (`voided_at`) y su factura libre para otra.
La revisión del panel muestra el PDF o la foto del comprobante abierto con `?inline=1` en la misma ruta autorizada de
descarga: se sirve `inline`, enmarcable solo por su propio origen (`X-Frame-Options: SAMEORIGIN`, `frame-ancestors 'self'`)
y auditado igual; el XML nunca se sirve para verse (se lee como texto). El estado ante el SAT se consulta en segundo plano (`VerifyCfdi`, contrato `CfdiVerifier`): es informativo y **nunca
bloquea** (criterio C-10). Sin factura: foto o PDF, la partida queda no deducible, y el mismo archivo (su SHA-256 tal como llegó, `receipt_sha256`) no
comprueba dos partidas vivas de la empresa (`receipt_used`).

## Lo que lee de otros módulos

`Organization` (`Roster`, `ReportingLines`, `Areas`, `JobGrades`; eventos `ManagerChanged` y `EmployeeDeactivated`, que
reacomodan los pasos abiertos), `Tenancy` (`CompanyModules`, `Companies`, `Members`, `WorkCenters`), `Leave`
(`Absences`), `Billing` (`MailBag`, `StorageGuard`) y `WorkerAccess` (sesión y sección del portal). Publica
`Contracts\ExpenseOverview` para Humi: conteos y centavos, nunca quién pidió, el motivo, un RFC ni un folio.

## Activación

`Module::Expenses` en `CompanyModules`, incluido en el plan Integral (y Enterprise). Dentro de la empresa, solo los centros
activos lo ven en el portal; un centro nuevo no lo trae. **Un centro con solicitudes abiertas no se apaga** (C-22):
`SaveCenters` lo rechaza diciendo cuántas hay, y Ajustes deja el interruptor quieto con la liga a Solicitudes de ese centro
(`?center=`). `Support\CenterRequests` las cuenta sin joins: agrupa las abiertas por persona y las reparte por el centro que
`Roster::findMany` dice hoy (bajas incluidas). Cambiar a la persona a un centro sin Gastos solo bloquea pedir algo nuevo:
lo que ya pidió lo sigue viendo, comprobando, corrigiendo, cancelando y descargando en su portal, y «Mis gastos» sigue en
su inicio mientras tenga algo sin resolver. Apagarlo para la empresa
cierra sus páginas del portal; lo abierto se termina desde el panel.

## Rutina diaria

`expenses:route-requests` (00:50, hora de México): plan B de los pasos, aviso al dueño de lo que esperó a contabilidad,
recordatorio a la persona tres días hábiles antes de su plazo de comprobación y marca de anticipos **vencidos** (sin
comprobar, o en revisión esperando a la persona con un comprobante rechazado), que quedan en la pestaña «Vencidos» hasta que contabilidad registra cómo se resolvió (devolución, descuento por nómina o
ingreso de la persona). Correr dos veces no cambia nada ni manda dos correos.

`expenses:prune-drafts` (01:10, hora de México; `Actions\PruneDrafts`): la limpieza de los gastos por enviar (C-28). Avisa
una vez a la persona de lo que lleva 83 días sin cambios (`prune_warned_at`; el correo y el WhatsApp salen a las 8:00 y
vuelven a leer) y borra lo que lleva 90 días sin cambios y cuyo aviso salió hace 7 días o más. De quien se dio de baja
(`Roster`: `active` y `terminatedOn`), avisa una vez por correo a quien tiene `manage-organization` y a contabilidad
(`ExpenseNotifier::toldOfLeave`; `leave_noticed_at`) y borra sus gastos 30 días después de la baja, nunca antes de 7 días
después de ese aviso; si la reactivan, olvida el aviso. Con Gastos apagado en la empresa o en el centro de la persona no
avisa ni borra, y olvida los avisos para darlos otra vez al volver a prenderlo. Las marcas no cuentan como cambio de la
persona (sin `updated_at` ni `touched_at`). Va persona por persona, en una transacción con `PersonLock` que vuelve a leer
bajo el candado (lo que la persona envía, mueve o cambia en ese momento se queda), y descarta los archivos y devuelve su
espacio después del commit. Los días se cuentan en el calendario de México (`Support\DraftRetention`). Correr dos veces no
cambia nada.

## Configuración (`config/expenses.php`)

- `EXPENSES_SAT_ENABLED` (falso por omisión: local, tests y staging no consultan; las facturas quedan «no consultado»).
- `EXPENSES_SAT_URL`, `EXPENSES_SAT_TIMEOUT_SECONDS`.
- Tamaños máximos del XML y de los comprobantes, en el mismo archivo.

## Privacidad y registro

Logs `expenses.<acción>` con ids y conteos, nunca el motivo, la descripción ni el motivo de rechazo. Van a la bitácora las
decisiones de contabilidad y del dueño, marcar pagado, resolver un vencido, exportar el CSV y cada comprobante que se
descarga desde el panel (`expenses.receipt_viewed`, con la partida y su tipo); los que descargan la persona y su jefe desde
el portal, no. También cada factura que contabilidad o el dueño buscan por su folio (`expenses.invoice_looked_up`, con
los últimos 4 caracteres del folio y si estaba en una solicitud, en los gastos por enviar de alguien o en ningún lado; la
solicitud como sujeto solo cuando estaba en una), lo mismo en el log, nunca el folio completo, la persona ni su nombre. Deshacer una decisión va a la bitácora (`expenses.decision_undone`) y al log con ids, nunca el motivo (C-29).
Las pantallas de Gastos no
se graban (`UNRECORDED`). Los avisos a la persona y a su jefe salen por correo y, cuando la empresa y la persona lo tienen encendido, por WhatsApp
(`WorkerAccess\Contracts\PortalNotices`, plantillas `expense_*`); los de la rutina de la madrugada esperan a las 8:00
(`PortalNotice::morning`). Contabilidad y el dueño, solo por correo. Sin avisos push. La limpieza de los gastos por enviar
registra solo conteos y el id de la persona (`expenses.drafts_prune_warned`, `expenses.drafts_pruned`,
`expenses.drafts_leave_noticed`, `expenses.drafts_cleaned`); el aviso de una baja a RH y a contabilidad dice nombre,
cuántos, total y día, nunca qué gastos son.

## Decisiones abiertas

Reglas de negocio que Victor dejó como están (2026-11-29) hasta que un cliente las pida. No son criterios
(`docs/normas/gastos/criterios.md`, lo que lee Humi): son huecos conocidos. Si una se decide, se vuelve criterio con su prueba.

### Tarjeta de la empresa sin factura

- **Hoy:** un gasto pagado con la tarjeta de la empresa (`PaidWith::CompanyCard`) se puede comprobar sin factura, con la foto
  del ticket, como cualquier gasto sin factura: queda no deducible y cuenta contra los topes sin factura de la política
  (C-11, C-17). Solo el monedero se libra de esos topes (C-27). El portal le dice a la persona que la tarjeta lleva factura,
  pero no se lo exige. Con factura, si su forma de pago no es 04 ni 28, contabilidad ve el aviso «TARJETA» (solo informa).
- **Opciones:** (a) dejarlo así; (b) exigir el XML cuando se paga con la tarjeta de la empresa (validación en
  `PortalExpenseRequest`, y quitar «Sin factura» del portal para ese caso); (c) permitirlo sin factura pero con un aviso
  propio a contabilidad, «Tarjeta de la empresa sin factura», además del de no deducible.
- **Falta decidir:** si una empresa con tarjeta empresarial acepta cargos sin CFDI (propinas, estacionamientos) o si todo
  cargo a su tarjeta debe facturarse a su nombre. Recomendación anterior: (b).

### «Aceptar hasta el tope» en lo que pagó la empresa

- **Hoy:** contabilidad puede aceptar hasta el tope (C-21) un gasto que pagó la empresa con su tarjeta o su monedero. Se
  guarda lo reconocido (`accepted_cents`) y eso es lo que cuentan el tablero, los CSV y Humi. Como lo que pagó la empresa no
  entra al cuadre del anticipo (C-27, `ProofClosing` solo suma `PaidWith::Own`), la diferencia entre lo cargado y lo
  reconocido no se le pide a nadie ni queda registrada como algo que la persona deba.
- **Opciones:** (a) dejarlo así (la empresa absorbe el excedente y no lo ve en el tablero); (b) que la diferencia la deba la
  persona: sumarla a lo que devuelve del anticipo o a un saldo por cobrar, con su aviso; (c) no permitir «Aceptar hasta el
  tope» en lo que pagó la empresa: solo aceptar completo o rechazar.
- **Falta decidir:** quién absorbe el excedente de un cargo de la empresa que pasa de la política y, si es la persona, cómo
  se le cobra (descuento, devolución) y si eso toca nómina. Recomendación anterior: (b).
