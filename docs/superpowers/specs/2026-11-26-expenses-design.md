# Gastos: anticipos, reembolsos y comprobación con CFDI — diseño

26 de noviembre de 2026 · Estado: **propuesto**, pendiente del visto bueno de Victor.

## 1. Para qué

Hoy las empresas controlan los gastos de su gente en Excel, correos y fotos por WhatsApp: no saben cuánto gasta cada
quien, dónde se concentra el gasto ni si está bien comprobado. Este módulo les da un solo lugar para **pedir** el dinero,
**aprobarlo** por la línea de mando y por contabilidad, **comprobarlo** con el XML y el PDF de la factura, y **ver** el
gasto por centro, área, persona, categoría y proyecto o cliente.

Es una herramienta más del panel, para quien ya usa Humetria: se activa por empresa y por centro. Quien compra suele ser
finanzas o contraloría, por eso se queda en lo que toca a RH y a la comprobación (no es un sistema contable).

**Lo que lo distingue:** el XML se lee y se valida (RFC receptor de la empresa, total, UUID no repetido y su estado ante el
SAT); la categoría se sugiere sola con la clave del SAT; y el anticipo vencido sin comprobar se le avisa a RH, porque puede
terminar contando como ingreso de la persona.

## 2. Metas, no metas y anti-metas

**Metas**

- Dos tipos de solicitud, separados: **anticipo** (el dinero antes del gasto, luego se comprueba) y **reembolso** (ya
  gastó, comprueba y pide que se lo regresen).
- Aprobación por la línea de mando del organigrama, configurable, con plan B, y el visto bueno de contabilidad siempre.
- Comprobación con XML + PDF (CFDI) o, sin factura, con foto y marcado como no deducible.
- Política de gastos por empresa: topes por categoría y nivel de puesto, plazos, bloqueos.
- Tablero del gasto con filtros, exportable a CSV. Humi lo conoce.

**No metas (primera versión)**

- Tarjetas corporativas, conciliación bancaria, pagar los reembolsos (solo «marcar como pagado»), pólizas o integración
  contable.
- Viajes al extranjero, otras monedas, facturas extranjeras: todo es nacional y en pesos.
- Zonas o topes por destino (descartado por Victor: no se usaría al inicio).
- Activarlo por persona (solo si un cliente lo pide).

**Anti-metas** (sería un fracaso aunque funcione)

- Que contabilidad o un jefe ausente detengan a la gente: ningún paso puede quedarse sin quien lo resuelva.
- Que el SAT caído impida comprobar o aprobar: su validación informa, nunca bloquea.
- Que pasarse de un tope bloquee un gasto legítimo: se marca, y decide quien aprueba.
- Que la empresa tenga que armar cadenas de aprobación a mano para cientos de personas.

## 3. Restricciones

- Módulo nuevo `app/Modules/Expenses`, **aislado**: Vacaciones (`Leave`) es el modelo a seguir, pero no se comparte
  código ni tablas con él. Lee de otros módulos solo por sus contratos públicos.
- Todas las reglas de `CLAUDE.md`: TDD, Larastan max, tenant en toda tabla, listas paginadas en el servidor, logs y
  bitácora, Humi en el mismo PR, prueba de humo de cada página.
- **Sin dependencias nuevas**: el XML se lee con DOM de PHP y el SAT se llama con el cliente HTTP de Laravel (SOAP a mano,
  detrás de un contrato con su fake). `phpcfdi/sat-estado-cfdi` existe, pero no hace falta.
- Datos identificados (no anónimos): no aplican las reglas de respuestas anónimas, sí las de tenant, auditoría y
  grabación enmascarada del panel.

## 4. Enfoques considerados

1. **Módulo propio que toma Vacaciones como modelo (elegido).** Misma forma (política por alcance, solicitudes, ruteo
   diario, portal para el jefe), lógica propia. Victor: «todo debe estar aislado, es lógica de negocio aparte».
2. **Generalizar la aprobación de Vacaciones en un motor compartido.** Menos código repetido, pero acopla dos módulos con
   reglas distintas (niveles, umbral, contabilidad) y rompe la regla de que un módulo no usa internos de otro. Descartado.
3. **Motor de flujos genérico configurable (estilo Ramp).** Máxima flexibilidad, mucho más grande y difícil de explicar a
   un cliente. Descartado por ahora; la configuración por empresa cubre el caso del cliente inicial.

## 5. Lo que decidió Victor

