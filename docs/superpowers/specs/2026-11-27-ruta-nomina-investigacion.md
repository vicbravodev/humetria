# Ruta de Asistencia y Vacaciones hacia la nómina: investigación

Fecha: 27 de noviembre de 2026 · Estado: **evaluación para decidir**; no hay código. · Autor: investigación con fuentes primarias
donde se pudo.

**Cómo leer las marcas.** Cada afirmación lleva una:

- **[V]** se leyó en la fuente primaria (ley en diputados.gob.mx, DOF/SIDOF, XSD del SAT, PDF del IMSS, documentación oficial del proveedor);
- **[S]** viene de una fuente secundaria (despacho, revista fiscal, documentación de otro proveedor);
- **[NV]** no se pudo verificar.

Lo que el repositorio ya resuelve con fuentes oficiales se cita al repositorio y no se vuelve a investigar:
[`docs/normas/jornada/criterios.md`](../../normas/jornada/criterios.md) (v0.5, aprobado) y
[`docs/normas/compensation/criterios.md`](../../normas/compensation/criterios.md). Si este documento los contradice, ganan ellos.

---

## Veredicto

**Humetría debe llegar hasta la prenómina y los archivos que no requieren calcular la nómina, y no hacer la nómina completa por ahora.**

1. **Primero (fase 1):** exportar la prenómina del periodo hacia CONTPAQi Nóminas y Aspel NOI, más un CSV/XLSX genérico.
   Asistencia ya calcula lo difícil: horas extra dobles y triples con los topes del año, descanso trabajado y retardos.
   Esa es la parte que la empresa hoy captura a mano.
2. **Después (fase 2):** generar el archivo DISPMAG de movimientos afiliatorios del IMSS (altas, bajas y cambios de salario)
   con los datos de Organización y el SBC que Compensación ya calcula. La empresa lo sube a IDSE con su propia e.firma.
3. **No construir** el timbrado ni la dispersión sueltos. Las dos cosas necesitan el resultado de la nómina: gravado y
   exento, ISR, cuotas obreras, subsidio y neto a pagar. Si Humetría se detiene en la prenómina, el NOI o CONTPAQi de la
   empresa ya timbra y genera los archivos del banco.
4. **Nómina completa (rama B): no ahora.** Es otro producto, de tamaño XL, que hay que mantener cada año y con
   responsabilidad fiscal por cada error. Compite contra Runa, Worky, BUK, CONTPAQi y NOI. Se reconsidera solo con las
   señales de la sección 9.
5. **Las credenciales nunca se custodian.** Desde julio de 2026 el IMSS exige la **e.firma del SAT** para IDSE y eliminó
   el NPIE. Enviar por la empresa obligaría a guardar su e.firma, que es mucho peor que un CSD. Si algún día se timbra,
   el CSD lo guarda el PAC, no Humetría.

### Recomendación por fases

Tamaños: **S** ≈ 1 semana · **M** 2 a 4 semanas · **L** 1 a 3 meses · **XL** más de 3 meses y mantenimiento anual permanente.

| Fase | Qué entrega | Rama | Tamaño | Requisito previo |
|---|---|---|---|---|
| **0. Datos y periodos** | Periodos de pago (periodicidad, ejercicio, número), código de nómina por persona, incapacidades IMSS en Vacaciones y permisos, cierre de periodo | A | **M** | Decisiones 1 a 4 |
| **1. Prenómina** | Exportar las incidencias del periodo: CSV/XLSX genérico, perfil CONTPAQi (TXT «reloj checador» o hoja DyH) y perfiles NOI (faltas, horas extra, movimientos). Claves configurables por empresa | A | **M** | Archivos de ejemplo reales de NOI 11 y CONTPAQi (sección 1.4) |
| **2. Movimientos IMSS (DISPMAG)** | TXT de 168 posiciones para altas, bajas y modificaciones de salario, con aviso del plazo de 5 días hábiles | A | **S–M** | NSS, CURP y registro patronal por centro (fase 0 ampliada) |
| 3. Archivos SUA | Importación de asegurados, movimientos e incapacidades al SUA | A | M | **Bloqueada**: el layout no está publicado (sección 5.1) |
| B. Nómina completa | Motor de cálculo por periodo, ISR, subsidio, IMSS obrero, INFONAVIT, aguinaldo, PTU, finiquito, CFDI timbrado vía PAC y layouts bancarios | B | **XL** | Decisión de producto (sección 9) |

### Las conclusiones de partida, revisadas

| Conclusión anterior (sin verificar) | Resultado |
|---|---|
| La dispersión usa el banco de la empresa con layouts que se suben a su banca en línea | **Confirmada** [V/S]. Solo Banorte publica su layout; BBVA y Santander no lo publican. NOI genera los archivos por banco [V] |
| La prenómina (incidencias hacia NOI o CONTPAQi) es el primer paso natural | **Confirmada** [V]. Ambos tienen importación oficial de incidencias. Las columnas exactas solo vienen en las plantillas que instala cada producto [NV] |
| El timbrado va por un PAC autorizado con el CSD de la empresa | **Confirmada** [V]. Lo recomendable es que el PAC guarde y use el CSD (modelo «emisión»), no Humetría |
| El SUA importa archivos de texto | **Parcial** [V/NV]. El SUA tiene una pestaña «Importar Datos» [V], pero el layout campo por campo no está publicado en abierto [NV] |
| IDSE no tiene API pública | **Confirmada** [V], hasta donde se buscó. Recibe captura o archivo DISPMAG. **Nuevo:** desde el acuerdo publicado en el DOF el 16-07-2026 solo acepta la e.firma del SAT [V boletín IMSS; S fecha del DOF] |

---

## 1. Formatos de importación de la prenómina

### 1.1 Aspel NOI (Siigo), versiones 10 y 11

- **Mecanismo [V].** Tiene tres asistentes de importación separados y cada uno acepta Excel, TXT o XML:
  - *Movimientos a la nómina* (percepciones y deducciones);
  - *Faltas*;
  - *Horas extra*.
- **Columnas [V].** Se asocian por orden o arrastrando cada una a su campo, y se puede indicar que la primera fila trae los
  encabezados. El modo es «Agregar» o «Actualizar».
- **Plantillas [V].** Se instalan con el producto en `…\Aspel\Sistemas Aspel\NOI11.00\Ejemplos` (`MovimientosNomina`,
  «Horas Extra»).
