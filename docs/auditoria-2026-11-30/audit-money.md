# Auditoría: dinero y límites comerciales

Alcance: Billing, Tenancy (CompanyModules / CompanyLimits), Compensation, Expenses. Solo lectura; nada se ejecutó ni se
editó. Todo hallazgo se trazó leyendo el código; no corrí tests. **CONFIRMADO** = el camino está trazado en código;
**PLAUSIBLE** = el mecanismo existe pero depende de datos, configuración u operación que no pude ver.
«Consecuencia de diseño» = el código lo hace a propósito (lo dice un comentario o el spec), pero el efecto para el
primer cliente merece decisión.

Rutas relativas a `app/Modules/` salvo que se indique.

No encontré ningún Crítico (nada que corrompa saldos, deje pagar dos veces un CFDI o rebase asientos).

---

## Alto

### A1. Los mensajes de WhatsApp del mes nunca llegan a un estado de cuenta — CONFIRMADO
- **Dónde:** `Billing/Actions/BuildStatement.php:102-123` (lee `usage_events` con `period_start` = mes del estado),
  `Billing/Actions/RenewSubscriptions.php:57` (el corte hace el borrador del mes el día 1 a las 02:00,
  `routes/console.php:261`), `Billing/Actions/GenerateStatement.php:35` (un mes tiene un solo estado: si existe, lo devuelve).
- **Escenario:** corte del 1 de diciembre → borrador de diciembre con 0 mensajes. La empresa manda 800 WhatsApp en
  diciembre (`period_start = 2026-12-01`). El estado de diciembre ya existe (y probablemente ya se emitió, es inmutable).
  El de enero solo lee `period_start = 2027-01-01`. Los 800 mensajes no entran a ningún estado.
- **Impacto:** `docs/operations/whatsapp.md:53` dice «cada mensaje aceptado se cobra»; en la práctica Humetría paga a Meta
  y no cobra nada, salvo que alguien descarte el borrador a fin de mes y lo regenere antes de emitir. WhatsApp ya está
  vivo en producción.
- **Arreglo:** facturar WhatsApp a mes vencido (la línea del estado del mes N lee el uso de N-1).

### A2. Un cargo de una sola vez fechado en un mes que ya tiene estado de cuenta no se cobra nunca — CONFIRMADO
- **Dónde:** `Billing/Actions/BuildStatement.php:154` (solo entra si `charge_on` cae dentro del mes del estado),
  `Billing/Http/Requests/StoreChargeRequest.php:44,83` (`charge_on` por omisión es hoy, sin validar contra estados
  existentes), `Billing/Actions/GenerateStatement.php:35`.
- **Escenario:** el 12 de diciembre se agrega «Implementación asistida $15,000» con la fecha por omisión. El estado de
  diciembre se hizo el día 1. El de enero exige `charge_on >= 2027-01-01`: lo excluye. El cargo queda con
  `billed_at = null` para siempre, sin ningún aviso.
- **Impacto:** es justo el cargo típico del primer cliente (implementación). Se pierde en silencio; solo se rescata
  descartando el borrador del mes (imposible si ya se emitió).
- **Arreglo:** en el estado del mes incluir todo cargo de una vez sin facturar con `charge_on < fin del periodo` (quitar el
  piso `>= inicio`).

### A3. La vigencia de acceso (`active_until`) es manual, no la mueve ningún pago ni renovación, y nadie avisa antes de que venza — CONFIRMADO (consecuencia de diseño)
- **Dónde:** `Tenancy/Models/Tenant.php:78-95` (pasado `active_until` → `Expired` = solo lectura, 423 en toda escritura),
  `Tenancy/Actions/ActivateTenant.php:23` (único lugar que la escribe), `Billing/Actions/RecordPayment.php` y
  `RenewSubscriptions.php` (no la tocan a propósito: «paying is not activating»). No hay notificación de vencimiento en
  `Tenancy/Notifications` ni comando programado que la revise.
- **Escenario:** se activa al primer cliente hasta el 31 de enero. Paga puntualmente febrero. El 1 de febrero a las 00:00
  su panel queda en solo lectura: RH no puede dar de alta, lanzar campañas ni aprobar; nadie recibió aviso, ni el dueño ni
  el superadmin.
- **Impacto:** un cliente que paga se queda bloqueado por un olvido operativo. El spec
  (`docs/superpowers/specs/2026-11-09-monetization-admin-design.md:368`) preveía que Billing escribiera esa fecha.
