# Módulo Payroll: nómina mexicana completa en Humetría

**Autor:** Victor Jesus Bravo de la Peña
**Fecha:** 2026-11-28
**Modo:** BRAINSTORM (EGM), sobre la hipótesis que confirmó el dueño
**Base:** `docs/superpowers/specs/2026-11-27-ruta-nomina-investigacion.md` y el código de esta rama

| Revisor | Estado |
| --- | --- |
| `egm-design` | completado |
| `egm-codebase-details` | completado |
| `egm-zoom-out` | completado |
| `egm-comprehension` | completado |
| `egm-implementation-readiness` | completado |
| `egm-structural` | completado |
| `egm-inventive-catalyst` | completado |

---

## Overview

Humetría suma un módulo `Payroll` que calcula la nómina mexicana completa: los cuatro periodos, asimilados, aguinaldo, PTU,
finiquitos y liquidaciones, ajuste anual, prestaciones superiores por grupo, INFONAVIT, FONACOT, pensión alimenticia,
comisiones, destajo y horas extra. Admite varias razones sociales y varios registros patronales dentro de una sola empresa.
Timbra CFDI 4.0 con Nómina 1.2 a través de un proveedor. No mueve dinero: entrega archivos (el layout del banco, DISPMAG y
SUA). Lee las incidencias de Attendance y Leave, y los datos de la persona de Organization, solo por sus contratos públicos.

Los siete revisores coinciden en esto: **la idea es viable y "completa" está bien como alcance del código. No está bien como
alcance de la responsabilidad.** Hoy el código no tiene dónde guardar una razón social extra, el motor no puede reusar lo
fiscal de Compensation sin romper la arquitectura, y nada demuestra al centavo los eventos anuales. Todo tiene salida.
Este documento propone:

- encender cada concepto de nómina solo cuando tenga evidencia (examples firmados y casos reales);
- usar el historial ya timbrado del piloto como oráculo;
- separar `Employer`/`Employment` del tenant.

---

## Analysis

### 1. Bloqueadores (lo que hace la hipótesis incorrecta o insegura tal como está)

**B1. Ninguna pieza de Compensation es pública para Payroll.** La investigación dice que la fase 4 "reusa `FiscalParameter`
y lo patronal de Compensación". Todo lo que reusaría es interno del módulo:

- `app/Modules/Compensation/Models/FiscalParameter.php`
- `app/Modules/Compensation/Support/FiscalParameters.php`
- `app/Modules/Compensation/Support/Calculation/{Money,Rate,IntegrationFactor,EmployerContributions,SeniorityPremium}.php`
- `app/Modules/Compensation/Models/WorkRiskPremium.php`

`tests/Unit/ArchitectureTest.php` (líneas ~125-130 y ~209-214) falla si otro módulo los importa. El único contrato,
`Compensation/Contracts/CompensationStanding.php`, devuelve solo conteos. *(design, codebase-details, readiness, zoom-out)*

**B2. El modelo de parámetros fiscales no puede fijar las tablas de nómina.** `FiscalParameter` es un escalar
(`value_int/scale`) con llave `key[:state]`, global y editable. Falta todo esto:

- la tarifa del art. 96 y el subsidio, que son tablas por tramo y por periodicidad;
- los catálogos versionados;
- la garantía de que un periodo cerrado se recalcule igual si alguien corrige una fila.

*(design)*

**B3. No hay sitio para una razón social ni un registro patronal extra.**

- `Tenancy/Models/Tenant.php` y `Tenancy/Data/TenantData.php` tienen un solo `legal_name` y un solo `rfc`.
- `Tenancy/Models/WorkCenter.php` y `Tenancy/Data/WorkCenterData.php` no tienen registro patronal.
- `WorkRiskPremium` guarda una prima por empresa, pero `docs/normas/compensation/criterios.md` §2.2 dice que el IMSS la fija
  por registro patronal.
- `Organization/Data/EmployeeData.php` permite `workCenterId` nulo, así que una persona sin centro no tiene camino a un
  registro.