- **Campos que nombra la ayuda [V], lista incompleta:**
  - movimientos: clave del trabajador, tipo de aplicación, fechas de inicio y fin, monto límite «entre otros»;
  - horas extra: clave del trabajador, semana, días por semana, horas por día.
- **Claves.**
  - El movimiento se identifica con la clave del trabajador más la clave de percepción o deducción de la empresa [S].
  - Las faltas tienen **19 tipos fijos**: se cambia la descripción pero no se agregan tipos. Los tipos 17 a 19 son
    incapacidades por riesgo de trabajo, con porcentaje IMSS [V]. Los códigos de los tipos 1 a 16 no están publicados [NV].
- **Dobles y triples.** NOI las clasifica solo, según la LFT [V, ficha técnica]. Por eso es probable que NOI espere horas
  y no dos conceptos separados [NV, inferencia]. Hay que cuidarlo para que NOI no recalcule distinto de Humetría con la
  reforma de 2026 (sección 3).
- **Asistencia propia.** Aspel tiene «NOI Asistente», una app que sincroniza faltas, vacaciones e incapacidades [V].
  Es competencia directa de Asistencia en clientes de NOI.
- **API pública: no hay** [V, búsqueda sin resultados].

### 1.2 CONTPAQi Nóminas

- **Vía 1, hoja de Excel de prenómina [S].**
  - Es un complemento de Excel conectado a la base de la empresa. En la hoja se eligen el tipo de periodo, el ejercicio,
    el número de periodo y los conceptos.
  - Cada concepto lleva «valor» (días u horas) e «importe».
  - Se exporta, y luego en el sistema se hace «Actualizar» y «Calcular nómina».
  - La hoja necesita la base de datos, así que **Humetría no puede generarla**. Solo puede dar datos para pegar.
- **Vía 2, TXT del «reloj checador» [V].**
  - Se carga en Interfaz › Reloj checador: un archivo ASCII configurado con un CFG, que deja bitácora.
  - Cada renglón lleva código de empleado, incidencia, cantidad y fecha. El ejemplo oficial trae falta injustificada,
    retardo en minutos, horas extra, incapacidad por enfermedad general y permisos con y sin goce.
  - Desde la versión 13.0.1 hay CFG de incidencias por periodo (`MovimientosDYHPorPeriodo`).
  - **Esta vía está hecha para un sistema de asistencia.**
- **Claves.** Las incidencias se identifican por abreviatura y cada empresa configura las suyas. Sesame HR, que exporta a
  CONTPAQi, usa este mapeo [S]:
  - FINJ = falta injustificada;
  - HE2 = horas extra;
  - RET = retardo;
  - DT = festivo trabajado.

  No hay lista oficial publicada [NV]. Un tercero (ODAI Time) propone estas columnas [S, no oficial]:
  `CodigoEmpleado, Fecha (dd/mm/aaaa), Abreviatura, Unidades, Notas, TipoPeriodo, Ejercicio, NumeroPeriodo`.
- **API o SDK de Nóminas: no encontrado** [V, búsqueda]. El SDK conocido es el de Comercial. Algunos relojes escriben
  directo en la base SQL de la empresa [S, sin verificar]; **Humetría no debe hacerlo** porque exige credenciales de la base
  del cliente.

### 1.3 Otros sistemas

| Sistema | Cómo recibe incidencias | Fuente |
|---|---|---|
| Worky | API REST (OpenAPI 3.1, OAuth2). Documenta leer y aprobar incidencias; no se vio un endpoint para crearlas | [V] |
| BUK México | Dice tener API REST; un directorio no oficial lista endpoints de asistencia y horas extra | [S] |
| Runa | Carga masiva de incidencias desde otro sistema, sin layout público; integración con relojes Suprema | [S] |
| Tress (Grupo Tress) | Terminales propias; sin layout ni API públicos | [NV] |
| Nomilinea, Nominax | Sin hallazgos | [NV] |

No hay un estudio independiente de participación de mercado [V, búsqueda]. Las fuentes comerciales mencionan a Runa,
CONTPAQi, Aspel NOI y Nomilinea como lo más usado en PyMEs [S].

### 1.4 Recomendación de formato

**Un solo modelo interno de «incidencia del periodo», con perfiles de salida.** El orden de construcción:

1. **CSV/XLSX genérico con encabezados.** Sirve para cualquier sistema y para el contador.
2. **CONTPAQi, TXT del reloj checador.** La vía oficial corresponde casi uno a uno con lo que Asistencia ya produce
   (empleado, fecha, incidencia, unidades).
3. **NOI, tres archivos:** faltas, horas extra y movimientos. Su asociación manual de columnas tolera encabezados propios.

**Ninguna clave va fija en el código**: cada empresa mapea sus abreviaturas o claves de concepto y su código de empleado.

**Bloqueo antes de construir:** conseguir de un cliente o de una instalación de prueba las plantillas reales de la
carpeta `Ejemplos` de NOI 11 y el CFG de incidencias de CONTPAQi. Sin ellas, cualquier especificación de columnas es una
suposición. La decisión entre CONTPAQi y NOI se valida preguntando a los primeros clientes qué nómina usan.

---

## 2. Datos que faltan, por fase

**Ya existe en `Organization.Employee`:**

- número de empleado (`employee_number`), nombre, correo, celular y género;
- área, centro de trabajo y puesto;
- nivel (`job_grade_id`) y jefe (`manager_id`);
- grupo de personal (`staff_group`), que sirve como «Sindicalizado»;
- fechas de alta y antigüedad (`hired_on`, `seniority_on`), de baja (`terminated_on`) y su motivo (`deactivation_reason`).

**Ya existe en Compensación:** salario por nivel y por persona, el factor de integración del SBC (`IntegrationFactor`), la
prima de riesgo de trabajo (`WorkRiskPremium`) y los parámetros fiscales con vigencia (`FiscalParameter`).

**Ya existe en Vacaciones y permisos:** saldos, días tomados, tipos con o sin goce, festivos y finiquito de vacaciones
(`LeaveTermination`).