- **Arreglo:** que el corte extienda `active_until` de las suscripciones activas, o al menos un aviso diario al
  superadmin de «vence en N días».

### A4. «Nadie decide su propio gasto» en contabilidad depende solo de que el correo de la cuenta sea igual al del empleado — CONFIRMADO el mecanismo, PLAUSIBLE que ocurra
- **Dónde:** `Expenses/Support/AccountingStep.php:85-89` (`askedBy`), `Organization/Support/CompanyRoster.php:100-104`
  (`idsByEmail`: coincidencia exacta de correo y solo empleados activos).
- **Escenario:** la contadora entra al panel con `ana@empresa.mx`; en la plantilla importada su registro de empleada
  tiene `ana.perez@gmail.com` o no tiene correo. Pide un anticipo desde el portal. Sin jefe arriba (o tras la aprobación
  de su jefe) llega a contabilidad: `askedBy` da `false` y ella misma lo libera, acepta sus comprobantes y lo marca
  pagado/devuelto. Lo mismo si RH le cambia el correo al empleado después de pedir, o si su registro está dado de baja.
- **Impacto:** el control de segregación que el módulo promete se cae con un dato de plantilla distinto; la bitácora lo
  registra como una liberación normal, sin la marca `own`.
- **Arreglo:** ligar usuario↔empleado con un vínculo explícito (o, mientras, negar la decisión cuando el usuario no
  tiene empleado identificable y no es el dueño único).

---

## Medio

### M1. El primer mes (prorrateado) de un alta a mitad de mes no lo genera el corte — CONFIRMADO
- **Dónde:** `Billing/Actions/RenewSubscriptions.php:57` (solo hace el borrador del mes en curso),
  `Billing/Actions/SetSubscription.php` (no genera estado).
- **Escenario:** el cliente arranca el 10 de diciembre; el plan se captura ese día. El corte de diciembre ya corrió. El 1
  de enero se hace enero completo. El prorrateo de diciembre (22/31) solo existe si alguien lo genera a mano en la consola.
- **Impacto:** el primer cobro del primer cliente depende de la memoria del operador; nada lo lista como pendiente.
- **Arreglo:** que `billing:renew` también haga los meses anteriores sin estado desde `starts_on`, o generarlo al guardar el plan.

### M2. Si `billing:renew` no corre el día 1 a las 02:00, ese mes se queda sin corte — CONFIRMADO
- **Dónde:** `routes/console.php:261` (`monthlyOn(1, '02:00')`), `Billing/Actions/RenewSubscriptions.php:34,57`.
- **Escenario:** deploy o caída del scheduler en esa ventana. No hay reintento: las reducciones programadas no se aplican
  (`ApplyScheduledChanges` solo se llama desde ahí), las cancelaciones programadas no terminan y el mes no se factura.
  La corrida del mes siguiente solo hace su propio mes.
- **Arreglo:** correrlo diario (ya es idempotente) en vez de una vez al mes.

### M3. Al terminar una suscripción no cambia nada del acceso, los módulos ni el cupo de WhatsApp — CONFIRMADO
- **Dónde:** `Billing/Actions/RenewSubscriptions.php:82-87` (`end()` solo cambia el estado),
  `Billing/Support/UsageQuota.php:20-33` (el cupo no mira el estado de la suscripción),
  `Billing/Actions/BuildStatement.php:133` (una terminada ya no se factura).
- **Escenario:** el cliente cancela; el día 1 queda `ended`. Si su `active_until` es posterior, conserva panel, todos los
  módulos del plan y puede seguir mandando WhatsApp con el techo del plan, que ya nadie le factura. El spec
  (decisión 9, línea 390) pedía solo lectura 30 días y luego archivada.
- **Arreglo:** que `end()` restrinja la empresa (solo lectura) y que `UsageQuota::base` dé 0 a una suscripción terminada.

### M4. El borrador no se recalcula: un aumento antes de emitir, o a mitad de mes, no se cobra ese mes — CONFIRMADO (parte es diseño)
- **Dónde:** `Billing/Actions/SetSubscription.php:46-60` (los aumentos aplican al momento),
  `Billing/Actions/IssueStatement.php:34` (emite el borrador tal cual), `GenerateStatement.php:35`.
- **Escenario:** borrador del día 1 con 50 personas. El día 3 se sube a 200 personas y plan Integral: límites y módulos
  cambian al instante. El día 5 se emite el borrador: cobra 50 personas del plan anterior. El spec solo prorratea altas,
  así que el resto del mes va gratis; lo que no es diseño es que el borrador viejo se emita sin advertir que ya no
  corresponde al plan.