### 5.1 Tipos de solicitud

- **Anticipo:** se pide antes de gastar, con partidas estimadas. Aprobado, contabilidad libera el dinero (lo marca como
  entregado). La persona comprueba sus gastos reales. Al cerrar: si sobra, se registra la devolución; si falta, el
  faltante se pide como **reembolso** ligado al anticipo y pasa por aprobación.
- **Reembolso:** se pide después de gastar, ya con sus comprobantes. Tras la línea de mando pasa directo a la revisión
  por comprobante de contabilidad; aprobado, contabilidad lo marca como pagado.

### 5.2 Cómo se arma una solicitud

- **Encabezado:** tipo, motivo (texto libre, obligatorio), proyecto o cliente (opcional, de un catálogo de la empresa),
  fechas del gasto.
- **Partidas:** categoría y monto. En el anticipo son un estimado; en la comprobación y el reembolso, cada partida es un
  gasto real con su comprobante.
- **Categorías** las define cada empresa, con un juego inicial: Hospedaje, Alimentos, Transporte, Casetas y gasolina,
  Otros. Al subir un XML se sugiere la categoría por la clave de producto o servicio del SAT de sus conceptos; la persona
  confirma o corrige.

### 5.3 Comprobantes

- **Con factura:** XML (obligatorio) + PDF (opcional). Al subirlo se lee y se revisa al momento: que sea un CFDI de
  ingreso legible, que el **RFC receptor sea el de la empresa**, que su **UUID no se haya usado** en otra comprobación de
  la empresa y que el **total** cuadre con la partida. Un UUID repetido o un RFC receptor ajeno no se aceptan.
- **Estado ante el SAT, en segundo plano:** se consulta el servicio público del SAT (RFC emisor, RFC receptor, total,
  UUID) y se guarda el resultado: vigente, cancelado, no encontrado o «sin respuesta» (se reintenta solo). Es una
  marca informativa que ven quien aprueba y contabilidad; **nunca bloquea** nada.
- **Sin factura** (propinas, taxis): foto o PDF obligatorio, la partida queda **no deducible**, y aplica el tope de gasto
  sin factura de la política.

### 5.4 Aprobación

**Paso 1 — línea de mando.** Sale del organigrama (`Organization\Contracts\ReportingLines`): jefe directo, y su jefe, etc.

- Cada empresa fija **cuántos niveles** aprueban (1 por omisión).
- **Umbral opcional:** arriba de un monto se suma un nivel más.
- **Aprobador por persona**, solo como excepción, cuando el organigrama no refleja quién aprueba sus gastos.
- **Plan B automático:** si a quien le toca está inactivo, de vacaciones (por `Leave\Contracts\Absences`, solo si la
  empresa tiene Vacaciones) o no contesta en N días hábiles (configurable), pasa al siguiente jefe hacia arriba. Sin nadie
  arriba, pasa a contabilidad directamente.
- Ejemplo del cliente inicial: asesor de Nuevo León → coordinador estatal → (si no contesta) coordinador regional.

**Paso 2 — contabilidad. Siempre, no se puede quitar.**

- Es un **grupo**: cualquiera con el permiso de aprobar como contabilidad decide, el primero que conteste.
- Si nadie del grupo está activo, o se pasa de N días, se avisa al dueño, que puede decidir en su lugar (queda en la
  bitácora).
- En un **anticipo**, contabilidad interviene dos veces: libera el dinero y, al final, revisa la comprobación. En un
  **reembolso**, una vez.

Rechazar exige motivo. Quien pidió ve en qué paso va y quién lo tiene.

**Revisión de la comprobación (decidido por Victor).** Contabilidad decide **comprobante por comprobante**, nunca rechaza
la solicitud entera en esta etapa: la solicitud sigue viva, porque si se pidió es porque ya se gastó o se necesita. Un
comprobante rechazado (con su motivo) regresa a la persona, que lo corrige, lo reemplaza o lo quita. Lo que quede sin
comprobar cuenta como no comprobado (en un anticipo, se debe devolver). Con un comprobante rechazado, la solicitud
**se puede cancelar**, sea anticipo o reembolso (por ejemplo, un reembolso de algo que la empresa no reconoce): cancelar
un anticipo ya entregado deja registrado que el dinero se debe devolver. Los jefes deciden sobre la solicitud completa y
no vuelven a revisar la comprobación.

### 5.5 Política de gastos