- La investigación cuelga el registro patronal del centro de trabajo (línea ~238). Eso no cubre:
  - un centro con gente bajo dos registros;
  - una persona contratada por dos RFC a la vez (sueldos en A, asimilados en B);
  - la llave del timbrado, que va por RFC y no por empresa.

*(design, codebase-details, readiness)*

**B4. Los salarios se ligan por `employee_number`, no por persona.**

- `Compensation/Models/SalaryOverride.php` y `Organization/Data/CompensationPerson.php` identifican a la persona solo por su
  número de empleado.
- Ese número es nulo y editable en `Employee`: si a alguien lo renumeran, su historial de salario se desprende sin aviso.
- No hay frecuencia de pago ni tipo de salario (fijo, variable o mixto).

*(codebase-details)*

**B5. No existe un oráculo de pruebas.**

- `docs/normas/nomina/` no existe.
- La tarifa del art. 96 (Anexo 8 RMF 2026) está marcada [NV] y nadie la ha leído.
- El contador está "por confirmar" en §9 de la investigación.
- `docs/normas/compensation/criterios.md` prohíbe tomar valores de fuentes secundarias, y la Rev. E se apoya en KPMG.

Por eso hoy no se puede escribir ni firmar el primer test de ISR. *(readiness, structural)*

**B6. Faltan los saldos iniciales.** El piloto empieza a medio año, saliendo de NOI. Todo esto necesita acumulados del año
por persona:

- el ajuste anual (art. 97);
- los topes anuales de exención (aguinaldo, PTU, prima);
- el SBC variable por bimestre;
- los saldos de INFONAVIT y FONACOT;
- la antigüedad para el finiquito.

Ninguna fase importa esos acumulados. Sin ellos, el ajuste anual del año piloto sale mal. *(design, readiness)*

**B7. Timbrar en producción durante la corrida en paralelo duplica CFDI.** Si NOI sigue timbrando, Humetría solo puede
timbrar en sandbox hasta el corte. Después del corte, revertir significa cancelar o sustituir CFDI (motivos 01-04), no
deshacer un cambio en la base. Además, timbrar no es idempotente: el `tries=3` que CLAUDE.md pide por omisión para los jobs
puede timbrar dos veces tras un timeout. *(readiness, design)*

**B8. La investigación no respalda el concepto que se aprobó.**

- El documento conserva el veredicto viejo ("Nómina completa: no ahora") junto al nuevo, con dos tablas de fases cuyas
  escalas S/M/L significan cosas distintas.
- En varias secciones sigue defendiendo la postura rechazada: §4.3, §6 ("fuera de la rama B no se construye", Banorte
  primero), §7.2 ("No es la nómina"), decisiones 7 y 10.
- No investiga partes del alcance:
  - asimilados (solo aparece el código 09);
  - comisiones y destajo;
  - el orden de prelación y el tope de la pensión alimenticia;
  - el reparto de la PTU;
  - el ISR de la indemnización (art. 95);
  - las prestaciones superiores por grupo;
  - las varias razones sociales.
- Dice que el sistema del piloto es desconocido; es NOI.
- Pone SUA en la fase 6, pero lo que describe ahí son movimientos de IDSE/DISPMAG, y en §5.1 SUA sigue bloqueado.

*(comprehension, structural)*

### 2. Decisiones de módulo y de modelo de datos

**Razón social contra tenant.** El `tenant_id` sigue siendo la única llave de aislamiento. Dentro de él, Payroll es dueño de
tres entidades:

- `Employer`: RFC, nombre, régimen fiscal, CP, organización del proveedor de timbrado y estado para el ISN.
- `EmployerRegistration` (registro patronal): pertenece a un `Employer` y se queda con la prima de riesgo con vigencia, que
  hoy vive mal en `WorkRiskPremium`.
- `Employment`: persona × empleador × registro × fechas × régimen (02, 09…) × periodicidad × grupo de prestaciones.

**La nómina corre por `Employment`, nunca por `Employee`.** Tenancy no se toca. NOM-035 sigue usando el RFC del tenant.
*(design, zoom-out)*