| Dato | F0/F1 Prenómina | F2 DISPMAG | B Nómina y CFDI | Nota |
|---|---|---|---|---|
| **Periodo de pago** (periodicidad, ejercicio, número, fechas) | **Sí** | — | Sí | Hoy Asistencia solo tiene semanas. Es un hueco real de modelo. c_PeriodicidadPago: 01 a 10 y 99 [V códigos] |
| Código de la persona en la nómina | **Sí** | Sí («clave del trabajador», pos. 139–148) | Sí (`NumEmpleado`) | `employee_number` puede servir si coincide con el del sistema de nómina |
| Mapeo de claves de incidencias y conceptos por empresa | **Sí** | — | Sí (Clave + TipoPercepcion) | Configurable; nunca fijo |
| **Incapacidad IMSS** (tipo, folio, días, ramo) | **Sí** | — | Sí (nodo Incapacidades) | No existe en Vacaciones y permisos. c_TipoIncapacidad 01 a 04 [V]. **Dato de salud**: sensible |
| **NSS** (11 dígitos) | — | **Sí** | Sí (obligatorio con RegistroPatronal) | Nuevo |
| **CURP** (18) | — | **Sí** | **Sí** (obligatorio en Receptor) | Nuevo |
| **Registro patronal** por centro de trabajo | — | **Sí** | Sí | Nuevo, en Tenancy (centro de trabajo) |
| SBC vigente y su fecha | — | **Sí** | Sí (`SalarioBaseCotApor`) | Compensación ya lo calcula; falta guardarlo por persona con fecha |
| Tipo de trabajador, tipo de salario, semana o jornada reducida, UMF | — | **Sí** (solo altas) | — | Nuevos; claves del layout IMSS |
| Causa de baja IMSS (1–9, A) | — | **Sí** | — | Mapear desde `deactivation_reason` |
| **RFC** y CP del domicilio fiscal | — | — | **Sí** | Nuevo; régimen fiscal del receptor 605 |
| SDI | — | — | Sí | Igual al SBC sin tope; se deriva |
| TipoContrato (01–10, 99), TipoRegimen (02–13, 99), TipoJornada (01–08, 99), RiesgoPuesto (1–5, 99), ClaveEntFed | — | — | **Sí** | Códigos [V] en `catNomina.xsd`. Descripciones de memoria [S]: contrato 01 indeterminado, 03 determinado; régimen 02 sueldos, 09 asimilados por honorarios; jornada 01 diurna, 02 nocturna, 03 mixta |
| Banco (c_Banco, 107 claves) y **CLABE** | — | — | Sí (opcional en XSD) | Solo si Humetría genera el layout bancario |
| Crédito INFONAVIT (número, tipo y valor del descuento) | — | — | **Sí** | Nuevo; sale del aviso de retención |

### 2.1 Privacidad (LFPDPPP de 2025) y reglas del repositorio

**Qué dice la ley.** Es la ley publicada en el DOF el 20-03-2025, con última reforma del 14-11-2025 [V]:

- **Consentimiento.**
  - Los datos financieros o patrimoniales «requerirán el consentimiento expreso» (art. 7) [V]. La CLABE y el salario caben
    ahí, aunque la ley no los define (interpretación).
  - Hay excepción cuando lo exige una ley (art. 9-I) o para «cumplir obligaciones derivadas de una relación jurídica»
    (art. 9-IV) [V]. **La relación laboral cubre a la empresa empleadora**, que es la responsable.
  - Sigue debiendo su aviso de privacidad (art. 15) y medidas de seguridad (art. 18).
  - Una vulneración se informa «de forma inmediata» (art. 19) [V].
- **Las incapacidades son datos de salud** y por eso **sensibles** (arts. 2-VI y 8) [V]. Necesitan el mayor resguardo y
  acceso solo para los roles autorizados, igual que la Guía I.
- **Humetría es encargada** (art. 2-XII) [V]. Recibir los datos de la empresa no es una transferencia (art. 2-XX). La ley
  nueva no regula la «remisión»; las reglas estaban en el Reglamento de 2011 y no se verificó si sigue vigente [NV].
  **Hace falta un contrato de encargo con cada cliente** (finalidad, seguridad, confidencialidad, borrado al terminar).
- **Autoridad:** la Secretaría Anticorrupción y Buen Gobierno (art. 2-XV) [V].

**Qué cambia en el repositorio.** Todo esto aplica en cuanto se guarde RFC, CURP, NSS o CLABE, y entra en el mismo PR que
los guarde:

- Las columnas van **cifradas en reposo** (cast `encrypted`) y nunca se buscan en claro.
- Las llaves nuevas van a `RedactSensitiveData`, cada una con su test. Nunca van a logs, a la bitácora ni a PostHog.
- En la grabación de sesión van enmascaradas (`recording-mask.ts`), y las pantallas de incapacidades van en `UNRECORDED`.
- Humi solo recibe conteos y estados, como exige `CLAUDE.md`. Cuenta, por ejemplo, «4 personas sin NSS», pero nunca el NSS.
- Ninguno de estos datos tiene llave hacia las tablas de respuestas anónimas. El invariante no cambia.
- El portal de la persona puede mostrarle **sus propios** datos para que los corrija, lo que también ayuda a que estén
  completos.

---

## 3. Incidencias desde Asistencia: criterios de la LFT

**Lo que ya está aprobado.** Las horas extra dobles y triples, los topes por año, el descanso semanal y la prima dominical
están en [`jornada/criterios.md`](../../normas/jornada/criterios.md) §2.1–2.9, con la reforma del DOF 01-05-2026. En
resumen:

- art. 66: doble hasta el tope del año, 9 h en 2026 y 2027;
- art. 68: triple lo que lo rebase, hasta 4 h;
- art. 69: un día de descanso por cada seis de trabajo;
- art. 71: prima dominical «de un veinticinco por ciento, por lo menos».

**La reforma derogó el párrafo segundo del art. 67**, que era la regla antigua de las dobles [V]. Asistencia ya calcula
todo esto. Lo nuevo que pide la nómina es lo siguiente:

