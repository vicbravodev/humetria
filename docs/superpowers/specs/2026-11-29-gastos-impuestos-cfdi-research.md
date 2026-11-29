# Gastos: los impuestos del CFDI y lo que el SAT ya nos da · investigación

Fecha: 29 de noviembre de 2026 · Estado: **investigación, nada construido** · Para: Victor (decide) y quien implemente.

Gastos ya lee del XML del CFDI el UUID, el RFC del emisor y del receptor, el Total, la Fecha, el nombre del emisor y, de
cada Concepto, la ClaveProdServ y el Importe. Acepta 4.0 y 3.3, solo tipo «I», timbrado y en MXN, y rechaza la factura
cuyo receptor no es la empresa. Este documento reúne lo que falta para leer **todos los impuestos** que puede traer una
factura mexicana y los demás datos que ayudan a contabilidad. Cierra con una propuesta concreta y cinco CFDI de prueba que
cuadran al centavo.

Sigue valiendo la frontera del módulo: Humetría **no calcula impuestos ni decide qué es deducible**
(`docs/normas/gastos/criterios.md`, «Fuera de todo el módulo», y C-17). Aquí se propone **leer, guardar, mostrar y avisar**,
nunca recalcular ni bloquear.

Cómo leer las citas:

- Cada afirmación lleva su fuente entre corchetes, con numeral, artículo o página.
- **«Apoyo»** marca un blog, una consultora o un PAC. Sirve para orientarse, pero no es fuente: `criterios.md` prohíbe usar
  blogs como fuente, así que esas afirmaciones no pueden pasar a los criterios sin una fuente primaria.
- **«Por confirmar»** marca lo que no quedó sustentado con una fuente sólida.

---

## 0. Fuentes

Todas se consultaron o descargaron el **2026-11-29**.

### Primarias del SAT (estándar técnico)