**Asimilados.** Si fueran `Employee` normales contarían para los umbrales de NOM-035, para los asientos de
`CompanyLimits`/Billing, para la política de Attendance ("todos por omisión") y para Leave. Se proponen así:

- un `Employment` con régimen 09, ligado a la persona de Organization cuando exista;
- Organization expone en su contrato una bandera `isLaborRelation`, que Attendance y NOM-035 respetan;
- un asimilado que no está en Organization se registra como "beneficiario" propio de Payroll.

Hay que confirmarlo con el abogado. *(design, zoom-out)*

**Cierre del periodo de nómina contra `WeekStatus`.**

- Hoy:
  - `WeekStatus` es interno (`Attendance/Enums`).
  - Las semanas van de lunes a domingo y una quincena las corta.
  - `Actions/ReopenWeeks.php` y `Listeners/ReopenOnAbsence.php` reabren sin emitir evento.
  - Jornada §5.2 y §3.3.1 permiten correcciones hasta 35 días después.
- La propuesta:
  - **Payroll es dueño de su periodo, de su cierre y de su congelamiento, y nunca espera a `WeekStatus`.**
  - Al cerrar, copia lo que devuelven los contratos a un `PeriodInput` inmutable con hash.
  - El cálculo es una función pura: `fn(PeriodInput, tablas fiscales@fecha, configuración) → resultado`. No lee otros
    módulos ni el reloj.
  - Una corrección que cae en un periodo cerrado genera una línea de ajuste en el siguiente periodo abierto (es la decisión 11
    de la investigación).
  - Ese mismo `PeriodInput` sirve para la corrida en vivo, para reproducir el historial y para los tests.

*(design, inventive, codebase-details)*

**Contratos que faltan.**

| Módulo | Falta | Evidencia |
| --- | --- | --- |
| Compensation (o un módulo fiscal nuevo) | `FiscalTables` versionadas e inmutables; `Money`/`Rate` públicos o en el kernel | B1, B2 |
| Attendance | `PayrollIncidents::between(from, to, ids)`: horas dobles y triples por día, descanso y festivo trabajados, faltas | `Data/WeekSummary.php` y `DayHours.php` son públicos, pero ningún contrato los devuelve |
| Attendance | Un evento al reabrir una semana o resolver una corrección | `ReopenWeeks` no emite nada |
| Leave | Festivos con su tipo (art. 74 contra los de la empresa) | `Contracts/Absences.php::holidaysBetween()` devuelve fechas sueltas, y solo los del art. 74/75 se pagan dobles |
| Leave | Días hábiles cargados, prima vacacional por persona, permiso con o sin goce, incapacidad (solo el tipo) | `VacationTerms` expone solo lo de la empresa; C-22 esconde el tipo |
| Organization | RFC, CURP, NSS, apellidos separados, CLABE, CP fiscal, tipo de contrato, jornada; contrato con id + número + ingreso + baja | `Models/Employee.php` no tiene ninguno; `RosterEntry` no trae número |
| Tenancy | `Module::Payroll` y su lugar en `config/billing.php` | `Tenancy/Enums/Module.php` |
| Assistant | Un lector: estado del periodo, personas sin datos, movimientos IMSS pendientes | `tests/Feature/Assistant/ModuleCoverageTest.php` |

**Criterios que "mandan" y cambian en el mismo PR:** vacaciones C-07, C-08 ("Humetría no conoce salarios"), C-22 y C-23 (sin
incapacidades IMSS). También los pendientes de jornada que se vuelven dinero en cuanto las horas extra pagan: la evidencia del
plan B sin conexión, las marcas de campo sin ubicación, el tope de retención y el art. 804. *(design, comprehension)*

**Otras decisiones de datos:**

- **Cifrado con búsqueda.** El cast `encrypted` no es determinista: RFC, CURP y NSS no pueden tener `unique` ni buscarse.
  Cada uno necesita una columna índice ciega (HMAC). `RedactSensitiveData` debe sumar `curp`, `nss`, `clabe`,
  `infonavit_credit` y `folio`.