| Incidencia | Regla | Cómo sale en la prenómina y en el CFDI |
|---|---|---|
| Horas extra dobles / triples | Arts. 66 y 68 (criterios 2.3, 2.4, 2.8, 2.9) | Horas por semana, separadas en dobles y triples. CFDI: percepción 019 con nodo HorasExtra, `TipoHoras` 01 dobles, 02 triples [V códigos; S descripción] |
| Exención de ISR de horas extra | LISR art. 93-I: exento el 50 % hasta 5 veces el salario mínimo por semana (hoy se lee UMA) [V texto; S lectura UMA] | Solo en la rama B. En la prenómina lo calcula el sistema de la empresa |
| Trabajo en día de descanso | Art. 73: además del salario del descanso, «un salario doble» [V] | Días trabajados en descanso. CFDI Rev. E: percepción **054** nueva [S, KPMG] |
| Trabajo en descanso obligatorio | Art. 74 (lista de días) y art. 75: «un salario doble» además del del día [V] | Días festivos trabajados. CFDI Rev. E: percepción **055** nueva [S]. Los festivos ya existen en Vacaciones y permisos |
| Prima dominical | Art. 71: al menos 25 % [V] | Domingos trabajados. CFDI: percepción 020 [S] |
| Falta | No se paga el día no trabajado (principio general; no hay artículo expreso) [S]. Art. 47-X: rescisión por «más de tres faltas de asistencia en un período de treinta días» sin permiso [V] | Días de falta injustificada. Humetría puede avisar al llegar a 4 en 30 días, solo como aviso: rescindir es decisión de la empresa |
| Retardo | La LFT no regula descuentos; queda en el reglamento interior (art. 423) [S] | Hoy Humetría **solo muestra** el retardo (criterios de jornada). Se exporta como conteo y minutos; descontarlo es decisión de cada empresa |
| Vacaciones | Arts. 76 y 80 (prima de al menos 25 %); tabla en `compensation/criterios.md` §4 | Días tomados en el periodo. La prima vacacional la calcula el sistema de nómina; se exportan los días |
| Permiso con o sin goce | Política de la empresa | El tipo ya trae `paid`: con goce no genera incidencia; sin goce sale como día no pagado |
| Incapacidad IMSS | Las paga el IMSS desde el 4.º día en enfermedad general [NV, LSS art. 96, no leído] | Tipo, días y folio. **No existe hoy** |

**Pendiente con efecto en la nómina.** El criterio 2.9 sobre turnos nocturno y mixto sigue «pendiente de revisión del
usuario». Si se exportan horas extra a la nómina, esa lectura se vuelve dinero pagado: hay que cerrarla antes de la fase 1
(decisión 5).

**Reforma INFONAVIT** (DOF 21-02-2025) [S]: los descuentos de crédito **ya no se suspenden** por faltas ni incapacidades.
Afecta solo a la rama B.

---

## 4. Timbrado: CFDI 4.0 con Complemento de Nómina 1.2

**Solo tiene sentido dentro de la rama B**, porque el CFDI lleva el resultado de la nómina.

### 4.1 Qué exige

**Comprobante [S].** `TipoDeComprobante="N"`; receptor con `RegimenFiscalReceptor` 605, `UsoCFDI` CN01 y el CP de su
domicilio fiscal.

**Complemento `nomina12.xsd` [V].**

- **Raíz.** Son obligatorios la versión, `TipoNomina` (O ordinaria, E extraordinaria), `FechaPago`, `FechaInicialPago`,
  `FechaFinalPago` y `NumDiasPagados`.
- **Receptor.**
  - Obligatorios: `Curp`, `TipoContrato`, `TipoRegimen`, `NumEmpleado`, `PeriodicidadPago` y `ClaveEntFed`.
  - Opcionales en el XSD: NSS, `FechaInicioRelLaboral`, `Antigüedad`, `Sindicalizado`, `TipoJornada`, `Departamento`,
    `Puesto`, `RiesgoPuesto`, `Banco`, `CuentaBancaria`, `SalarioBaseCotApor` y `SalarioDiarioIntegrado`.
  - Con `RegistroPatronal`, la matriz de errores (regla NOM164) los vuelve obligatorios [S; vigencia en la Rev. E sin confirmar].
- **Nodos.**
  - Percepciones, con gravado y exento por cada una; HorasExtra va dentro de la percepción.
  - Deducciones.
  - OtrosPagos, con `SubsidioAlEmpleo` y `SubsidioCausado`.
  - Incapacidades.
- **Catálogos [V códigos, `catNomina.xsd` modificado el 02-12-2025]:**
  - c_TipoPercepcion: 49 claves, incluidas 054 a 057;
  - c_TipoDeduccion: 001 a 115;
  - c_TipoOtroPago: 001 a 009 y 999;
  - c_TipoHoras: 01 a 03;
  - c_TipoIncapacidad: 01 a 04;
  - c_TipoJornada, c_TipoContrato, c_TipoRegimen, c_PeriodicidadPago, c_RiesgoPuesto y c_Banco.
- **Revisión E**, en vigor desde el 01-01-2026 [S, KPMG; V, Solución Factible]:
  - el tope de validación de `SubsidioCausado` pasa a 628;
  - una percepción no puede ir en cero en gravado y exento a la vez;
  - percepciones nuevas 054 y 055;
  - deducciones nuevas 108 a 111;
  - la Guía del 29-12-2025 reordena OtrosPagos [S].
- **No confundir dos cifras distintas:**
  - el tope de validación de 628 del SAT [S];
  - el subsidio para el empleo de 2026, que fija el **decreto del 30-12-2025**: 15.02 % de la UMA mensual (≈ $535.65) para
    ingresos de hasta $11,492.66 al mes, con 15.59 % en enero [V, SIDOF 5777649].

### 4.2 Quién sella

El CFDI lo sella el **CSD del patrón** (.cer, .key y contraseña) y luego lo certifica un PAC. Hay tres modelos:

| Modelo | Quién guarda el CSD | Riesgo para Humetría |
|---|---|---|
| (a) Humetría sella y manda el XML ya sellado a «solo timbrado» | **Humetría** | Alto. Con el CSD se puede facturar cualquier ingreso a nombre de la empresa. Una fuga equivale a facturación fraudulenta, y la empresa responde ante el SAT. No se encontró regla del SAT que lo prohíba [NV] |
| (b) El PAC guarda el CSD y sella («emisión») | **PAC** | Bajo. Humetría guarda solo una llave de API por empresa u organización. La empresa sube su CSD una vez (por la API del PAC, de paso, sin guardarlo) |
| (c) La empresa sube su CSD en el portal del PAC | PAC | Mínimo, pero agrega un paso manual: es fricción |

**Recomendación: (b).** Humetría no necesita ser PAC; Facturapi y Facturama operan sobre un PAC autorizado [V/S]. Conviene
un contrato con la empresa (mandato de emisión) y vigilar la vigencia del CSD de cada empresa: el SAT puede restringirlo
(CFF art. 17-H Bis) y el timbrado falla [S].

### 4.3 Proveedores