- **Arreglo:** al emitir, comparar el snapshot del borrador con la suscripción y exigir regenerarlo si difiere.

### M5. El SAT está apagado por omisión y la revisión nunca mira `sat_status` — CONFIRMADO el código, PLAUSIBLE el efecto en producción
- **Dónde:** `config/expenses.php:19` y `.env.example:258` (`EXPENSES_SAT_ENABLED=false`),
  `Expenses/Actions/AttachReceipt.php:122,147`, `Expenses/Actions/ReviewLine.php:52`, `Expenses/Actions/AcceptUpToCap.php:49`.
- **Escenario:** (a) si producción no tiene la variable en `true`, cualquier XML bien formado con el RFC de la empresa
  queda «deducible» sin consulta. (b) Con el SAT encendido, contabilidad puede aceptar un comprobante `cancelled`,
  `not_found` o aún `pending`: la acción no lo impide. (c) Se consulta una vez; una factura cancelada después de
  aceptada no se vuelve a ver.
- **Impacto:** reembolsos pagados contra CFDI cancelados o inventados; el módulo se vende como «validado ante el SAT».
- **Arreglo:** verificar la variable en producción y negar «aceptar» con `cancelled`/`not_found` (o pedir confirmación explícita).

### M6. Un reembolso sin CFDI se puede mandar dos veces — PLAUSIBLE
- **Dónde:** `Expenses/Http/Controllers/PortalExpensesController.php:39-51`, `Expenses/Actions/SubmitRequest.php:109`
  (`PersonLock` ordena, no deduplica). La unicidad solo existe por UUID de CFDI
  (`expense_lines_cfdi_once`).
- **Escenario:** la persona manda un reembolso con foto de ticket desde el celular con mala señal y reintenta: nacen dos
  solicitudes idénticas. Con XML la segunda se rechaza (`invoice_used`); con foto o PDF, no. Igual si reusa la misma foto
  en otra solicitud semanas después.
- **Impacto:** doble pago si jefe y contabilidad no lo notan.
- **Arreglo:** guardar el hash del archivo del comprobante y avisar/rechazar el repetido dentro de la empresa.

### M7. El aviso «próximo importe» ignora las reducciones programadas — CONFIRMADO
- **Dónde:** `Billing/Actions/SendBillingNotices.php:85` (cotiza con `BuildStatement` sobre la suscripción de hoy);
  las reducciones viven en `pending_*` y se aplican en el corte (`ApplyScheduledChanges`).
- **Escenario:** el cliente baja de 200 a 120 personas el día 20. El correo del día 26 le anuncia el importe de 200; el
  estado del día 1 sale por 120.
- **Impacto:** un correo al contacto de pago con una cifra que no es la que se le va a cobrar.
- **Arreglo:** cotizar el aviso con los valores pendientes cuando `pending_effective_on <= corte`.

### M8. Un crédito emitido sobre un estado ya pagado desaparece — CONFIRMADO (lo dice el comentario del modelo)
- **Dónde:** `Billing/Models/Statement.php:83-88` (`GREATEST(0, …)`, «not carried»), `Billing/Actions/AdjustStatement.php:87-93`.
- **Escenario:** estado de $11,600 pagado completo. Se emite un crédito de -$1,160 (p. ej. «Crédito WhatsApp noviembre»,
  el flujo que pide la conciliación). El saldo sigue en 0, el pago sigue aplicado entero (las aplicaciones son
  inmutables) y el pago no tiene «sin aplicar»: los $1,160 a favor del cliente no aparecen en ningún lado.
- **Impacto:** el crédito que se le promete al cliente no reduce nada salvo revertir y recapturar el pago.
- **Arreglo:** mostrar el saldo a favor por cuenta (crédito emitido menos saldo absorbido) o permitir aplicarlo al siguiente estado.

---

## Bajo

- **B1. `release()` con cantidad > 1 pone el contador en cero** — CONFIRMADO, latente.
  `Tenancy/Support/CompanyLimitCounters.php:52-53`: el segundo `UPDATE` corre después del primero (usado 3, libera 2 →
  queda 1 → `1 < 2` → 0). Hoy todos los llamadores liberan 1, así que no se dispara; el recuento diario lo corregiría.
  Arreglo: un solo `UPDATE` con `GREATEST(used - ?, 0)`.