- **Recibos inmutables.**
  - Las líneas del periodo cerrado y los recibos timbrados son de solo inserción, con trigger de Postgres como `audit_entries`.
  - Cancelar o sustituir crea filas nuevas ligadas al UUID original.
  - El XML timbrado se guarda byte por byte.
- **Timbrado.**
  - Máquina de estados: draft → sent → stamped / failed / cancelling / cancelled.
  - Llave de idempotencia por recibo, conciliada con el proveedor antes de reintentar.
  - Contrato `Stamper` con su fake y una regla `arch()` de puerta única, como WebPush.
- **Retención de 5 años (CFF).** Choca con las cuotas de `StorageGuard`: los CFDI quedan exentos o con cuota propia.
- **Cuentas de sindicato.** `TenantType::Union` no habilita Payroll.

*(design, codebase-details)*

### 3. Orden de construcción propuesto (cada paso se entrega y se prueba solo)

1. **La investigación se congela como evidencia y se escribe una nota de decisión corta.** Problema → decisión → alcance que
   nombra cada concepto → decisiones abiertas. Ver §5.
2. **Contrato fiscal compartido.** Tablas versionadas e inmutables para la tarifa del art. 96 y el subsidio por periodicidad,
   UMA y salario mínimo. `Money` y `Rate` se publican. Las pruebas de Compensation siguen en verde y el `arch()` no cambia.
3. **`Employer`, registros, `Employment` y datos fiscales cifrados.** Incluye la importación del catálogo de NOI (apellidos,
   RFC, NSS, SBC confirmado), una compuerta de "datos completos" por persona y el lector de Humi ("N personas sin NSS"). Ya
   sirve sin motor.
4. **DISPMAG.** Altas, bajas y modificaciones de SBC fijo, con archivos dorados posición por posición. Le da valor al piloto
   aunque siga en NOI.
5. **Periodos, cierre, `PeriodInput` y contratos de incidencias.** Se exporta la prenómina en el formato de NOI: es la salida
   de emergencia permanente.
6. **Importación de saldos iniciales de NOI y el comando de diferencias** (persona × concepto, tolerancia de 0 centavos, cada
   diferencia clasificada como error de Humetría, error de NOI o interpretación). Se construye antes del motor.
7. **Motor, un concepto por PR, cada uno contra sus examples firmados:**
   1. sueldo ordinario;
   2. ISR del art. 96 quincenal y subsidio;
   3. cuotas obreras;
   4. horas extra con su exento;
   5. INFONAVIT, FONACOT y pensión;
   6. aguinaldo;
   7. finiquito y liquidación;
   8. PTU;
   9. ajuste anual.

   Después de cada uno se reproduce el historial del piloto.
8. **XML de CFDI con validación XSD sin conexión, luego timbrado solo en sandbox.**
9. **Layout de BBVA**, en cuanto el piloto entregue un archivo real de Net Cash.
10. **Corrida en paralelo en vivo; corte a timbrado en producción tras 2 periodos limpios.**
11. **Semanal, catorcenal, mensual, asimilados, comisiones, destajo y varias razones sociales.** El código existe desde v1;
    cada pieza se enciende con sus examples y su caso. SUA entra cuando haya una instalación real del piloto.

Los criterios firmados (`docs/normas/nomina/criterios.md`) avanzan en paralelo a los pasos 2-6. *(readiness, zoom-out)*

Sobre la regla de CLAUDE.md "un PR = el trabajo completo": con 10+ pasos, conviene acordar desde ahora que cada paso es un
trabajo propio. *(design)*

### 4. La contradicción central: "completa para todo cliente" contra "demostrable al centavo"

**El problema.** "Nada se corta de v1" más "Humetría responde por contrato" significa vender conceptos que nadie ha
demostrado. El piloto (quincenal, régimen 02, BBVA) no ejerce en una corrida de 2-3 periodos ninguno de estos:

- aguinaldo, PTU, ajuste anual, liquidación;
- asimilados;
- las otras periodicidades;
- varias razones sociales.

Cubrirlos en vivo tomaría unos 12 meses.