| Proveedor | ¿PAC? | API | Sandbox | Nómina 1.2 | Quién sella | Varias empresas | Precio público |
|---|---|---|---|---|---|---|---|
| **Facturapi** | No; usa un PAC autorizado [V] | REST | Sí, llaves `sk_test` [V] | Sí, con guía [V] | Facturapi, con el CSD por organización [V] | Organizaciones por API, varios RFC sin costo por RFC [V] | **$299/mes + $0.60 por timbre**, con IVA [V] |
| **SW Sapien** | Sí | REST + SDK [V] | Sí, con CSD de prueba [V] | Probable [NV] | Humetría («Timbrado») o SW («Emisión Timbrado») [V] | Alta de usuarios por API [S] | No público [NV] |
| **Finkok** | Sí | SOAP (`stamp`, `sign_stamp`, registro de clientes) [S] | Sí [S] | Sí [V] | Humetría, o Finkok vía `sign_stamp` [S] | Subdistribuidor [S] | No público; OnDemand desde 500 timbres al mes [V] |
| **Facturama** | Se describe como no PAC [S] | REST, Multiemisor [S] | Sí [S] | Sí [S] | Facturama, con el CSD por RFC [S] | Multiemisor [S] | ≈ $1,650/año + ≈ $0.40–0.50 por folio [S, fragmento] |
| **Solución Factible** | Sí | SOAP [V] | Sí [V] | Sí, Rev. E [V] | Humetría (XML ya sellado) [V] | Sin verificar | No público [NV] |
| Edicom | Sí | Sin verificar | Sin verificar | Sí [S] | Sin verificar | Empresas grandes [NV] | No público |

**Si un día se timbra, la primera opción es Facturapi:** precio público, REST, sandbox y CSD bajo su custodia por
organización. La alternativa con PAC directo es **SW Sapien**, por REST y emisión con el CSD guardado en SW.

---

## 5. IMSS e INFONAVIT

### 5.1 SUA

- **Versión [V]:** 3.7.1 (complemento sobre la 3.7.0). Una instalación nueva parte de la 3.5.3.
- **Importación [V]:** la pantalla «Actualizar Trabajadores» tiene una pestaña «Importar Datos». El valor de descuento
  INFONAVIT va con «5 enteros y 2 decimales», con configuración regional es-MX y fecha dd/MM/aaaa.
- **Layouts de importación [NV]:** el IMSS publica 45 manuales en PDF del SUA, pero son escaneados y ninguno es «layout de
  importación» con posiciones. Hay descripciones de terceros que se contradicen.
- **Conclusión:** la fase 3 queda **bloqueada** hasta tener el layout de una instalación real del SUA. Además, el SUA
  consume datos que salen de la nómina (cuotas, créditos), así que solo aporta valor junto con la rama B o para cargar
  asegurados.

### 5.2 IDSE

- **Archivo DISPMAG [V, PDF oficial leído completo].** TXT de ancho fijo de **168 posiciones**, un archivo por tipo de
  movimiento, obligatorio a partir de 5 movimientos:

  | Campo | Posición |
  |---|---|
  | Registro patronal + dígito verificador | 1–11 |
  | NSS + dígito verificador | 12–22 |
  | Apellido paterno, apellido materno y nombre(s), 27 caracteres cada uno | 23–103 |
  | SBC | 104–109 |
  | Tipo de trabajador / tipo de salario / semana reducida (solo altas) | 116–118 |
  | Fecha del movimiento (DDMMAAAA) | 119–126 |
  | UMF | 127–129 |
  | Tipo de movimiento: 08 alta o reingreso, 07 modificación de salario, 02 baja | 132–133 |
  | Guía | 134–138 |
  | Clave del trabajador | 139–148 |
  | Causa de baja | 149 |
  | CURP | 150–167 |
  | Identificador del formato («9») | 168 |

- **Presentación [V, trámite IMSS-02-009].** En idse.imss.gob.mx, capturando o subiendo el archivo (hasta 26 MB), dentro
  de **5 días hábiles** (7 para trabajadores del campo). La ficha del trámite no menciona web service ni API.
- **e.firma obligatoria [V, boletín IMSS; S, KPMG].** El acuerdo ACDO.AS2.HCT.290626/176.P.DIR, publicado en el DOF el
  16-07-2026, hace de la e.firma del SAT el único certificado para movimientos afiliatorios y elimina el NPIE. La transición
  de 90 días terminó a mediados de octubre de 2026; la fecha exacta no se confirmó en el DOF [NV].
- **API pública: no se encontró ninguna** [V, búsqueda].
- **Cómo lo hacen los competidores.**
  - **BUK** pide al cliente su certificado, su contraseña y el NPIE, y envía a IDSE automáticamente, con estados y acuses.
    También ofrece el TXT [V, documento de BUK]. Ese documento es **anterior** al cambio a e.firma, y no se sabe cómo opera
    hoy.
  - De Runa, CONTPAQi, NOI, Worky y Tress no hay documentación pública del flujo [NV].
- **Recomendación.** Generar el DISPMAG para que la empresa lo suba con su e.firma. Enviarlo por ella exigiría custodiar
  su **e.firma**, que firma ante el SAT cualquier trámite. Va contra el criterio de no pedir llaves y es un riesgo
  desproporcionado.
- **Valor propio de la fase 2.** Humetría ya sabe cuándo alguien entra, sale o cambia de salario (Organización y
  Compensación). Avisar del plazo de 5 días y entregar el archivo listo vale por sí mismo, sin calcular la nómina.

### 5.3 INFONAVIT

- **Aportación patronal del 5 %** y descuentos de crédito según el aviso de retención. Las tasas ya están en
  `compensation/criterios.md`.
- **Reforma al art. 29** (DOF 21-02-2025) [S]: los descuentos ya no se suspenden por ausencias ni incapacidades. El SUA
  3.6.7 se adaptó.
- **Avisos de retención.** Se consultan en el Portal Empresarial, con consulta masiva (SIA) y, desde julio de 2025,
  descarga masiva en Excel, XML, JSON o TXT [S]. No se encontró la especificación técnica oficial [NV].
- **Solo es relevante en la rama B.**

---

## 6. Dispersión

| Banco | ¿Layout público? | Detalle |
|---|---|---|
| **Banorte** | **Sí**, el PDF «Layout Pago de Nómina» en banorte.com [V que existe] | Ancho fijo, encabezado «H», servicio «NE». El detalle de campos no se pudo leer (el PDF agotó el tiempo) [NV] |
| **BBVA** (Net Cash) | No | Acepta .txt, .xls, .xlsx y .csv, hasta 10,000 registros. Paga a cuenta BBVA, CLABE o CURP. Tiene Host to Host [V página de producto]. Layouts «108/232» [NV] |
| **Santander** (Enlace) | No se encontró un PDF oficial | Runa ofrece un generador del TXT, sin publicar sus campos [S] |