| Clave | Documento | Dirección |
|---|---|---|
| [XSD40] | Esquema del CFDI 4.0, `cfdv40.xsd` (namespace `http://www.sat.gob.mx/cfd/4`) | <http://www.sat.gob.mx/sitio_internet/cfd/4/cfdv40.xsd> |
| [XSD33] | Esquema del CFDI 3.3, `cfdv33.xsd` (namespace `http://www.sat.gob.mx/cfd/3`) | <http://www.sat.gob.mx/sitio_internet/cfd/3/cfdv33.xsd> |
| [catXSD] | Catálogos en XSD, `catCFDI.xsd` | <http://www.sat.gob.mx/sitio_internet/cfd/catalogos/catCFDI.xsd> |
| [catXLS] | Catálogos del CFDI 4.0 en Excel, versión del 20-11-2026, enlazada desde la página del Anexo 20 (<http://omawww.sat.gob.mx/tramitesyservicios/Paginas/anexo_20.htm>) | <http://omawww.sat.gob.mx/tramitesyservicios/Paginas/documentos/catCFDI_V_4_20261120.xls> |
| [Guía] | Anexo 20, Guía de llenado de los CFDI, 123 páginas, revisión 3 del 16-01-2026 (control de cambios, p. 122) | <http://omawww.sat.gob.mx/tramitesyservicios/Paginas/documentos/Anexo_20_Guia_de_llenado_CFDI.pdf> |
| [PF40] | Preguntas frecuentes del CFDI 4.0 | <http://omawww.sat.gob.mx/tramitesyservicios/Paginas/documentos/PregFrecCFDIVer4_0.pdf> |
| [IMPLOCAL] | Complemento Impuestos Locales, `implocal.xsd` | <http://www.sat.gob.mx/sitio_internet/cfd/implocal/implocal.xsd> |
| [AERO] | Complemento Aerolíneas, `aerolineas.xsd` | <http://www.sat.gob.mx/sitio_internet/cfd/aerolineas/aerolineas.xsd> |
| [CCOMB] | Complemento Consumo de Combustibles 1.1, `consumodeCombustibles11.xsd` | <http://www.sat.gob.mx/sitio_internet/cfd/consumodecombustibles/consumodeCombustibles11.xsd> |
| [ECC] | Complemento Estado de Cuenta de Combustibles 1.2, `ecc12.xsd` | <http://www.sat.gob.mx/sitio_internet/cfd/EstadoDeCuentaCombustible/ecc12.xsd> |
| [PAGOS] | Complemento para recepción de Pagos 2.0, `Pagos20.xsd` (namespace `http://www.sat.gob.mx/Pagos20`) | <http://www.sat.gob.mx/sitio_internet/cfd/Pagos/Pagos20.xsd> |

En [catXLS] las fechas vienen como número de serie de Excel: 44562 = 2022-01-01 y 46023 = 2026-01-01.

### Leyes, reglamento y disposiciones

Las leyes son el PDF de la Cámara de Diputados, en su texto vigente.

| Clave | Documento | Dirección |
|---|---|---|
| [LISR] | Ley del ISR, última reforma DOF 01-04-2024 | <https://www.diputados.gob.mx/LeyesBiblio/pdf/LISR.pdf> |
| [LIVA] | Ley del IVA, última reforma DOF 12-11-2021 | <https://www.diputados.gob.mx/LeyesBiblio/pdf/LIVA.pdf> |
| [RLIVA] | Reglamento de la LIVA, última reforma DOF 25-09-2014 | <https://www.diputados.gob.mx/LeyesBiblio/regley/Reg_LIVA_250914.pdf> |
| [LIEPS] | Ley del IEPS, última reforma DOF 07-11-2025 (cuotas actualizadas por acuerdo DOF 22-12-2025) | <https://www.diputados.gob.mx/LeyesBiblio/pdf/LIEPS.pdf> |
| [CFF] | Código Fiscal de la Federación, última reforma DOF 09-04-2026 | <https://www.diputados.gob.mx/LeyesBiblio/pdf/CFF.pdf> |
| [RMF26] | Resolución Miscelánea Fiscal 2026, compilado con la tercera modificación | <https://www.sat.gob.mx/minisitio/NormatividadRMFyRGCE/documentos2026/rmf/compiladas/Compilado_Tercera_Modificacion_a_la-Resolucion_Miscelanea_Fiscal_para_2026.pdf> |
| [A7] | Anexo 7 de la RMF 2026 (criterios normativos), compilado con la primera modificación del 02-10-2026 | <https://www.sat.gob.mx/minisitio/NormatividadRMFyRGCE/documentos2026/rmf/compiladas/Compilado_PrimeraModificacion_Anexo7_RMF2026-02102026.pdf> |
| [DEC-FRONT] | Decreto que modifica los de estímulos fiscales de la región fronteriza norte y sur, DOF 31-12-2025 (edición vespertina) | <https://sidof.segob.gob.mx/notas/docFuente/5777697> |
| [CFCDMX] | Código Fiscal de la Ciudad de México, texto de la Consejería Jurídica, «última reforma 27-12-2022» según su portada | <https://data.consejeria.cdmx.gob.mx//images/leyes/codigos/CODIGO_FISCAL_DE_LA_CDMX_5.pdf> |

Dos salvedades:

- **[RMF26]:** existe una cuarta modificación (DOF 30-10-2026, `4aRM_RMF2026_DOF-30102026.pdf` en la página
  <https://www.sat.gob.mx/minisitio/NormatividadRMFyRGCE/normatividad_rmf_rgce2026.html>) que aún no está compilada. Que no
  haya tocado las reglas citadas aquí está **por confirmar**.
- **[DEC-FRONT]:** la vigencia se leyó con un resumidor automático de la página. Hay que cotejar el texto literal.

### Apoyo (no son fuente)

| Clave | Documento | Dirección |
|---|---|---|
| [FAQ-Compl] | «Concentrado de preguntas frecuentes de complementos» del SAT, **copia alojada por un PAC**; no se encontró en sat.gob.mx | <https://www.control2000.com.mx/blog/wp-content/uploads/Concentrado_Preguntas_Frecuentes_complementos_2b941676e6.pdf> |
| [ISH-tabla] | Tabla del ISH por estado 2026, blog El Contribuyente | <https://www.elcontribuyente.mx/impuesto-sobre-hospedaje/> |
| [HIDRO-blog] | Sovos, «Complemento Concepto para la facturación de Hidrocarburos y Petrolíferos» | <https://sovos.com/mx/cambios-regulatorios/iva/complemento-concepto-facturacion-hidrocarburos-petroliferos/> |
| [HIDRO-blog] | El Contribuyente, nota de marzo de 2026 | <https://www.elcontribuyente.mx/2026/03/nuevo-complemento-en-cfdi-para-vender-gasolina-y-diesel/> |
| [EY-33] | EY, fin de la convivencia del CFDI 3.3 | <https://www.ey.com/content/dam/ey-unified-site/ey-com/es-mx/technical/tax/documents/ey-tax-flash-rmf-medios-electronicos.pdf> |

---

## 1. Impuestos federales en el XML

### 1.1 Dónde viven

Hay **dos** nodos `Impuestos`, y los dos son condicionales [XSD40]:

```
cfdi:Comprobante
├── cfdi:Conceptos/cfdi:Concepto (@ObjetoImp, @Importe, @Descuento)
│   └── cfdi:Impuestos                      ← por concepto
│       ├── cfdi:Traslados/cfdi:Traslado    @Base @Impuesto @TipoFactor @TasaOCuota? @Importe?
│       └── cfdi:Retenciones/cfdi:Retencion @Base @Impuesto @TipoFactor @TasaOCuota  @Importe
├── cfdi:Impuestos                          ← resumen del comprobante
│   │                                         @TotalImpuestosTrasladados? @TotalImpuestosRetenidos?
│   ├── cfdi:Retenciones/cfdi:Retencion     @Impuesto @Importe          (solo esos dos)
│   └── cfdi:Traslados/cfdi:Traslado        @Base @Impuesto @TipoFactor @TasaOCuota? @Importe?
└── cfdi:Complemento                        ← timbre (TFD), implocal, aerolíneas, pagos…
```

**Nivel concepto**

- Hay **un Traslado por cada impuesto y factor**. Si un concepto lleva impuesto por Tasa y por Cuota, se expresa en
  apartados distintos [Guía, p. 26 y p. 27].
- Con `ObjetoImp = 02` los impuestos se desglosan por concepto. Con 01 o 03 no se desglosan [Guía, p. 25].
- **Base** debe ser mayor que cero, con hasta 6 decimales [Guía, p. 26].
- **TasaOCuota** e **Importe** se exigen cuando TipoFactor es Tasa o Cuota [Guía, p. 26 y p. 27].
- En una Retención, TipoFactor no puede ser «Exento» y TasaOCuota es requerida [Guía, p. 28; XSD40].

**Nivel comprobante (resumen)**

- Traslados: «Debe haber solo un registro con la misma combinación de impuesto, factor y tasa por cada traslado». Base e
  Importe son «el redondeo de la suma» de los conceptos de esa combinación [Guía, p. 39 a 41].
- Si todos los conceptos son exentos, el resumen solo trae Base, Impuesto y TipoFactor [Guía, p. 38 y 39].
- Retenciones: **un registro por tipo de impuesto**, solo con `Impuesto` e `Importe`, igual al redondeo de la suma de los
  conceptos [Guía, p. 37 y 38; XSD40].

**Consecuencia para la app.** El resumen de **traslados** ya viene agrupado por impuesto, factor y tasa y redondeado a dos
decimales: es la cifra contable. El de **retenciones** no dice la tasa: el desglose por tasa (10 % ISR, 2/3 de IVA, 4 %) solo
sale de los conceptos.

**Totales del nodo Impuestos**

- `TotalImpuestosTrasladados` es igual a la suma de los Importe de Traslados [Guía, p. 36].
- `TotalImpuestosRetenidos` es igual a la suma de Retenciones. Los dos se exigen cuando hay impuestos de ese tipo
  [Guía, p. 36].

### 1.2 Los impuestos: catálogo c_Impuesto

| Clave | Impuesto | Se retiene | Se traslada | Fuente |
|---|---|---|---|---|
| 001 | ISR | Sí | **No** | [catXLS, hoja c_Impuesto] |
| 002 | IVA | Sí | Sí | [catXLS] |
| 003 | IEPS | Sí | Sí | [catXLS] |

c_TipoFactor tiene tres valores: `Tasa`, `Cuota` y `Exento` [catXLS; catXSD]. Los impuestos locales **no** van aquí: van en
el complemento Impuestos Locales [PF40, pregunta 8; Guía, Apéndice 1, nota 2, p. 56].

### 1.3 Tasas y cuotas: catálogo c_TasaOCuota vigente

El catálogo de [catXLS] es la versión 4.0, con vigencia desde la serie 46024, es decir 2026-01-02. Trae estas filas, todas
con 6 decimales (se deben usar seis, [Guía, Apéndice 7, p. 91]):

| Rango o fijo | Valor | Impuesto | Factor | Traslado | Retención |
|---|---|---|---|---|---|
| Fijo | 0.000000 | IVA | Tasa | Sí | No |
| Fijo | 0.160000 | IVA | Tasa | Sí | No |
| Rango | 0.000000 a 0.160000 | IVA | Tasa | No | Sí |
| Fijo | 0.080000 | «IVA Crédito aplicado del 50%» | Tasa | Sí | No |
| Fijo | 0.265, 0.30, 0.53, 0.50, 1.60, 0.304, 0.25, 0.09, 0.08, 0.07, 0.06 | IEPS | Tasa | Sí | Sí |
| Fijo | 0.03, 0.00 | IEPS | Tasa | Sí | No |
| Rango | 0.000000 a 72.160500 | IEPS | **Cuota** | Sí | Sí |
| Rango | 0.000000 a 0.350000 | ISR | Tasa | No | Sí |

Lo que dice la ley detrás de cada tasa:

**IVA 16 %.** «El impuesto se calculará aplicando a los valores que señala esta Ley, la tasa del 16%» [LIVA, art. 1, párr.
segundo]. Se traslada «en forma expresa y por separado» [LIVA, art. 1, párr. tercero].

**IVA 0 %.** Se aplica a los actos del art. 2-A, por ejemplo alimentos y medicinas, con excepciones [LIVA, art. 2-A, fr. I].

**IVA exento.** Por ejemplo, el transporte público terrestre de personas «exclusivamente en áreas urbanas, suburbanas o en
zonas metropolitanas», que no incluye el contratado por plataformas digitales [LIVA, art. 15, fr. V]. En el XML se ve así:
`TipoFactor="Exento"`, con Base y sin TasaOCuota ni Importe [Guía, Apéndice 7, pregunta 13, p. 81].

**IVA 8 % (región fronteriza).**

- En el catálogo es la fila «IVA Crédito aplicado del 50%» [catXLS].
- El decreto que la sostiene se prorrogó: la región norte y la región sur están «vigente[s] hasta el 31 de diciembre de 2026»
  [DEC-FRONT, artículos Primero y Segundo, leídos con resumidor].
- Hoy es 29-11-2026. **Que el 8 % siga en 2027 está por confirmar.** Hay una iniciativa en la Cámara (Gaceta del 06-10-2026)
  para extenderlo a 2030, sin decreto publicado al cotejo.
- El artículo del decreto original (DOF 31-12-2018) que fija el crédito del 50 % está **por confirmar**: no se cotejó.

**IVA en vuelos internacionales.**

- En la transportación aérea internacional «se considera que únicamente se presta el 25% del servicio en territorio
  nacional» [LIVA, art. 16, párr. tercero]. Lo mismo vale para las poblaciones de la franja fronteriza de 20 km.
- Por eso un boleto internacional puede traer un Traslado de IVA 16 % cuya Base es una cuarta parte de la tarifa. No es un
  error.
- Cómo lo expresa cada aerolínea en el XML está **por confirmar**.

**IEPS por tasa.** Las tasas de 2026 que importan en viáticos [LIEPS, art. 2, fr. I y II]:

- Bebidas con contenido alcohólico: 26.5 % hasta 14° G.L., 30 % de más de 14° y hasta 20° G.L., 53 % de más de 20° G.L.
- Bebidas energetizantes: 25 %.
- Alimentos no básicos con 275 kcal o más por 100 g: 8 %.
- Telecomunicaciones: 3 %.
- Cigarros: 200 %, más una cuota por cigarro.
- Juegos con apuestas: 50 %.
- Videojuegos violentos: 8 %.

**IEPS por cuota** (pesos por litro).

- Combustibles automotrices en 2026: gasolina menor a 91 octanos, $6.7001; mayor o igual a 91, $5.6579; diésel, $7.3634
  [LIEPS, art. 2, fr. I, inciso D, actualizadas por acuerdo DOF 22-12-2025].
- Bebidas saborizadas: $3.0818 por litro con azúcares añadidos y $1.5000 con edulcorantes [LIEPS, art. 2, fr. I, inciso G].
- Los estímulos semanales que reducen el IEPS de los combustibles no se revisaron (**por confirmar**). No cambian lo que
  la app lee.

**Cuándo el IEPS se desglosa al comprador.**

- Por regla general, el comprobante se expide **sin** trasladar el IEPS en forma expresa y por separado.
- La excepción son los bienes de los incisos A, D, F, G, I y J (alcohol, combustibles, energetizantes, saborizadas,
  plaguicidas, alimentos calóricos), y solo si el adquirente es a su vez contribuyente del IEPS por esos bienes y lo
  solicita [LIEPS, art. 19, fr. II; CFF, art. 29-A, fr. VII, inciso a, párr. segundo].
- En un viático, la gasolina, el alcohol o la botana vienen normalmente **con el IEPS metido en el precio**: la factura solo
  muestra el IVA.
- Cuando sí se desglosa, el IEPS forma parte de la base del IVA. El ejemplo de la Guía da un IEPS 8 % de $1,200 sobre
  $15,000 y un IVA 16 % sobre $16,200 [Guía, p. 37; LIVA, art. 18].

**IEPS por cuota: qué es la Base.** El rango de la cuota llega a 72.1605 [catXLS]. **Por confirmar:** si en un Traslado con
`TipoFactor="Cuota"` la Base es la cantidad (litros, cigarros) o un monto en pesos. La Guía no lo resuelve en las páginas
revisadas. La app **nunca** debe tratar la Base de un factor Cuota como dinero.

**Retenciones de IVA.** Son obligatorias para las personas morales que:

- Reciben servicios personales independientes o usan o gozan temporalmente bienes de personas físicas [LIVA, art. 1-A, fr.
  II, inciso a].
- Reciben autotransporte terrestre de bienes [LIVA, art. 1-A, fr. II, inciso c].
- Reciben servicios de comisionistas personas físicas [LIVA, art. 1-A, fr. II, inciso d].
- Adquieren bienes o servicios de residentes en el extranjero sin establecimiento [LIVA, art. 1-A, fr. III].

El Reglamento las reduce:

- **Dos terceras partes** del IVA a personas físicas por servicios personales independientes, comisión o arrendamiento
  [RLIVA, art. 3, fr. I].
- **4 %** del valor en autotransporte terrestre de bienes [RLIVA, art. 3, fr. II].

La Guía ilustra la retención de 2/3 sobre $15,000 de servicios contables: $15,000 × 16 % ÷ 3 × 2 = $1,600.00
[Guía, p. 36]. La retención del 6 % por subcontratación salió de la ley: la fracción IV del art. 1-A se derogó el 23-04-2021
[LIVA, art. 1-A].

**Retenciones de ISR que una persona moral hace como pago provisional**

- 10 % a personas físicas que le prestan servicios profesionales [LISR, art. 106, penúltimo párrafo].
- 10 % a personas físicas que le otorgan el uso o goce de inmuebles [LISR, art. 116, párr. tercero].
- **1.25 %** a personas físicas en el Régimen Simplificado de Confianza (RESICO) por actividades empresariales,
  profesionales o arrendamiento, «sin considerar el impuesto al valor agregado» [LISR, art. 113-J]. La excepción es la
  agricultura, ganadería, silvicultura y pesca exentas [RMF26, regla 3.13.26].

En el XML, ISR solo existe como retención [catXLS, c_Impuesto].

### 1.4 ObjetoImp: solo existe en 4.0

`Concepto@ObjetoImp` es requerido en 4.0 [XSD40]. El catálogo vigente tiene ocho claves [catXLS, hoja c_ObjetoImp]. Las
descripciones son literales del SAT:

| Clave | Descripción | Vigente desde |
|---|---|---|
| 01 | No objeto de impuesto. | 2022-01-01 |
| 02 | Sí objeto de impuesto. | 2022-01-01 |
| 03 | Sí objeto del impuesto y no obligado al desglose. | 2022-01-01 |
| 04 | Sí objeto del impuesto y no causa impuesto. | 2022-10-07 (serie 44841) |
| 05 | Sí objeto del impuesto, IVA crédito PODEBI. | 2023-12-08 (serie 45266) |
| 06 | Sí objeto del IVA, No traslado IVA. | 2024-12-12 (serie 45639) |
| 07 | No traslado del IVA, Sí desglose IEPS. | 2024-12-12 (serie 45639) |
| 08 | No traslado del IVA, No desglose IEPS. | 2024-12-12 (serie 45639) |

La Guía solo explica 01, 02 y 03: con 02 se desglosan impuestos por concepto, con 01 y 03 no [Guía, p. 25]. **Por
confirmar** cuándo aplica cada una de 04 a 08: la Guía revisada no las detalla. La app debe guardar la clave tal cual y
tratar cualquier valor distinto de 02 como «sin IVA visible en este concepto».

### 1.5 CFDI 3.3 frente a 4.0 en estos nodos

| Punto | 3.3 [XSD33] | 4.0 [XSD40] |
|---|---|---|
| `Concepto@ObjetoImp` | No existe. «Cuando un concepto no registra un impuesto, implica que no es objeto del mismo» | Requerido (c_ObjetoImp) |
| Resumen `Traslado@Base` | **No existe** | Requerido |
| Resumen `Traslado@TasaOCuota` e `@Importe` | Requeridos, así que un exento **no** aparece en el resumen | Opcionales, así que un exento aparece solo con Base |
| `Receptor@RegimenFiscalReceptor` y `@DomicilioFiscalReceptor` | No existen | Requeridos |
| `Comprobante@Exportacion` | No existe | Requerido (c_Exportacion) |
| Namespace | `http://www.sat.gob.mx/cfd/3` | `http://www.sat.gob.mx/cfd/4` |

El resto de la estructura es igual en los dos: Traslados y Retenciones por concepto, resumen de Retenciones con solo
Impuesto e Importe, y los totales.

Una factura 3.3 en un viático de hoy sería **vieja**: desde el 1 de abril de 2023 solo se puede emitir 4.0. El dato viene
de [EY-33] (apoyo); la regla transitoria de la RMF 2023 está **por confirmar** en su fuente primaria.

### 1.6 Descuento y la ecuación del Total

**SubTotal** es la suma de los Importe de los conceptos antes de descuentos e impuestos, redondeada [Guía, p. 8].

**Descuento** del comprobante:

- Es el redondeo de la suma de los Descuento de los conceptos y debe ser menor o igual que SubTotal.
- Existe solo si algún concepto lo trae [Guía, p. 8 y 9].
- Los descuentos «no se deben registrar de manera global, se registran por cada uno de los conceptos» [Guía, p. 24].

**Total** es «la suma del subtotal, menos los descuentos aplicables, más las contribuciones recibidas (impuestos trasladados
federales o locales, derechos…) menos los impuestos retenidos federales y/o locales» [Guía, p. 10; XSD40,
`Comprobante@Total`]. Por eso, con el complemento de impuestos locales:

```
Total = SubTotal − Descuento
      + TotalImpuestosTrasladados − TotalImpuestosRetenidos
      + implocal:TotaldeTraslados − implocal:TotaldeRetenciones
```

**La Base del impuesto en un concepto con descuento** es Importe − Descuento. Así lo hacen los fixtures de la sección 6.
**Por confirmar:** la Guía revisada no lo dice con esas palabras en el campo Base («la determinación de la base se realiza de
acuerdo con las disposiciones fiscales vigentes», [XSD40]).

**Redondeo**

- Se calcula con hasta 6 decimales y se redondea al final, a los 2 de MXN.
- El redondeo del Importe de los conceptos se aplica en SubTotal, el de los descuentos en Descuento y el de los impuestos
  en el resumen, agrupado por Impuesto, TipoFactor y TasaOCuota [Guía, Apéndice 7, preguntas 37 a 39, p. 89 y 90].
- Los límites de tolerancia se calculan truncando el inferior y redondeando hacia arriba el superior [Guía, p. 91].

**Para la app.** El PAC ya valida estas sumas al timbrar. Un CFDI timbrado que «no cuadra» debería ser imposible. Si la app
encuentra una diferencia de más de un centavo, es una señal informativa, no una regla con pantalla propia.

---

## 2. Impuestos locales: el complemento Impuestos Locales

### 2.1 Estructura y namespace [IMPLOCAL]

- Namespace: **`http://www.sat.gob.mx/implocal`**. Elemento raíz: `implocal:ImpuestosLocales`, dentro de
  `cfdi:Complemento`.
- Atributos de la raíz, todos requeridos: `version` fijo «1.0», `TotaldeRetenciones` y `TotaldeTraslados` (decimales a 2).
- Hijos, en una secuencia que se puede repetir sin límite:
  - `implocal:RetencionesLocales`, opcional: `ImpLocRetenido` (texto libre), `TasadeRetencion` (decimal a 2,
    «Porcentaje») e `Importe` (decimal a 2).
  - `implocal:TrasladosLocales`, opcional: `ImpLocTrasladado` (texto libre), `TasadeTraslado` (decimal a 2,
    «Porcentaje») e `Importe` (decimal a 2).
- Su uso para impuestos locales lo ordena [PF40, pregunta 8], con fundamento en el CFF, art. 29, párr. segundo, fr. III, y
  en la regla 2.7.1.8 [RMF26, regla 2.7.1.8: los complementos que el SAT publique son obligatorios para quien le apliquen,
  treinta días naturales después de publicados].

**Lo que importa al leerlo**

- `ImpLocTrasladado` es **texto libre**: no hay catálogo [IMPLOCAL].
- `TasadeTraslado` es un «porcentaje» con 2 decimales. Unos emisores escriben `3.00` y otros `0.03` (práctica observada,
  **por confirmar**; el esquema no lo impide).
- La app debe **fiarse del `Importe`** y nunca recalcular desde la tasa.
- Los totales del complemento **sí suman al Total** del CFDI [Guía, p. 10].

### 2.2 El Impuesto sobre Hospedaje (ISH)

Lo cobra cada estado. Única fuente primaria cotejada:

- **Ciudad de México.** 3.5 % para hoteles, hostales, moteles, tiempo compartido y áreas de pernoctación; 5 % para
  departamentos y casas cuando cobra un intermediario, promotor o facilitador [CFCDMX, arts. 162 y 164].
  - El impuesto se causa sobre «el total del valor de las contraprestaciones», incluidos depósitos y anticipos
    [CFCDMX, arts. 163 y 164].
  - Si el hotel incluye transportación o comida y no las desglosa, se entiende que todo es hospedaje [CFCDMX, art. 163,
    párr. segundo].
  - **Por confirmar:** que la tasa no haya cambiado después del 27-12-2022, la fecha de última reforma que declara la copia.

Tasas de los demás estados en 2026. Vienen de una sola fuente, [ISH-tabla] (**apoyo, por confirmar** en el código o la ley
de hacienda de cada estado):

| Estado | Tasa | Estado | Tasa |
|---|---|---|---|
| Aguascalientes | 3 % | Morelos | 3.75 % |
| Baja California | 5 % (7 % moteles) | Nayarit | 5 % |
| Baja California Sur | 4 % | Nuevo León | 3 % |
| Campeche | 2 % | Oaxaca | 3 % |
| Chiapas | 2 % | Puebla | 3 % |
| Chihuahua | 4 % | Querétaro | 3.5 % (5 % plataformas) |
| Ciudad de México | 3.5 % (5 % plataformas) | Quintana Roo | 5 % (6 % plataformas) |
| Coahuila | 3 % | San Luis Potosí | 4 % |
| Colima | 3 % | Sinaloa | 3 % |
| Durango | 3 % | Sonora | 3 % |
| Estado de México | 4 % (2 % estancias de más de 15 días) | Tabasco | 3 % |
| Guanajuato | 4 % | Tamaulipas | 3 % |
| Guerrero | 4 % | Tlaxcala | 2 % |
| Hidalgo | 2.5 % | Veracruz | 2 % |
| Jalisco | 4 % | Yucatán | 4.5 % |
| Michoacán | 3 % | Zacatecas | 3 % |

Otras fuentes de apoyo no coinciden en Jalisco y Quintana Roo. La app no necesita la tabla: lee el `Importe` que trae la
factura. La tabla solo serviría para un aviso de «tasa rara», que **no** se recomienda.

**Cómo lo nombran los hoteles en `ImpLocTrasladado`.** Es texto libre, así que no hay una forma oficial. Variantes que se
esperan («ISH», «IMPUESTO SOBRE HOSPEDAJE», «Impuesto Hospedaje», «ISH 3.5%», «IMP. HOSPEDAJE»): **por confirmar con
facturas reales**. Para la app:

- Se guarda el nombre tal cual.
- Una etiqueta derivada `is_lodging_tax` se calcula sin distinguir mayúsculas ni acentos, con el patrón
  `hosped|\bISH\b`, solo para agrupar en la vista y el CSV, nunca para decidir.

**El IVA y el ISH.**

- **Por confirmar** si el IVA debe calcularse sobre la habitación más el ISH. La LIVA, art. 18, incluye en el valor del
  servicio las cantidades que se cobren «por otros impuestos».
- La práctica que se asume en el fixture: IVA solo sobre la habitación, ISH solo sobre la habitación.
- La app no debe asumir ninguna de las dos: lee lo que trae el XML.

**ISH fuera del complemento.** Hay hoteles que lo meten como un concepto más, con ObjetoImp 01, o lo omiten. Práctica
posible, **por confirmar**.

### 2.3 Otros impuestos locales que aparecen

Todo lo de este apartado está **por confirmar** en la ley de cada estado:

- **Cedular** en algunos estados, como retención local sobre honorarios o arrendamiento, en `RetencionesLocales`. Ejemplo
  conocido: Guanajuato.
- **Cinco al millar** y derechos de supervisión en obra pública, como retenciones locales. Raro en viáticos.
- **Impuesto a la venta final de bebidas alcohólicas** en la CDMX [CFCDMX, art. 164 Bis]. Cómo se expresa en el CFDI de un
  restaurante está por confirmar.

Para la app basta guardar cada línea de `TrasladosLocales` y `RetencionesLocales` con su nombre, su tasa y su importe.

---

## 3. Complementos que importan en viáticos

| Complemento | Namespace | Dónde va | Qué trae | ¿Cambia el Total? |
|---|---|---|---|---|
| **Impuestos Locales** | `http://www.sat.gob.mx/implocal` | `cfdi:Complemento` | Sección 2 | **Sí**, suma o resta [Guía, p. 10] |
| **Aerolíneas** | `http://www.sat.gob.mx/aerolineas` | `cfdi:Complemento` | `Version` = 1.0; `TUA` requerido; `OtrosCargos` opcional con `TotalCargos` y uno o más `Cargo` (`CodigoCargo` de 1 a 8 caracteres, «según el catálogo de la IATA», e `Importe` a 6 decimales) [AERO] | **No**: es informativo. La factura ya lleva el total, TUA y cargos incluidos [FAQ-Compl, Aerolíneas, pregunta 2] |
| **Consumo de Combustibles 1.1** | `http://www.sat.gob.mx/ConsumoDeCombustibles11` | `cfdi:Complemento` | Monedero, fecha, RFC y clave de la estación, tipo y litros, folio de operación, precio, importe e impuestos determinados (IVA o IEPS) [CCOMB] | No aplica al empleado: va en el CFDI **de egresos** que el emisor del monedero da a la gasolinera [RMF26, regla 3.3.1.10, fr. IV] |
| **Estado de Cuenta de Combustibles 1.2** | `http://www.sat.gob.mx/EstadoDeCuentaCombustible12` | `cfdi:Complemento` | Por carga: monedero, fecha, RFC y clave de la estación, litros, tipo, precio, importe y traslados (IVA o IEPS) [ECC] | Lo recibe **la empresa** del emisor del monedero y ampara la deducción del combustible [RMF26, reglas 3.3.1.7 y 3.3.1.10, fr. III] |
| **Complemento Concepto de Hidrocarburos y Petrolíferos** (2026) | **Por confirmar** | Dentro de `Concepto/ComplementoConcepto`, **por confirmar** | Permiso de la CNE y tipo de combustible ([HIDRO-blog], apoyo) | **Por confirmar**; se espera que no |
| **Recepción de Pagos 2.0** | `http://www.sat.gob.mx/Pagos20` | CFDI tipo «P» aparte | Cada pago de una factura PPD [PAGOS] | No toca la factura original |

**Aerolíneas**

- Qué quiere decir cada `CodigoCargo` (por ejemplo `YQ` o `YR`, recargos de la aerolínea): **por confirmar**. Es catálogo
  de la IATA, que no es público ni lo publica el SAT.
- La app guarda los códigos tal cual, con su importe.
- **Por confirmar** si la TUA causa IVA. En el fixture va como concepto con IVA 16 %, y eso es una suposición.

**Combustibles hoy**

1. **ClaveProdServ** [Guía, Apéndice 11, p. 111]:
   - 15101514, gasolina regular **menor a 91** octanos.
   - 15101515, premium mayor o igual a 91.
   - 15101505, diésel.

   El catálogo `c_ClaveTipoCombustible` del complemento de consumo usa «menor a 92 octanos» [FAQ-Compl]. La diferencia es
   entre catálogos distintos y la app no la necesita.
2. **Permiso en el CFDI.**
   - El CFDI de combustible debe contener «el número de permiso vigente concedido por la Comisión Nacional de Energía»
     [CFF, art. 29-A, fr. V, inciso f, adicionado DOF 07-11-2025].
   - La LISR lo pide para deducir [LISR, art. 27, fr. III, párr. segundo].
   - El dato va en `Concepto@NoIdentificacion`: permiso, guion medio y consecutivo, hasta 40 caracteres. Ejemplo de
     estación de servicio: `PL/XXXXX/EXP/ES/AAAA-…` [Guía, Apéndice 11, p. 113 a 115].
   - Desde el 24-04-2026, además, el complemento concepto de hidrocarburos (apoyo; **por confirmar** con el estándar del
     SAT).
3. **Forma de pago.** El combustible se paga con transferencia, cheque, tarjeta o monedero «aun cuando la
   contraprestación… no excedan de $2,000.00» [LISR, art. 27, fr. III, párr. segundo]. Las facilidades de la regla 3.3.1.3
   no aplican al combustible [RMF26, regla 3.3.1.3].
4. **IEPS.** Normalmente no se desglosa (sección 1.3). La base del IVA ya trae el IEPS dentro del precio.
5. **Monedero autorizado.**
   - Con monedero electrónico autorizado, la gasolinera **no** emite CFDI por la carga.
   - La deducción y el acreditamiento se hacen con el CFDI y el Estado de Cuenta de Combustibles del emisor
     [RMF26, regla 3.3.1.7].
   - Caso real para la app: un gasto de gasolina pagado con monedero **no tendrá factura propia**.

**Otros viáticos**

| Gasto | Complemento | Qué esperar en el XML |
|---|---|---|
| Hospedaje | No hay complemento federal | ClaveProdServ 90111501 «Hoteles» o 90111800 «Cuartos de hotel» [catXLS], IVA 16 % (u 8 % en frontera) y el ISH en implocal |
| Autobús foráneo | No hay complemento de pasajeros (Carta Porte es para mercancías) | 78111802 «Servicios de buses con horarios programados» [catXLS] e IVA 16 %. Solo el transporte urbano o suburbano es exento [LIVA, art. 15, fr. V] |
| Taxi o plataforma | No | 78111804 «Servicios de taxi» [catXLS]. Las plataformas pueden traer retenciones propias (LIVA, art. 18-J; no se revisó, **por confirmar**) |
| Casetas | No | 95111603 «Carretera o autopista de peaje interestatal» [catXLS] e IVA 16 % |
| Renta de auto | No | 78111808 «Alquiler de vehículos» [catXLS] e IVA 16 %. Si la arrendadora es persona física: retención 2/3 de IVA [RLIVA, art. 3, fr. I] y la del ISR que corresponda |
| Restaurante | No | 90101501 «Restaurantes» [catXLS], IVA 16 % y el IEPS de las bebidas metido en el precio [LIEPS, art. 19, fr. II] |

---

## 4. Los demás datos del CFDI que ayudan a contabilidad

### 4.1 FormaPago y los $2,000 en efectivo

**El catálogo c_FormaPago** [catXLS]:

| Clave | Forma | Clave | Forma |
|---|---|---|---|
| 01 | Efectivo | 17 | Compensación |
| 02 | Cheque nominativo | 23 | Novación |
| 03 | Transferencia electrónica | 24 | Confusión |
| 04 | Tarjeta de crédito | 25 | Remisión de deuda |
| 05 | Monedero electrónico | 26 | Prescripción o caducidad |
| 06 | Dinero electrónico | 27 | A satisfacción del acreedor |
| 08 | Vales de despensa | 28 | Tarjeta de débito |
| 12 | Dación en pago | 29 | Tarjeta de servicios |
| 13 | Pago por subrogación | 30 | Aplicación de anticipos |
| 14 | Pago por consignación | 31 | Intermediario pagos |
| 15 | Condonación | 99 | Por definir |

**Cómo se llena** [Guía, p. 6 y 7]:

- Se registra la forma de pago recibida al emitir.
- Si hay varias, se registra la de mayor monto.
- Si no se ha pagado, va 99 con PPD.

**Por qué importa**

- Para deducir, los pagos de más de $2,000.00 deben hacerse con transferencia desde cuentas a nombre del contribuyente,
  cheque nominativo de su cuenta, tarjeta de crédito, débito o servicios, o monedero autorizado [LISR, art. 27, fr. III].
- El requisito solo aplica a obligaciones que se extinguen entregando dinero [RMF26, regla 3.3.1.3].
- En viáticos, la ley no dice expresamente de quién debe ser la tarjeta, salvo en un caso: la comida que solo se acompaña
  del comprobante de transporte se deduce si se pagó «mediante tarjeta de crédito de la persona que realiza el viaje»
  [LISR, art. 28, fr. V, párr. segundo].
- **Por confirmar:** si el pago con la tarjeta personal de la persona trabajadora cumple la fr. III de la LISR para la
  empresa en el resto de los gastos.

### 4.2 MetodoPago PUE o PPD

- **PUE** se usa cuando se paga al emitir. **PPD** se usa cuando se liquida después o en parcialidades, y entonces se emite
  un CFDI con complemento de pagos por cada pago [Guía, p. 12; CFF, art. 29-A, fr. VII, incisos a y b].
- Para acreditar el IVA, debe haber sido «efectivamente pagado en el mes de que se trate» [LIVA, art. 5, fr. III].
- En la práctica, con PPD el IVA se acredita con el CFDI de pago (REP), no con la factura. La inferencia sale de la LIVA,
  art. 5, fr. III, y del CFF, art. 29-A, fr. VII, inciso b; la regla exacta que lo dice está **por confirmar**.
- En un viático lo normal es PUE. Una factura PPD es una alerta útil para contabilidad: falta el REP o el pago fue
  diferido.

### 4.3 UsoCFDI

- El esperado en viáticos es **G03 «Gastos en general»**, válido para personas morales con régimen 601, 603, 620, 622,
  623, 624 o 626, entre otros [catXLS, hoja c_UsoCFDI].
- Otros posibles:
  - G01, adquisición de mercancías.
  - I06, comunicaciones telefónicas, para un gasto de celular.
  - **S01, «Sin efectos fiscales»**: la factura no sirve para deducir, y eso es una alerta fuerte.
  - D01 a D10: son de personas físicas y no deberían llegar a una persona moral [catXLS].
- El receptor elige el uso, y debe ser compatible con su régimen según el catálogo [Guía, p. 19 y 20; CFF, art. 29-A, fr.
  IV].

### 4.4 RegimenFiscalReceptor y DomicilioFiscalReceptor (solo 4.0)

- El CFDI 4.0 exige el RFC, el nombre y el **código postal del domicilio fiscal** del receptor, y el uso
  [CFF, art. 29-A, fr. IV; XSD40, `Receptor@DomicilioFiscalReceptor` y `@RegimenFiscalReceptor`].
- El régimen sale de c_RegimenFiscal [Guía, p. 19].
- Si Humetría guarda el régimen y el CP fiscal de la empresa (el módulo Tenancy), compararlos da un aviso útil. Si no los
  guarda, se leen y se muestran.

### 4.5 Exportacion

- Requerido en 4.0 [XSD40]. En viáticos se espera **01 «No aplica»**.
- 02 exige complemento de comercio exterior [Guía, p. 11; catXLS, hoja c_Exportacion].

### 4.6 LISR, art. 28, fr. V: viáticos

Literal y resumido [LISR, art. 28, fr. V]:

**No son deducibles** los viáticos que no se destinen a hospedaje, alimentación, transporte, renta de automóviles y
kilometraje de la persona beneficiaria, ni los que se apliquen «dentro de una faja de 50 kilómetros que circunde al
establecimiento del contribuyente».

**A quién.** La persona debe tener relación de trabajo o prestar servicios profesionales.

**Comprobante.** Un comprobante fiscal en territorio nacional; en el extranjero, la documentación comprobatoria.

**Límites**

| Concepto | En el país | En el extranjero | Condición |
|---|---|---|---|
| Alimentación | $750.00 diarios por beneficiario | $1,500.00 diarios | Acompañar el comprobante de hospedaje o transporte. Si solo hay comprobante de transporte, pagar con tarjeta de crédito de quien viaja |
| Renta de auto y gastos relacionados | $850.00 diarios | $850.00 diarios | Acompañar el comprobante de hospedaje o transporte |
| Hospedaje | **Sin límite** en la ley | $3,850.00 diarios | En el extranjero, acompañar la documentación del transporte |
| Seminarios o convenciones sin desglose | Solo hasta el límite diario de alimentación | Ídem | — |

**Para la app**

- Indicadores por día contra $750 o $850 **chocarían con C-17** («Humetría no aplica los límites diarios ni la distancia
  del artículo 28»). Mostrarlos sería una **decisión del dueño**, no un default.
- El radio de 50 km no se puede evaluar: no hay datos de ubicación del gasto. Se queda fuera.
- La regla 2.7.5.3 permite reflejar los viáticos comprobados en el CFDI de nómina en vez de una constancia aparte
  [RMF26, regla 2.7.5.3; LISR, arts. 93, fr. XVII, y 99, fr. VI]. Le importa a nómina, no a esta lectura.

### 4.7 LISR, art. 28, fr. XX: restaurantes

- «El 91.5% de los consumos en restaurantes» **no** es deducible.
- La diferencia (8.5 %) se deduce solo si se pagó con tarjeta de crédito, débito o servicios, o con monedero autorizado.
- Los consumos que cumplen la fr. V (viáticos) dentro de sus límites son deducibles **al 100 %**.
- «En ningún caso los consumos en bares serán deducibles» [LISR, art. 28, fr. XX].
- El IVA acreditable sigue la proporción deducible [LIVA, art. 5, fr. I, párr. segundo].
- Cómo distinguir un bar de un restaurante por la ClaveProdServ está **por confirmar**; no se buscó la clave de bares.

### 4.8 Cuándo es acreditable el IVA (LIVA, art. 5)

[LIVA, art. 5]:

- **Fr. I.** Debe corresponder a erogaciones estrictamente indispensables, que son las deducibles para el ISR. Si la
  deducción es parcial, el IVA se acredita en la misma proporción.
- **Fr. II.** Debe estar «trasladado expresamente» y constar «por separado» en el CFDI. Un concepto con ObjetoImp 01 o 03,
  o sin nodo Impuestos, **no deja IVA acreditable visible**.
- **Fr. III.** Debe haberse pagado efectivamente en el mes (PPD, sección 4.2).
- **Fr. IV.** Si se retuvo IVA, se acredita una vez enterada la retención, en la declaración siguiente.

### 4.9 Propinas

- «Propinas. No forman parte de la base gravable del IVA», porque son parte del salario del trabajador (LFT, art. 346)
  [A7, criterio **30/IVA/N**, vigente].
- «Propinas. Constituyen un ingreso para el trabajador» [A7, criterio **35/ISR/N**].
- En el CFDI: o la propina no viene (se paga aparte), o viene como concepto sin IVA. Lo razonable es ObjetoImp 01.
  **Por confirmar:** ninguna fuente primaria fija la clave; la ObjetoImp 01 es postura de consultoras.
- **Por confirmar** si la empresa puede deducir la propina. No se encontró fuente primaria. Sin CFDI, a lo sumo es un gasto
  sin factura, que ya es un caso de C-08 y C-17.

---

## 5. Propuesta para la app

Principio: **leer todo, guardar lo que sirve, mostrar y avisar. Nada nuevo bloquea.** La ley no obliga a una herramienta de
gastos a rechazar nada de esto. Los rechazos que ya hay (receptor, tipo «I», MXN, timbrado) son reglas de producto y se
quedan.

### 5.a Qué leer y guardar por factura

Montos: `decimal(18,2)` a nivel comprobante y `decimal(18,6)` a nivel concepto. Tasas: `decimal(10,6)`, porque la cuota del
IEPS llega a 72.1605.

**Encabezado (`expense_invoices`, además de lo que ya hay)**

| Campo | Origen XML | Tipo | Nota |
|---|---|---|---|
| `cfdi_version` | `@Version` | string, «4.0» o «3.3» | — |
| `series`, `folio` | `@Serie`, `@Folio` | string nullable | Ayudan a buscar |
| `subtotal` | `@SubTotal` | decimal(18,2) | — |
| `discount` | `@Descuento` | decimal(18,2) nullable | — |
| `currency` | `@Moneda` | string | Hoy siempre MXN |
| `payment_form` | `@FormaPago` | string(2) nullable | c_FormaPago |
| `payment_method` | `@MetodoPago` | string(3) nullable | PUE o PPD |
| `cfdi_use` | `Receptor@UsoCFDI` | string(4) | — |
| `receiver_tax_regime` | `Receptor@RegimenFiscalReceptor` | string(3) nullable | Solo 4.0 |
| `receiver_postal_code` | `Receptor@DomicilioFiscalReceptor` | string(5) nullable | Solo 4.0 |
| `issuer_tax_regime` | `Emisor@RegimenFiscal` | string(3) | Distingue RESICO (626) y persona física |
| `export_code` | `@Exportacion` | string(2) nullable | Solo 4.0 |
| `issuer_postal_code` | `@LugarExpedicion` | string(5) | Sirve para ver si es zona fronteriza (informativo) |
| `total_transferred_taxes` | `Impuestos@TotalImpuestosTrasladados` | decimal(18,2) nullable | — |
| `total_withheld_taxes` | `Impuestos@TotalImpuestosRetenidos` | decimal(18,2) nullable | — |
| `local_transferred_total` | `implocal@TotaldeTraslados` | decimal(18,2) nullable | — |
| `local_withheld_total` | `implocal@TotaldeRetenciones` | decimal(18,2) nullable | — |
| `airline_tua` | `aerolineas@TUA` | decimal(18,6) nullable | Informativo |
| `airline_other_charges_total` | `aerolineas:OtrosCargos@TotalCargos` | decimal(18,6) nullable | Informativo |
| `stamped_at` | `tfd:TimbreFiscalDigital@FechaTimbrado` | timestampTz | Solo si ya no se guarda |

**Desglose de impuestos (`expense_invoice_taxes`, una fila por línea)**

| Campo | Tipo | Valores |
|---|---|---|
| `expense_invoice_id` | FK | — |
| `scope` | enum | `summary` (resumen del comprobante), `concept`, `local` |
| `concept_index` | int nullable | Posición del concepto cuando `scope = concept` |
| `kind` | enum | `transferred`, `withheld` |
| `tax` | enum | `isr` (001), `iva` (002), `ieps` (003), `local` |
| `factor` | enum nullable | `rate` (Tasa), `fee` (Cuota), `exempt` (Exento); nulo en retenciones de resumen y en locales |
| `rate` | decimal(10,6) nullable | TasaOCuota tal cual. En local, `TasadeTraslado` o `TasadeRetencion` tal cual, sin normalizar |
| `base` | decimal(18,6) nullable | Nula en retenciones de resumen y en 3.3. **Si `factor = fee`, no es dinero** |
| `amount` | decimal(18,6) nullable | Nula si es exento |
| `local_name` | string nullable | `ImpLocTrasladado` o `ImpLocRetenido` literal |

**Conceptos (`expense_invoice_items`, además de ClaveProdServ e Importe)**

| Campo | Tipo |
|---|---|
| `description` | string(1000) |
| `quantity` | decimal(18,6) |
| `unit_code` | string |
| `unit_value` | decimal(18,6) |
| `discount` | decimal(18,6) nullable |
| `tax_object` | string(2) nullable (ObjetoImp) |
| `identification` | string(100) nullable (NoIdentificacion; el permiso de la gasolinera) |

**Cargos de aerolínea (`expense_invoice_airline_charges`)**: `code` string(8) y `amount` decimal(18,6).

**Por qué se guardan ambos niveles de impuestos**

- El resumen (`summary`) es la verdad contable de los traslados: ya está agrupado y redondeado.
- El nivel concepto es el único que da la **tasa de las retenciones** y permite mostrar qué concepto llevó qué.

**Derivados que se calculan al leer y se guardan, sin lógica fiscal**

| Derivado | Cómo se obtiene |
|---|---|
| `iva_16_base` y `iva_16_amount` | Resumen IVA, Tasa, 0.160000 |
| `iva_8_base` y `iva_8_amount` | Resumen IVA, Tasa, 0.080000 |
| `iva_0_base` | Resumen IVA, Tasa, 0.000000 |
| `iva_exempt_base` | Resumen IVA, Exento. En 3.3, suma de los conceptos exentos, porque el resumen no lo trae |
| `ieps_amount` | Suma de traslados IEPS del resumen |
| `isr_withheld`, `iva_withheld`, `ieps_withheld` | Retenciones del resumen |
| `local_lodging_tax` | Suma de los traslados locales con `is_lodging_tax` |
| `non_object_amount` | Suma del Importe de los conceptos con ObjetoImp distinto de 02 y sin Impuestos. En 3.3, conceptos sin nodo Impuestos |
| `tip_amount_guess` | Conceptos con ObjetoImp 01 cuya descripción coincide con `propina` (sin acentos, sin distinguir mayúsculas). Informativo |

### 5.b Avisos a contabilidad (informativos, nunca bloquean)

Cada aviso trae su texto en es-MX en el panel de revisión y una columna en el CSV.

| # | Aviso | Condición | Fundamento |
|---|---|---|---|
| A1 | «Pagado en efectivo por más de $2,000: no sería deducible» | `payment_form = 01` y Total > 2000.00 | LISR, art. 27, fr. III |
| A2 | «Combustible pagado en efectivo: no sería deducible a ningún monto» | Algún concepto 15101514, 15101515 o 15101505 y `payment_form = 01` | LISR, art. 27, fr. III, párr. segundo |
| A3 | «Combustible sin número de permiso en la factura» | Concepto de combustible con `identification` vacío o que no empieza con `PL/` | CFF, art. 29-A, fr. V, inciso f; Guía, Apéndice 11 |
| A4 | «Factura en parcialidades o diferida (PPD): el IVA se acredita con el comprobante de pago» | `payment_method = PPD` o `payment_form = 99` | LIVA, art. 5, fr. III; CFF, art. 29-A, fr. VII, inciso b |
| A5 | «Uso del CFDI distinto de G03» y, para S01, «Factura sin efectos fiscales» | `cfdi_use` distinto de G03 | catXLS, c_UsoCFDI |
| A6 | «La factura trae retenciones: la empresa debe enterarlas y el reembolso es el Total, no el subtotal más el IVA» | `total_withheld_taxes` o `local_withheld_total` mayor que 0 | LIVA, art. 1-A; RLIVA, art. 3; LISR, arts. 106, 116 y 113-J |
| A7 | «Emisor en RESICO: una persona moral debía retenerle el 1.25 % de ISR» | `issuer_tax_regime = 626` y sin retención de ISR | LISR, art. 113-J (salvo la RMF26, regla 3.13.26) |
| A8 | «Sin IVA desglosado: no hay IVA acreditable en esta factura» | Ningún traslado de IVA con importe mayor que 0 y algún concepto distinto de 02 o sin Impuestos | LIVA, art. 5, fr. II |
| A9 | «IVA de 8 % (frontera)», más «fuera de la vigencia del estímulo» si la fecha es posterior al 31-12-2026 sin prórroga | Traslado IVA a 0.080000 | catXLS; DEC-FRONT |
| A10 | «Hospedaje sin impuesto sobre hospedaje en la factura» | Concepto de hospedaje (prefijo 901115 o 901118, criterio C-18) y sin traslado local de hospedaje | CFCDMX, arts. 162 a 164 (en la CDMX); por estado, por confirmar |
| A11 | «Consumo en restaurante: fuera de viáticos solo se deduce el 8.5 % y con tarjeta» | Concepto 90101501 o de la familia 901015 y forma de pago | LISR, art. 28, fr. XX. **Decisión del dueño** si se muestra; ver C-17 |
| A12 | «Propina incluida en la factura (no causa IVA)» | `tip_amount_guess` mayor que 0 | A7, 30/IVA/N |
| A13 | «Factura versión 3.3» | `cfdi_version = 3.3` | EY-33 (apoyo) |
| A14 | «Régimen o CP fiscal del receptor distinto al de la empresa» | Compara con los datos de Tenancy, si existen | CFF, art. 29-A, fr. IV |
| A15 | «Las sumas no cuadran» | La ecuación de la sección 1.6 difiere en más de $0.01 | Guía, p. 10. No debería ocurrir: el PAC ya lo valida |
| A16 | «Boleto con TUA y cargos (informativo)» | Hay complemento de aerolíneas | AERO |

**Qué no se hace**

- No se recalculan impuestos desde la tasa.
- No se aplican los $750 y $850 diarios sin decisión del dueño (C-17).
- No se evalúa el radio de 50 km.
- No se valida la tasa del ISH por estado.
- No se bloquea nada nuevo.

### 5.c Columnas del CSV de exportación

Una fila por factura (o por partida, si el CSV actual es por partida; en ese caso las columnas de la factura se repiten):

`UUID`, `Versión CFDI`, `Fecha`, `Serie`, `Folio`, `RFC emisor`, `Nombre emisor`, `Régimen emisor`, `Uso CFDI`,
`Forma de pago`, `Método de pago`, `Moneda`, `Subtotal`, `Descuento`, `Base IVA 16 %`, `IVA 16 %`, `Base IVA 8 %`,
`IVA 8 %`, `Base IVA 0 %`, `Base exenta`, `No objeto de impuesto`, `IEPS trasladado`, `Total trasladados federales`,
`ISR retenido`, `IVA retenido`, `IEPS retenido`, `Total retenidos federales`, `Impuesto sobre hospedaje`,
`Otros traslados locales`, `Retenciones locales`, `TUA`, `Otros cargos aerolínea`, `Propina detectada`,
`Permiso combustible`, `Total`, `Avisos` (las claves A1 a A16, separadas por `;`).

Las columnas de importe van con punto decimal y dos decimales, sin separador de miles. Si una columna fija no basta (otra
tasa de IEPS o una cuota), sale una fila «otros» con el desglose crudo en `Otros impuestos (detalle)`.

### 5.d Casos borde

1. **Varios conceptos con tasas distintas** (16 % y 0 %, u 8 % y 0 %). El resumen trae una línea por tasa [Guía, p. 39].
   Se leen todas, no solo la primera. Fixture 5.
2. **Un concepto con IEPS e IVA.** Son dos Traslados en el mismo concepto, y la base del IVA incluye el IEPS [Guía, p. 37].
3. **Conceptos exentos.** En el concepto hay Traslado con `TipoFactor = Exento`, Base y nada más [Guía, p. 81]. En el
   resumen 4.0 aparece solo con Base; **en 3.3 no aparece**, así que hay que sumarlo desde los conceptos.
4. **Sin nodo Impuestos.** Pasa con todos los conceptos ObjetoImp 01, 03 u 04 a 08, o en 3.3 sin impuestos. Entonces
   Total = SubTotal − Descuento (+ locales). Es válido; da el aviso A8.
5. **Retenciones de resumen sin tasa.** La tasa se toma de los conceptos. Si hay dos tasas del mismo impuesto, el resumen
   las junta.
6. **Factor Cuota.** La Base puede no ser dinero (sección 1.3). Se guarda y no se suma a ninguna columna de base.
7. **implocal con traslados en cero, o con solo retenciones.** `TotaldeTraslados = 0.00` es válido [IMPLOCAL]: se guarda tal
   cual.
8. **implocal ausente en un hotel.** Aviso A10. El ISH puede venir como concepto con ObjetoImp 01 (práctica, por
   confirmar), y entonces entra en «No objeto de impuesto».
9. **Descuentos.** Base = Importe − Descuento. El Descuento del comprobante es la suma de los de los conceptos. Si ningún
   concepto trae descuento, el atributo no existe: es nulo, no cero.
10. **Redondeo.** Se compara a nivel comprobante con 2 decimales y una tolerancia de $0.01 por cada línea del resumen. Los
    valores de concepto con 6 decimales no se redondean al guardar.
11. **Retención 2/3 de IVA.** TasaOCuota puede venir como 0.106666 o 0.106667. Las dos son válidas dentro del rango
    [catXLS]. No se compara la tasa; se usa el Importe.
12. **Vuelo internacional.** Base del IVA igual al 25 % de la tarifa [LIVA, art. 16]. Es normal; no se avisa.
13. **Combustible con monedero.** No hay CFDI por carga [RMF26, regla 3.3.1.7]. La partida va sin factura, o la empresa
    concilia el estado de cuenta del emisor. Es una decisión de producto.
14. **Varias formas de pago.** El CFDI solo trae la de mayor monto [Guía, p. 6]. El aviso A1 puede no saltar aunque una
    parte se haya pagado en efectivo.

---

## 6. Fixtures de prueba

Datos inventados que no corresponden a contribuyentes reales. Los RFC tienen formato válido y la empresa receptora es la
misma en los cinco, para que la app no los rechace.

- **Receptor** (la empresa de prueba): RFC `EDE200101AB1`, Nombre `EMPRESA DEMO`, `RegimenFiscalReceptor="601"`,
  `DomicilioFiscalReceptor="06600"`, `UsoCFDI="G03"`.
- **Comunes:** `Version="4.0"`, `TipoDeComprobante="I"`, `Moneda="MXN"`, `Exportacion="01"`, `MetodoPago="PUE"`, salvo que
  se diga otra cosa. Cada uno lleva su `tfd:TimbreFiscalDigital` con un UUID v4 inventado.

Los montos se calcularon con `Decimal`: 6 decimales en el concepto y 2 en el resumen [Guía, p. 89 y 90]. Para cada uno se
comprobó Total = SubTotal − Descuento + Trasladados − Retenidos + locales trasladados − locales retenidos.

### F1. Hotel en la CDMX: IVA 16 % e ISH 3.5 %

- Emisor `HFI150301AB2` «HOTEL FICTICIO CENTRO», régimen 601, `LugarExpedicion="06000"`, `FormaPago="04"`.
- Suposición: IVA solo sobre la habitación (sección 2.2, por confirmar).

| # | ClaveProdServ | Descripción | Cant. | ValorUnitario | Importe | ObjetoImp | Traslado IVA |
|---|---|---|---|---|---|---|---|
| 1 | 90111800 | Hospedaje, 2 noches | 2 | 1800.00 | 3600.00 | 02 | Base 3600.000000, Tasa 0.160000, Importe 576.000000 |
| 2 | 90101501 | Desayuno | 1 | 220.00 | 220.00 | 02 | Base 220.000000, Tasa 0.160000, Importe 35.200000 |

- Resumen: `Traslado Base="3820.00" Impuesto="002" TipoFactor="Tasa" TasaOCuota="0.160000" Importe="611.20"`,
  `TotalImpuestosTrasladados="611.20"`.
- implocal: `<implocal:ImpuestosLocales version="1.0" TotaldeRetenciones="0.00" TotaldeTraslados="126.00">` con
  `<implocal:TrasladosLocales ImpLocTrasladado="ISH" TasadeTraslado="3.50" Importe="126.00"/>`. 3600 × 3.5 % = 126.00, sobre
  la habitación solamente (CFCDMX, art. 164).
- **SubTotal 3820.00 · Descuento: no existe · Total 4557.20** (3820.00 + 611.20 + 126.00).
- Variante para probar: la misma factura con `TasadeTraslado="0.03"` y el mismo Importe. La app debe leer igual el
  importe.

### F2. Vuelo nacional con TUA y otros cargos

- Emisor `AFI090101CD3` «AEROLINEA FICTICIA», régimen 601, `FormaPago="04"`.
- Suposición: la TUA lleva IVA 16 % (por confirmar).

| # | ClaveProdServ | Descripción | Importe | Traslado IVA 16 % |
|---|---|---|---|---|
| 1 | 78111502 | Tarifa MEX–MTY | 2100.00 | Base 2100.000000, Importe 336.000000 |
| 2 | 78111502 | TUA | 520.00 | Base 520.000000, Importe 83.200000 |
| 3 | 78111502 | Cargo por combustible | 150.00 | Base 150.000000, Importe 24.000000 |

- Resumen: IVA 0.160000, Base 2770.00, Importe 443.20.
- Complemento: `<aerolineas:Aerolineas Version="1.0" TUA="520.00"><aerolineas:OtrosCargos TotalCargos="150.00"><aerolineas:Cargo CodigoCargo="YQ" Importe="150.00"/></aerolineas:OtrosCargos></aerolineas:Aerolineas>`.
- **SubTotal 2770.00 · Total 3213.20.** El complemento **no** se suma al Total: ya está dentro de los conceptos
  [FAQ-Compl].

### F3. Restaurante con propina (dos variantes)

- Emisor `RFI180505EF4` «RESTAURANTE FICTICIO», régimen 601, `FormaPago="04"`.

**F3-A. Propina dentro del CFDI**

| # | ClaveProdServ | Descripción | Importe | ObjetoImp | Impuestos |
|---|---|---|---|---|---|
| 1 | 90101501 | Consumo de alimentos | 1250.00 | 02 | IVA 16 %: Base 1250.000000, Importe 200.000000 |
| 2 | 90101501 | Propina | 150.00 | 01 | Sin nodo Impuestos |

- Resumen: IVA 0.160000, Base 1250.00, Importe 200.00.
- **SubTotal 1400.00 · Total 1600.00.** `non_object_amount = 150.00`, `tip_amount_guess = 150.00`, aviso A12.

**F3-B. Propina fuera del CFDI**

- Solo el concepto 1. **SubTotal 1250.00 · Total 1450.00.**
- La propina de $150.00 se comprueba como gasto sin factura, con su ticket (C-08 y C-17).

### F4. Gasolina con tarjeta

- Emisor `GFI120808GH5` «GASOLINERA FICTICIA», régimen 601, `FormaPago="28"` (tarjeta de débito).
- El IEPS no se desglosa (LIEPS, art. 19, fr. II): está dentro del ValorUnitario.

| # | ClaveProdServ | NoIdentificacion | Descripción | Cant. | Unidad | ValorUnitario | Importe | IVA 16 % |
|---|---|---|---|---|---|---|---|---|
| 1 | 15101515 | `PL/00000/EXP/ES/2015-000123` | Gasolina premium | 40.000 | LTR | 21.551724 | 862.068960 | Base 862.068960, Importe 137.931034 |

- Resumen: IVA 0.160000, Base 862.07, Importe 137.93.
- **SubTotal 862.07 · Total 1000.00.** Prueba el redondeo de 6 decimales a 2 (Guía, p. 90).
- Variantes:
  - (a) La misma con `FormaPago="01"`: aviso A2 aunque sean $1,000.
  - (b) Sin `NoIdentificacion`: aviso A3.
  - (c) **Por confirmar**, cuando se conozca el XSD: la misma con el complemento concepto de hidrocarburos, para comprobar
    que el lector lo tolera.

### F5. Honorarios con retenciones, y frontera al 8 %

**F5-A. Capacitación dada por una persona física**

- Emisor `FIFP800101IJ6`, nombre inventado «INSTRUCTOR FICTICIO», régimen 612, `FormaPago="03"`.

| # | ClaveProdServ | Descripción | Importe | Traslado | Retenciones |
|---|---|---|---|---|---|
| 1 | 86101705 | Curso de capacitación | 3000.00 | IVA 0.160000: Base 3000.000000, Importe 480.000000 | ISR 0.100000: Base 3000.000000, Importe 300.000000. IVA 0.106666: Base 3000.000000, Importe 319.998000 |

- Resumen: Traslado IVA 0.160000, Base 3000.00, Importe 480.00. Retenciones `Impuesto="001" Importe="300.00"` e
  `Impuesto="002" Importe="320.00"`. `TotalImpuestosTrasladados="480.00"`, `TotalImpuestosRetenidos="620.00"`.
- **SubTotal 3000.00 · Total 2860.00** (3000 + 480 − 300 − 320). Con TasaOCuota 0.106667 el resultado es el mismo,
  320.001000, que redondea a 320.00. Aviso A6.
- La empresa paga $2,860.00 y entera $620.00. Si la persona trabajadora pagó $3,480.00 de su bolsillo, la diferencia es
  justo lo que contabilidad debe resolver.

**F5-B. Restaurante en zona fronteriza: 8 %, 0 % y descuento**

- Emisor `RFF190101KL7` «RESTAURANTE FRONTERA FICTICIO», régimen 601, `LugarExpedicion="32000"`, `FormaPago="04"`.

| # | ClaveProdServ | Descripción | Importe | Descuento | Traslado IVA |
|---|---|---|---|---|---|
| 1 | 90101501 | Consumo de alimentos | 1000.00 | 100.00 | 0.080000: Base 900.000000, Importe 72.000000 |
| 2 | 50181900 | Pan para llevar | 50.00 | — | 0.000000: Base 50.000000, Importe 0.000000 |

- Resumen, dos líneas: (IVA, Tasa, 0.080000, Base 900.00, Importe 72.00) y (IVA, Tasa, 0.000000, Base 50.00, Importe
  0.00). `TotalImpuestosTrasladados="72.00"`.
- **SubTotal 1050.00 · Descuento 100.00 · Total 1022.00.** Aviso A9.
- Con fecha de 2027 sin prórroga, además «fuera de vigencia».

---

## 7. Por confirmar

1. Que la cuarta modificación de la RMF 2026 (DOF 30-10-2026) no cambie las reglas 2.7.1.8, 3.3.1.3, 3.3.1.7, 3.3.1.10,
   3.13.26 y 2.7.5.3.
2. La vigencia del IVA 8 % fronterizo después del 31-12-2026, y el artículo del decreto de 2018 que da el crédito del 50 %.
   También el texto literal de [DEC-FRONT], leído con resumidor.
3. El significado y el uso de ObjetoImp 04 a 08.
4. Qué es la `Base` cuando `TipoFactor = Cuota` (IEPS).
5. Cómo expresan las aerolíneas el 25 % de IVA en vuelos internacionales; si la TUA causa IVA; el catálogo IATA de
   `CodigoCargo`.
6. El namespace, el XSD, los atributos y la ubicación del **complemento concepto de hidrocarburos** (obligatorio desde el
   24-04-2026 según apoyo).
7. Las tasas del ISH de los 31 estados fuera de la CDMX; que la de la CDMX siga en 3.5 % en 2026; si el IVA se calcula sobre
   el ISH; los nombres que usan los hoteles en `ImpLocTrasladado`; si escriben `3.00` o `0.03`.
8. Otros impuestos locales (cedular por estado, venta final de alcohol en la CDMX) y cómo aparecen en el CFDI.
9. La ObjetoImp correcta para una propina y si la empresa puede deducirla.
10. Si pagar con la tarjeta personal de la persona trabajadora cumple la LISR, art. 27, fr. III, para la empresa (fuera del
    caso del art. 28, fr. V, párr. segundo).
11. La regla exacta que liga PPD con el acreditamiento vía REP.
12. La regla transitoria de la RMF 2023 que terminó la emisión de CFDI 3.3 (hoy solo con apoyo de EY).
13. La clave de ClaveProdServ de bares, para distinguirlos de restaurantes (LISR, art. 28, fr. XX).
14. Que la Base de un concepto con descuento sea Importe − Descuento: la Guía no lo dice con esas palabras.
15. Las retenciones que hacen las plataformas de transporte (LIVA, art. 18-J), no revisadas.

## 8. Decisiones para Victor

1. ¿Se muestran los límites diarios del art. 28, fr. V ($750 y $850) y el 8.5 % de restaurantes del art. 28, fr. XX, como
   aviso informativo (A11)? Hoy C-17 dice que no. Recomendación: no por omisión; que contabilidad lo active por empresa.
2. CSV por factura o por partida (5.c).
3. La gasolina con monedero (caso borde 13): ¿se permite como gasto sin factura con referencia al estado de cuenta?