**La resolución, sin recortar alcance:**

1. **Compuerta por capacidad, no por versión.**
   - El motor trae todos los conceptos desde v1.
   - Cada concepto (y cada periodicidad o régimen) se enciende por empresa solo cuando tiene:
     - su sección de criterios firmada;
     - sus examples al centavo pasando;
     - al menos un caso real reproducido.
   - El código queda completo y la responsabilidad sigue a la evidencia.
   - `CompanyModules` enciende el módulo entero; las compuertas finas viven en la configuración de Payroll.
2. **Captura asistida mientras no hay certificación.** Para un concepto sin certificar, el contador captura el importe con su
   gravado y exento. El motor aplica igual el ISR, el XML y el layout. La nómina queda operativamente completa desde el primer
   día, y el contrato dice que esas líneas son responsabilidad del contador.
3. **El historial del piloto como oráculo.**
   - Los CFDI de nómina que el piloto ya timbró (descarga masiva del SAT) traen gravado, exento, ISR, subsidio y neto por
     persona y concepto, todos aceptados por el SAT.
   - Con los reportes de incidencias y acumulados de NOI se reproducen: el aguinaldo y el ajuste anual de dic-2025, la PTU de
     may-2026 y cada finiquito o liquidación desde 2025.
   - El aguinaldo de dic-2026 llega antes de que el motor esté listo; en enero ya es historia y se reproduce.
   - Cada diferencia se explica, no se copia: NOI también se equivoca.
4. **Invariantes que cubren lo genérico.** Pruebas por propiedades en todas las periodicidades y regímenes:
   - neto = percepciones − deducciones + otros pagos;
   - gravado + exento = importe;
   - el ISR no baja cuando el ingreso gravable sube;
   - el subsidio vale 0 arriba de su tope;
   - recalcular el mismo `PeriodInput` da lo mismo.

   A eso se suma mutación al 95 % y un segundo tenant sintético (semanal, asimilados, dos RFC, dos registros) armado con los
   examples del contador. Los conceptos son un enum cerrado en el código: no hay lenguaje de fórmulas para el usuario, que es
   donde se pudren los motores genéricos.

Lo invariante demuestra consistencia. Solo los examples firmados y el historial demuestran la lectura de la ley.
*(inventive, zoom-out)*

**Contradicciones menores, ya resueltas arriba:**

- "Nunca tocar dinero" contra "el cliente espera el pago hecho": el layout cuadra contra el neto timbrado por CLABE, y el
  archivo de rechazos del banco se importa como pago pendiente.
- "Datos vivos" contra "periodo inmutable": `PeriodInput` más líneas de ajuste.

### 5. Estructura de `docs/normas/nomina/`

`tests/Feature/Assistant/RegulationSearchToolTest.php` exige que cada `docs/normas/*/criterios.md` esté en
`config('humi.regulations')` y dé más de 3 fragmentos. `app/Modules/Assistant/Support/RegulationIndex.php` solo corta por
encabezados `### C-NN.`, `**C-NN.**` o `## N`. De ahí sale esta estructura:

- **Un solo `criterios.md`** con partes por letra, como vacaciones:
  - A. Parámetros y vigencias (cita compensation §1-2, no copia).
  - B. Periodos, días pagados, séptimo día, faltas e incapacidades.
  - C. Percepciones y exenciones.
  - D. ISR, subsidio y asimilados.
  - E. SBC variable y cuotas obreras.
  - F. Deducciones de terceros con su prelación.
  - G. Aguinaldo y PTU.
  - H. Finiquito y liquidación (LFT 48/50/162, LISR 95).
  - I. Ajuste anual.
  - J. Prestaciones superiores (la ley es el piso, como C-13).
  - K. Mapeo a catálogos del CFDI.

  Cada parte lleva el id de su compuerta.
- **`ejemplos.md` aparte**, sin indexar (las tablas de números son ruido para Humi).
  - Cada ejemplo se titula `### E-ISR-2026-01. …` y lleva campos fijos: criterios, ejercicio y tablas, periodicidad,
    entradas, pasos con su regla de redondeo, resultado por línea (gravado, exento, importe), fuente, y firma (contador,
    cédula, fecha, versión).
  - Un ejemplo firmado nunca se edita. El año siguiente tiene ids nuevos.