- **Qué hacen los sistemas de nómina:** NOI genera los archivos de dispersión por banco desde Procesos › Dispersión [V,
  tutorial N056]. Runa genera layouts y además se integra con STP [S]. De CONTPAQi no se encontró documentación pública
  [NV].
- **Contraste con las APIs de pago ya evaluadas.**
  - **STP** es una IFPE: la empresa abre una cuenta de fondos de pago, la fondea por SPEI y firma un contrato [V].
  - **Bitso Business** paga por SPEI vía NVIO, con una cuenta de negocio fondeada [V].
  - Las dos obligan a abrir una cuenta y a dejar fondos fuera del banco de la empresa. Eso es justo la fricción que se
    descartó.
- **Conclusión.** La dispersión depende del neto, que es resultado de la nómina. Fuera de la rama B no se construye; dentro
  de ella, se construye por banco a partir de un archivo real de cada cliente, empezando por Banorte, que es el único
  publicado.

---

## 7. Nómina completa como producto

### 7.1 Qué exige calcularla bien

| Pieza | Base | ¿Ya existe en Humetría? |
|---|---|---|
| UMA y salario mínimo con vigencia | INEGI y CONASAMI. La UMA rige del 1-feb al 31-ene | **Sí**, `FiscalParameter` (`compensation/criterios.md` §1) |
| Integración del SBC, tope de 25 UMA | LSS arts. 27 y 28 [V] | **Sí**, `IntegrationFactor` (§3) |
| Cuotas IMSS patronales, incluida la cesantía y vejez gradual 2023–2030 | LSS arts. 25, 106, 107, 147, 168, 211 [V] | **Sí**, `EmployerContributions` (§2, con tabla por año) |
| Prima de riesgo de trabajo por empresa | Se revisa cada marzo | **Sí**, `WorkRiskPremium` |
| ISN por estado | Leyes estatales | **Sí**, §6, las 32 entidades |
| Prima de antigüedad | LFT art. 162 [V] | **Sí**, `SeniorityPremium` |
| **Cuotas obreras** (cuota obrera del excedente 0.40 %, 0.375 %, 0.25 %, 0.625 % y cesantía y vejez 1.125 %) | LSS [V] | No; solo la parte patronal |
| **Retención de ISR**: tarifa del art. 96 por periodo, exentos del art. 93 | LISR [V]; tarifa en el Anexo 8 de la RMF 2026 [NV, PDF no leído] | No |
| Aguinaldo y PTU, con retención opcional del RLISR art. 174 | LFT 87, 117–127 (tope del 127-VIII, reformado el 24-12-2024) [V]; RLISR [S] | No |
| **Subsidio para el empleo** | Decreto del 30-12-2025 [V]; cambia cada año | No |
| Finiquito y liquidación | LFT 48, 50 y 162 [V]; proporcionales de los arts. 76, 80 y 87 | Parcial: el finiquito de **vacaciones** ya existe |
| Descuentos INFONAVIT y FONACOT, pensión alimenticia | Avisos de cada institución | No |
| Ajuste anual de ISR y cálculo anual | LISR art. 97 [NV, no leído] | No |
| CFDI por persona y periodo, cancelación y sustitución | Sección 4 | No |
| Conciliación con SUA, IDSE y bimestres | Sección 5 | No |

**Lo que cambia cada año, como mínimo:**

- la tarifa del ISR;
- el subsidio;
- la UMA (en febrero) y el salario mínimo;
- la cesantía y vejez (cada enero hasta 2030);
- la prima de riesgo (en marzo) y el ISN de cada estado;
- la revisión del CFDI (la Rev. E llegó con un mes de aviso);
- los topes de horas extra (hasta 2030);
- la jornada de 48 a 40 h.

**Compensación ya resolvió la mitad patronal y la mecánica de parámetros con vigencia.** Eso baja el riesgo técnico, pero
no el tamaño. Falta:

- el motor por periodo, con sus recálculos, retroactivos y nóminas extraordinarias;
- la parte obrera y el ISR;
- los CFDI y su ciclo de vida;
- la operación: soporte en días de pago, errores que se convierten en multas o en diferencias con el SAT.

Es **XL**, con un mantenimiento anual que no termina.

### 7.2 Quién compite

Los precios vienen casi todos de una guía publicada **por Runa**, que es competidor [S].

| Proveedor | Enfoque | Timbrado / IMSS | Precio público |
|---|---|---|---|
| Runa | Nómina primero | Sí | Desde ≈ $33 por empleado al mes (nómina), con cifras que se contradicen entre páginas [S] |
| Worky | RH primero, con nómina | Sí [S] | ≈ $30 (base) + $49 (nómina) por empleado al mes, mínimo 30 personas [S] |
| BUK | RH completo | Sí, envío a IDSE [V] | Por persona, sin cifra pública [NV] |
| CONTPAQi Nóminas | Nómina, escritorio | Sí | ≈ $5,590 al año con un RFC [S] |
| Aspel NOI | Nómina, escritorio | Sí, más NOI Asistente | [NV] |
| Factorial MX | RH primero | Se integra con CONTPAQi Nóminas [S] | [NV] |
| Tress, Nominax, Nomilinea | Nómina primero | [NV] | [NV] |

**Lectura del mercado [S].** Los productos que empezaron por RH (Factorial, y en parte Worky) resuelven la nómina con
integraciones. Los que empezaron por nómina la calculan y la timbran ellos.

**Humetría es de RH y cumplimiento.** Su ventaja es la evidencia y la norma: NOM-035, NOM-037, Ley Silla, registro
electrónico de jornada del art. 132-XXXIV con multa de 250 a 5,000 UMA, y vacaciones. **No es la nómina.** Alimentar bien la
nómina que la empresa ya tiene es la integración que piden los productos de RH; competir en cálculo de nómina es entrar
a un mercado maduro con su margen más bajo.

---

## 8. Cómo encaja con los módulos

- **Asistencia** entrega por persona y periodo: horas extra dobles y triples, descanso trabajado, festivo trabajado,
  domingos trabajados, faltas y retardos. Solo semanas confirmadas o cerradas. Una semana sin confirmar bloquea el
  cierre del periodo.
- **Vacaciones y permisos** entrega días de vacaciones tomados, permisos sin goce e incapacidades (nuevo).
- **Organización y Compensación** entregan altas, bajas y cambios de SBC para el DISPMAG.
- **Gastos** (rama sin fusionar): los reembolsos de gastos comprobados con CFDI a nombre de la empresa en principio no son
  salario y se pagan por tesorería, no por nómina [NV, sin investigar]. Que lo confirme el contador (decisión 8).