- **B2. El chequeo de saldo al aplicar un pago puede leer un saldo viejo bajo concurrencia** — PLAUSIBLE.
  `Billing/Support/PaymentAllocator.php:68`: el subquery del saldo se evalúa antes de obtener el candado de la fila. El
  trigger (`…create_statements_and_payments_tables.php:233-236`) lo frena contra `total_cents`, pero no descuenta
  créditos: dos aplicaciones simultáneas a un estado con crédito podrían pasarse del saldo. Un solo operador: muy improbable.
- **B3. Un `float` en el camino del dinero.** `Billing/Actions/BuildStatement.php:123` y `ReconcileWhatsApp`:
  `(int) round($micros / 10_000)`. Exacto a estas magnitudes, pero rompe la regla «solo enteros» de `Quote`/`Mxn`;
  `Quote::divide()` ya existe para eso.
- **B4. «Integral pagado» para el descuento de canal cuenta por estado, no por pago.**
  `Billing/Support/Eligibility.php` usa `isPaying()` (activa o cancelación programada): un consultor con tres empresas
  activas que nunca han pagado recibe el descuento.
- **B5. Bajar asientos por debajo de la plantilla no avisa.** `Tenancy/Actions/SyncCompanyLimits.php:40` conserva `used`:
  la empresa queda encima del límite y solo no puede agregar (a propósito), pero la consola no muestra advertencia al
  capturar la reducción.
- **B6. El enlace compartido de compensación sigue abriendo si a la empresa se le quita el módulo.**
  `Compensation/Http/Controllers/SharedReportController.php` solo revisa empresa bloqueada, caducidad y revocación.

---

## Lo que revisé y está bien

- **Aritmética:** Billing, Expenses y Compensation trabajan en centavos enteros; Compensation usa `BigRational`
  (`Calculation/Money`, `Rate`); `Pesos::toCents` y `Money::parse` leen con regex, sin floats; `Mxn` solo formatea.
- **IVA y redondeo:** una vez por línea, medio centavo arriba (`Quote::divide`); el IVA del ajuste usa la tasa del
  original; el trigger exige que las líneas sumen el total al emitir.
- **Estados de cuenta:** uno por empresa y mes (índice único + captura de la carrera); emitido es inmutable por trigger;
  cargo de una vez en una sola línea (índice único) y devuelto al descartar el borrador.
- **Pagos:** referencia única por cuenta; no se borran, se revierten una vez; aplicaciones solo de inserción, con trigger
  que impide sobreaplicar el pago, pagar otra cuenta o un borrador; revertir reabre el saldo.
- **Asientos y centros:** `reserve` es un `UPDATE` condicional dentro de la misma transacción del alta; lo usan alta
  manual, importación (todo o nada, por el total de filas nuevas), reactivación, recontratación desde Reclutamiento y
  crear/restaurar centro. La importación no reactiva bajas. Recuento diario (`humetria:reconcile-limits`).
- **Reducciones de plan:** esperan al corte sin crédito, como dice el spec; los módulos que se pierden terminan el día
  efectivo y conservan su fila.
- **Gastos, flujo:** candado por solicitud y por persona; cada paso verifica estado bajo candado (doble clic en liberar,
  pagar, confirmar devolución o aceptar da `AlreadyDecided`); una aprobación por nivel (índice único); nadie está en su
  propia cadena de jefes; liberar entre 1 centavo y lo aprobado; montos positivos por `CHECK`.
- **Gastos, CFDI:** solo tipo ingreso, en MXN, con un timbre; RFC receptor = RFC de la empresa; UUID único por empresa
  entre líneas vigentes; la línea no puede pedir más que el total de la factura; sin DOCTYPE ni red al leer el XML.
- **Gastos, liquidación:** lo pagado con tarjeta o monedero de la empresa no cuenta como comprobado a favor de la
  persona; el faltante de un anticipo nace como un solo reembolso hijo con el umbral calculado sobre anticipo + faltante.
- **Enlace compartido de compensación:** token de 64 caracteres guardado como hash, 1 a 7 días, revocable, con throttle,
  `no-store`, auditoría de cada apertura y grupos pequeños plegados en «Otros». No verifiqué a fondo qué props llegan a
  la página (es del auditor de privacidad).
- **No cubierto a fondo:** las reglas fiscales de Compensation (cuotas IMSS, ISN, prima de antigüedad) contra
  `docs/normas/compensation`; `TransferCompany`/`PreviewTransfer`; el medidor de almacenamiento y de correo.