- **Una prueba guardiana**: todo id `E-` aparece en algún test.

*(structural)*

---

## Goals vs. Non-Goals

**Goals**

- Calcular y timbrar la nómina mexicana completa, con todos los conceptos del alcance en el código de v1.
- Cada concepto encendido está demostrado al centavo: examples firmados, al menos un caso real reproducido y XSD.
- Varias razones sociales y registros patronales por empresa, sin cambiar el aislamiento por tenant.
- Que cualquier periodo pasado se pueda recalcular igual a partir de su `PeriodInput` y sus tablas.
- Entregar valor antes del motor: DISPMAG, prenómina para NOI y datos fiscales completos.
- Que Humi sepa el estado de la nómina (conteos y estados, nunca importes por persona).

**Non-Goals**

- Guardar la e.firma o el CSD, custodiar fondos o dispersar pagos.
- Un lenguaje de fórmulas configurable por el usuario.
- Encender un concepto sin evidencia porque "ya está programado".
- Timbrar en producción mientras NOI sigue timbrando.
- Cambiar el aislamiento de Tenancy o meter el RFC del empleador en el tenant.
- Presentar declaraciones ante el SAT, el IMSS o el INFONAVIT. Las presenta el patrón con los archivos de Humetría.

---

## Alternatives Weighed

| Alternativa | A favor | En contra | Veredicto |
| --- | --- | --- | --- |
| Solo exportar la prenómina a NOI/CONTPAQi | Barata, sin responsabilidad de cálculo | No centraliza como Runa | Paso obligatorio (5) y salida de emergencia, no destino |
| API de cálculo de terceros | Pasa la responsabilidad del cálculo | La investigación no encontró ninguna para México | Una búsqueda de un día; si no hay, se construye |
| `phpcfdi/cfdiutils` (+ timbrado) contra DOM a mano | Armado y validación XSD mantenidos | Dependencia nueva (requiere aprobación) | Recomendado; hoy no hay librería XML en `composer.json` (`brick/math` sí) |
| Razón social en Tenancy | Un solo lugar para "la empresa" | Toca todos los módulos y NOM-035 | Rechazada: `Employer` en Payroll |
| Razón social = otro tenant | Cero cambios de modelo | Parte a la gente y a RH en dos paneles | Rechazada |
| Asimilados como `Employee` | Reusa Organization | Contaminan NOM-035, asientos y asistencia | Rechazada: `Employment` régimen 09 con bandera |
| Cierre ligado a `WeekStatus` | Reusa la confirmación | Las semanas se reabren 35 días después y la quincena corta semanas | Rechazada: Payroll cierra su periodo |
| Todo encendido en v1 | Mensaje comercial simple | Responsabilidad sin evidencia | Rechazada: código completo, compuerta por evidencia |
| Corrida en paralelo de 12 meses | Evidencia en vivo de todo | Demasiado lenta | Sustituida por reproducir el historial y correr la PTU de 2027 en sombra |

---

## Key Decisions & Staging for Next Steps

**Lo que ya se puede hacer (sin esperar al motor):**

- Firmar el contrato de encargo de datos con el piloto.
- Pedirle al piloto:
  - la descarga masiva de los XML de nómina 2025-2026;
  - los acumulados y reportes de NOI del aguinaldo y ajuste anual 2025, de la PTU 2026 y de las bajas;
  - un archivo real de BBVA Net Cash;
  - la reserva de los resultados del aguinaldo y ajuste anual de dic-2026.
- Contratar al contador y cerrar lo que significa su firma.
- Abrir la cuenta sandbox del proveedor de timbrado.

**Costos que siguen después:**

- La guardia del día de pago: 24 fechas duras al año por cliente quincenal, con un solo dueño. NOI debe seguir con licencia el
  primer año, y la prenómina es la salida.