- **Humi** tiene que estar al corriente en el mismo PR: un lector con el estado del periodo (abierto o cerrado, personas
  con datos faltantes, movimientos IMSS por subir y su plazo), sin datos personales.
- Un **módulo nuevo** (por ejemplo `Payroll` o `PayrollExport`) lee de Asistencia, de Vacaciones y permisos y de
  Organización por contrato, como pide la arquitectura. No hace joins a tablas ajenas.

---

## 9. Cuándo reconsiderar la nómina completa (rama B)

Se reconsidera solo si se cumplen **dos o más** de estas señales:

- Varios clientes de pago piden explícitamente dejar NOI o CONTPAQi, y no solo dejar de capturar incidencias.
- Hay un socio contable (despacho) dispuesto a responder por los cálculos y a revisarlos cada año.
- La prenómina y el DISPMAG ya están en uso real, y los datos fiscales de las personas (RFC, CURP, NSS) están completos en
  la mayoría de las empresas.
- Hay capacidad para el mantenimiento anual: enero (ISR, subsidio, cesantía), febrero (UMA) y marzo (prima de riesgo),
  además de las revisiones del CFDI.

Aun entonces, el orden sería: motor de cálculo validado contra NOI o CONTPAQi con nóminas reales en paralelo, luego el
CFDI por PAC con el CSD bajo su custodia (Facturapi), y al final los layouts bancarios.

---

## 10. Lo que Victor o su contador deben decidir

1. **Alcance:** ¿se aprueba detenerse en la prenómina y el DISPMAG (rama A) y dejar la nómina completa para cuando se
   cumplan las señales de la sección 9? *Recomendación: sí.*
2. **Primer destino:** ¿CONTPAQi Nóminas, Aspel NOI o ambos desde el inicio? *Recomendación: el CSV genérico, luego
   CONTPAQi y luego NOI, validado con los primeros clientes.* ¿Quién consigue las plantillas reales (`Ejemplos` de NOI 11 y
   el CFG de CONTPAQi)?
3. **Periodos:** ¿qué periodicidades se soportan (semanal, catorcenal, quincenal, mensual)? ¿Una por empresa o por grupo de
   personal? ¿Quién cierra el periodo y con qué permiso?
4. **Incapacidades IMSS:** ¿se registran en Vacaciones y permisos (tipo, folio, días, con certificado adjunto)? Son datos de
   salud: ¿qué roles las ven?
5. **Criterio 2.9 de jornada (turnos nocturno y mixto):** cerrarlo antes de exportar horas extra, porque se vuelve dinero.
6. **Retardos:** ¿se exportan solo como conteo y minutos (recomendado) o la empresa puede configurar un descuento según su
   reglamento interior?
7. **Datos fiscales de las personas:** ¿se piden NSS, CURP y registro patronal para la fase 2, y RFC solo si se llega a la
   rama B? ¿La persona los completa desde su portal? ¿El contrato de encargo y el aviso de privacidad cubren estos datos?
   *El contador o abogado revisa el contrato de encargo.*
8. **Gastos:** ¿los reembolsos se quedan fuera de la nómina (tesorería) o algún concepto debe ir como percepción? *Lo decide
   el contador.*
9. **IDSE:** se confirma que **nunca** se custodia la e.firma de la empresa y que la fase 2 entrega solo el archivo.
   *Recomendación: sí.*
10. **Si algún día hay timbrado:** ¿el CSD lo custodia el PAC (Facturapi o SW Sapien), y nunca Humetría? *Recomendación: sí.*

---

## 11. Lo que no se pudo verificar

- Las columnas exactas de las plantillas de NOI 11 y de la hoja y el CFG de CONTPAQi. La lista oficial de abreviaturas
  de incidencias de CONTPAQi.
- Los layouts de importación del SUA.
- Una API de IDSE o del Escritorio Virtual (no se encontró, pero no se puede descartar del todo). La fecha exacta del fin de
  la transición a e.firma. Cómo envía hoy BUK sin el NPIE.
- Los layouts de BBVA y Santander. El detalle de campos de Banorte.
- Los precios de SW Sapien, Finkok, Solución Factible y Edicom. Los términos de reventa de todos los PAC. Si Edicom tiene
  API para SaaS.
- El texto de la Guía de llenado y de la Matriz de errores de la Rev. E (sat.gob.mx no respondió; el XSD sí).
- La tarifa del art. 96 en el Anexo 8 de la RMF 2026. El RLISR art. 174. La LSS art. 96 sobre incapacidades. La LISR art. 97.
- La vigencia del Reglamento de la LFPDPPP de 2011 con la ley nueva.
- La mayoría de los precios de competidores (la fuente principal es Runa).
- El tratamiento fiscal de los reembolsos de gastos.

---

## 12. Fuentes

**Leyes y normas**

- LFT vigente (DOF 14-05-2026): https://www.diputados.gob.mx/LeyesBiblio/doc/LFT.doc. Arts. 47, 48, 50, 59, 66–76, 80, 87,
  117–127, 132-XXXIV, 162, 423, 784.
- Decreto de jornada (DOF 01-05-2026): https://www.diputados.gob.mx/LeyesBiblio/ref/lft/LFT_ref52_01may26.doc
- LISR: https://www.diputados.gob.mx/LeyesBiblio/doc/LISR.doc. Arts. 93 y 96.
- LSS (última reforma DOF 15-01-2026): https://www.diputados.gob.mx/LeyesBiblio/doc/LSS.doc. Arts. 25, 27, 28, 106, 107,
  147, 168, 211.
- LFPDPPP (DOF 20-03-2025, última reforma 14-11-2025): https://www.diputados.gob.mx/LeyesBiblio/doc/LFPDPPP.doc. Arts. 2,
  7–9, 15–20, 36, 53.
- Decreto del subsidio para el empleo 2026: https://sidof.segob.gob.mx/notas/docFuente/5777649
- UMA 2026 (INEGI): https://www.inegi.org.mx/contenidos/saladeprensa/boletines/2026/uma/uma2026.pdf
- Anexo 8 RMF 2026 (no leído): https://www.sat.gob.mx/minisitio/NormatividadRMFyRGCE/documentos2026/rmf/anexos/Anexo-8-RMF-2026_DOF-28122025.pdf
- CFF art. 17-H Bis: https://wwwmat.sat.gob.mx/articulo/99209/articulo-17-h-bis
- En el repositorio: `docs/normas/jornada/criterios.md` y `docs/normas/compensation/criterios.md`, con sus `fuentes/`.