Dos partes. **Por empresa** (una sola configuración): niveles de aprobación, umbral, días antes del plan B, plazo para
comprobar un anticipo y si se bloquea pedir otro con uno abierto (Victor: «cada empresa configura cuántos niveles y el
umbral»). **Por alcance**, como en Vacaciones (una política por omisión y otras por grupo de personal o nivel de puesto;
gana la más específica): solo los topes. Contienen:

- Topes opcionales: un monto máximo por partida en cada categoría y el tope de gasto sin factura. Nada por noche ni por
  día (descartado por Victor: intrusivo y nadie lo configuraría). **Pasarse no bloquea:** la partida se marca «excede la
  política» y quien aprueba lo ve.
- Niveles de aprobación, umbral y días antes del plan B.
- Plazo para comprobar un anticipo (10 días hábiles después de la última fecha del gasto, por omisión) y si se **bloquea
  pedir otro anticipo** mientras haya uno abierto.

### 5.6 Anticipo vencido

Unos días antes del plazo, aviso a la persona. Al vencer, queda **«vencido sin comprobar»** y aparece en el tablero de RH y
contabilidad, que registran qué se hizo: devolución, descuento por nómina o tratarlo como ingreso de la persona. La
plataforma no mueve dinero; solo registra la decisión.

### 5.7 Activación

Módulo nuevo en `CompanyModules` (`Module::Expenses`), **incluido en el plan Integral** (y por tanto en Enterprise),
no en los planes de menor nivel ni como complemento aparte, y, dentro de la empresa, **la lista de centros** donde está activo:
solo la gente de esos centros lo ve en su portal (ej.: oficinas sí, operación no). Un centro nuevo no lo trae activo.

### 5.8 Quién hace qué

- **La persona** (portal `/me/{slug}`, sin cuenta): pide, sube comprobantes (foto desde el celular), ve sus solicitudes.
- **El jefe** (portal, como aprueba vacaciones hoy): ve y decide lo de su gente.
- **Contabilidad** (panel): rol plantilla nuevo «Contabilidad» y área «Gastos» en Roles y permisos con su escalera Ver /
  Administrar, más un permiso extra «aprueba como contabilidad». Libera, revisa comprobaciones, marca pagado, resuelve
  vencidos.
- **RH y el dueño** (panel): tablero, políticas, categorías, catálogo de proyectos, centros activos.

### 5.9 Tablero

Gasto aprobado y comprobado por periodo, filtrable y agrupable por centro, área, persona, categoría y proyecto o cliente;
porcentaje no deducible; partidas que exceden la política; anticipos abiertos y vencidos; CFDI cancelados o no
encontrados. Resumen con conteos primero, detalle paginado. Exportar a CSV.

### 5.10 Humi

Lector en `Assistant/Support/Readers`: conteos y montos agregados (pendientes de aprobar, anticipos vencidos, gasto del
periodo por centro o categoría). Criterios en `docs/normas/gastos/criterios.md` (plazos, aprobación, CFDI, no
deducibles), que entran solos a su buscador.

### 5.11 Decisiones de detalle (propuestas por Claude, a revisar)

- **Total del CFDI contra la partida:** la partida puede ser **menor o igual** al total de la factura (se puede reclamar
  solo una parte, por ejemplo si trae consumos personales); la diferencia se muestra a quien aprueba. Mayor que el total no
  se acepta. Una factura = una partida; su UUID solo cuenta una vez en toda la empresa.
- **Días hábiles:** lunes a viernes sin los días de descanso obligatorio de la LFT (art. 74), calculados dentro de
  Gastos, sin depender de Vacaciones.
- **Aprobador por persona:** reemplaza solo el primer nivel; los niveles siguientes y el plan B siguen la cadena del
  organigrama de la persona.
- **Umbral:** en un anticipo se compara el total estimado; en el reembolso de un faltante, el anticipo más el faltante,
  para que partir el gasto no evite el nivel extra.

## 6. Lo que queda al constructor

- Tablas, estados exactos y nombres de clases, siguiendo la forma de `Leave`.
- Dónde se guardan los archivos (seguir `Telework/Support/FileStore` o `Disclosure`), tamaño máximo y tipos aceptados.
- El contrato y fake del SAT; frecuencia de reintentos; si se vuelve a consultar el estado antes de aprobar.
- Correos y avisos push de cada paso (reusar los canales del módulo, sin WhatsApp en la primera versión).
- El orden de las olas de trabajo dentro del PR.