- Las tablas y reformas de cada año. La semana de 40 horas cambia el motor, no solo las tablas.
- Cancelaciones, sustituciones y CSD vencidos.
- Retener los XML 5 años.
- El timbrado del piloto gratis: unos $7-8 mil MXN al año.
- Un tope contractual y un seguro de responsabilidad cotizados antes del corte.

### Decisiones de Victor

El 2026-11-28 Victor aceptó las 15 decisiones: la 1 con su propia redacción y de la 2 a la 15 tal como dice cada recomendación.
Cada «Recomendación» de abajo es ya una decisión tomada.

1. **Decidido por Victor (2026-11-28): todo programado, se enciende al certificar.**
   - Todo concepto existe en el código desde v1. Se enciende por empresa solo con sus examples firmados y un caso real.
   - Mientras no lo esté, el contador captura el importe.
2. **¿Dónde vive el empleador?** Recomendación: `Employer`, `EmployerRegistration` y `Employment` en Payroll; Tenancy no se toca.
   La prima de riesgo pasa de `WorkRiskPremium` (por empresa) al registro patronal.
3. **¿Asimilados como `Employee`?** Recomendación: no. Van como `Employment` régimen 09, con la bandera `isLaborRelation` en el
   contrato de Organization, y lo confirma el abogado.
4. **¿Cómo comparte Compensation lo fiscal?**
   - Recomendación: un contrato `FiscalTables` con Data readonly y tablas versionadas e inmutables, más `Money` y `Rate` en el
     kernel compartido.
   - Va en su propio PR, antes de todo.
5. **¿Quién cierra el periodo?** Recomendación: Payroll, con `PeriodInput` congelado. Las correcciones tardías entran como ajuste
   en el periodo siguiente, y Attendance emite un evento al reabrir.
6. **¿Se usa el historial timbrado del piloto como oráculo?** Recomendación: sí, como fase 7a antes de la corrida en vivo. Es la
   única forma de demostrar PTU, aguinaldo, ajuste anual y finiquitos en semanas y no en un año.
7. **¿Timbrado en producción durante el paralelo?** Recomendación: no. Solo sandbox, con una bandera por empleador, y el corte
   tras 2 periodos limpios con un plan de cancelación escrito.
8. **¿Qué firma el contador y qué significa su firma?**
   - Recomendación: firma cada example por versión y año.
   - Debe ser independiente de quien hoy opera NOI: si no, juzga las diferencias contra su propio sistema.
   - Firma también las reglas de redondeo por concepto (ISR por línea o por total, precisión del salario diario, cuotas por
     ramo).
9. **¿Librería CFDI nueva?** Recomendación: aprobar `phpcfdi/cfdiutils` para el armado y la validación XSD. Los XSD del SAT
   quedan en fixtures con su fecha de descarga, y la matriz de errores se prueba a mano.
10. **¿Cifrado de RFC, CURP y NSS con índice ciego (HMAC)?** Recomendación: sí. Sin él no hay `unique` ni forma de casar un
    rechazo del IMSS o del SAT con su persona.
11. **¿Fuente única de prestaciones superiores?**
    - Recomendación: promover `Compensation/Models/Benefit.php` y `ContractTerm.php` a la configuración real, detrás de un
      contrato. Leave expone la prima vacacional por persona.
    - No se crea una tercera configuración.
12. **¿Un PR por paso?** Recomendación: sí. Cada paso de §3 es un trabajo propio con su PR, como excepción acordada a "un PR = el
    trabajo completo".
13. **¿La investigación se reescribe o se congela?** Recomendación: se congela como evidencia, con el veredicto viejo movido a un
    apéndice. Encima va una nota de decisión con glosario, alcance completo, un RACI (Humetría, cliente, contador, proveedor,
    SAT/IMSS) y la lista de criterios existentes que cambian.
14. **¿SUA en v1?** Recomendación: en el código sí, pero se enciende cuando haya una instalación real de SUA del piloto. Su
    layout no está publicado (§5.1).
15. **¿Las cuentas de sindicato habilitan Payroll?** Recomendación: no.