**SAT, CFDI y PAC**

- XSD del complemento de Nómina 1.2: http://www.sat.gob.mx/sitio_internet/cfd/nomina/nomina12.xsd
- XSD de los catálogos de Nómina: http://www.sat.gob.mx/sitio_internet/cfd/catalogos/Nomina/catNomina.xsd
- Guía de llenado (no respondió): http://omawww.sat.gob.mx/tramitesyservicios/Paginas/documentos/Guia_llenado_Nomina.pdf
- KPMG, Rev. E 2026: https://kpmg.com/mx/es/tendencias/2025/12/flash-sat-cfdi-de-nomina-2026-version-1-2-del-complemento.html
- Guía del 29-12-2025: https://contadormx.com/?p=62443
- Reglas NOM163 y NOM164: https://oat.reachcore.com/docs/content/support/Nomina12_Codigos.pdf
- Facturapi: https://www.facturapi.io/pricing · https://docs.facturapi.io/docs/guides/organizations/ ·
  https://docs.facturapi.io/docs/guides/invoices/nomina/
- SW Sapien: https://developers.sw.com.mx/knowledge-base/emision-timbrado-cfdi/ ·
  https://developers.sw.com.mx/knowledge-base/error-codes/
- Finkok: https://www.finkok.com/ · https://www.finkok.com/ondemand.html · https://packagist.org/packages/phpcfdi/finkok
- Facturama: https://facturama.mx/docs/es/api-lite/pasos-api-multiemisor · https://facturama.mx/planes-facturacion
- Solución Factible: https://www.solucionfactible.com/sfic/capitulos/timbrado/ws-timbrado.jsp ·
  https://www.solucionfactible.com/sfic/capitulos/nomina/revision-e-index.jsp
- Edicom: https://edicomgroup.com/es/factura-electronica/mexico
- RMF 2026 y PAC: https://sovos.com/mx/blog/iva/rmf-2026-cambios-cfdi/

**IMSS e INFONAVIT**

- Layout DISPMAG (168 posiciones): https://www.imss.gob.mx/sites/all/statics/sua/dispmag/EstructuraMovimientosAfiliatorios.pdf
- Trámite IDSE IMSS-02-009: https://www.imss.gob.mx/tramites/imss02009
- e.firma como único certificado: https://www.imss.gob.mx/sites/all/statics/i2f_news/IMSS.%20Bolet%C3%ADn.%20380.docx ·
  https://kpmg.com/mx/es/tendencias/2026/07/flash-imss-e-firma-como-unico-certificado-digital-para-movimientos-afiliatorios.html
- SUA: https://www.imss.gob.mx/patrones/sua/actualizacion · https://imss.gob.mx/patrones/sua/ ·
  https://imss.gob.mx/preguntas-frecuentes/sistemas/sua
- BUK e IDSE: https://info.buk.mx/hubfs/IDSE%20en%20Buk_%20integraci%C3%B3n%20y%20uso.pdf
- Reforma INFONAVIT art. 29: https://www.ey.com/content/dam/ey-unified-site/ey-com/es-mx/technical/tax/documents/ey-law-flash-ampliacion-plazo-implementacion-reforma-ley-infonavit.pdf
- Avisos INFONAVIT: https://imcp.org.mx/wp-content/uploads/2021/02/Servicio-de-Intercomunicación-de-Avisos_CE.pdf ·
  https://www.elcontribuyente.mx/2025/07/infonavit-libera-descarga-masiva-de-avisos-la-nueva-herramienta-que-simplifica-tu-nomina/

**Prenómina**

- NOI: https://noiportaldeclientes.aspel.com.mx/importar-movimientos-a-la-nomina/ ·
  https://noiportaldeclientes.aspel.com.mx/importar-faltas/ · https://noiportaldeclientes.aspel.com.mx/importar-horas-extra/ ·
  https://noiportaldeclientes.aspel.com.mx/tipos-de-faltas ·
  https://www.aspel.com.mx/assets/aspelcom/images/productos/noi/ficha-tecnica-noi.pdf ·
  https://ftp.aspel.com.mx/Tutoriales/ASISTENTE/NS008-Gestiona-aplica-incidencias.pdf
- CONTPAQi:
  https://sistema.contpaqi.com/contpaqi/cms/filesup/pdf/capacitacion/nominas/configuracionmantenimiento_nominas/files/assets/basic-html/page65.html ·
  https://conocimiento.blob.core.windows.net/conocimiento/2020/Contables/Nominas/CartasTecnicas/CT_Nominas_1301/importacion_de_incidencias_mediante_cfg_s.html ·
  https://spconsult.com.mx/exportar-movimientos-a-nominas-desde-excel/
- Sesame HR a CONTPAQi: https://help.sesamehr.com/es_MX/integraciones/exportar-incidencias-en-nomina-en-formato-compatible-con-contpaqi
- ODAI Time (layout propuesto, no oficial): https://github.com/odaimx/OdaiTime/pull/26
- Worky API: https://developers-nova.worky.mx/api-reference · https://developers-nova.worky.mx/flows/payroll
- BUK: https://www.buk.mx/preguntas-frecuentes-buk · Runa: https://runahr.com/mx/incidencias/
- PyMEs: https://www.elcontribuyente.mx/2025/07/cual-es-el-mejor-software-de-nomina-para-pymes-en-mexico-en-2025/

**Dispersión**

- Banorte: https://www.banorte.com/cms/empresas/tutoriales/pdf/Layout%20Pago%20de%20Nomina.pdf
- BBVA: https://www.bbva.mx/empresas/productos/cobros-y-pagos/nomina-para-empresas/nomina-en-tiempo-real.html
- Santander (generador de Runa): https://runahr.com/mx/recursos/nomina/layout-pago-nomina-santander
- NOI dispersión: https://descargas.aspel.com.mx/Tutoriales/NOI10/N056_Archivos-XML-para-dispersion-de-la-nomina-NOI10.pdf
- STP: https://stp.mx/sicli/ · https://stp.mx/alta-misma-razon-social/ · Bitso: https://bitso.com/business/payouts

**Competidores**

- https://runahr.com/mx/recursos/comparativas/cuanto-cuesta-un-software-de-nomina-en-mexico/ · https://runahr.com/mx/precio
- https://www.capterra.es/software/195463/worky · https://www.buk.mx/precios · https://factorial.mx/integracion-contpaqi-factorial
