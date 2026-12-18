# Onboarding (Ingreso)

El expediente de ingreso de toda persona nueva, venga de Reclutamiento, de un alta a mano o de una importación: los
documentos que pide la empresa, los datos que el contrato exige, el contrato del artículo 25 de la LFT listo para imprimir
y firmar en papel, y el acuse de la persona en su portal. RH ve el avance y revisa cada documento.

- Criterios (mandan sobre el código): C-13 a C-16 de
  [`docs/normas/reclutamiento/criterios.md`](../../../docs/normas/reclutamiento/criterios.md).
- Diseño: §7 de [`docs/superpowers/specs/2026-11-26-recruitment-design.md`](../../../docs/superpowers/specs/2026-11-26-recruitment-design.md)
  (registro histórico: si choca con el código y los tests, ganan ellos).

## API pública (solo `Contracts` y `Data`)

| Pieza                          | Para qué                                                                                                                                                        |
| ------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Contracts\OnboardingStanding` | `current(): OnboardingStandingData`, para Humi: expedientes abiertos, con documentos pendientes y con documentos por revisar. Nunca una persona ni un documento |
| `Data\ContractTerms`           | lo que RH escribe en «Completar contrato», que manda sobre la oferta                                                                                            |

El módulo no publica eventos. Lee de otros solo por contrato: `Organization\Contracts\Newcomers` e `IdentityDocuments`
(CURP, RFC y NSS viven en el empleado, cifrados), `Recruitment\Contracts\HiredOffers` (la oferta aceptada) y `HiredFiles`
(el CV con que fue contratada), y `Signatures\Contracts\SignatureRecords` para el nivel y el folio del acta del acuse.
`Support\ContractSignableSource` (`onboarding.contract`, etiquetado `SignableSource::TAG`) entrega a `Signatures` el
contrato por firmar.

## Cuándo se abre un expediente

`Listeners\OpenOnHire` escucha `Organization\Events\EmployeeCreated` y `EmployeeReactivated`, en cola y después del
commit, en una empresa con el módulo Ingreso. Una persona nueva lo recibe solo si su fecha de ingreso cae en los últimos
30 días (`OpenOnHire::RECENT_DAYS`, en el reloj de la empresa) o después: una importación de quienes ya trabajan ahí, o
sin fecha de ingreso, no abre nada. Una reactivación siempre lo abre. Un movimiento interno de Reclutamiento no es ni
alta ni reactivación y no abre nada. RH abre a mano el de quien lo necesite (un alta sin centro, por ejemplo).

`Listeners\CancelOnLeave` escucha `EmployeeDeactivated`, dentro de la transacción de la baja: el expediente que la persona
tenía abierto queda `cancelled` (un final, como `complete`). Ya no cuenta en «Ingresos» («Todos» lo deja fuera; tiene su
pestaña «Cancelados») ni para Humi, y nada lo reabre. Si la persona regresa, la reactivación le abre uno nuevo.

## Rutas

- `routes/onboarding.php` (panel, `/admin/{tenant}/onboarding/...`): «Ingresos» (lista con avance), el expediente, abrir,
  aceptar o rechazar cada documento, «Completar contrato» y «Pedir el acuse en su portal», y los ajustes del catálogo de
  documentos.
- `routes/onboarding-portal.php` (portal de la persona trabajadora, `/me/{slug}/onboarding`): «Mi ingreso», donde sube sus
  documentos y captura sus datos, detrás de prueba reciente (`worker.proof`). El acuse del contrato se firma en las páginas
  de firma de la persona (`signatures.portal.show`, `onboarding.contract`).

## Permisos

`view-onboarding`, `review-onboarding-documents` (sensible: abrir, aceptar o rechazar documentos) y
`manage-onboarding-settings` (el catálogo), con el módulo encendido (`Tenancy\Support\PermissionCatalog`).

## Privacidad

- **Catálogo.** Por omisión INE, CURP, constancia de situación fiscal, NSS, comprobante de domicilio, acta de nacimiento,
  cuenta para nómina y, si aplica, el aviso de retención Infonavit. La empresa lo ajusta, pero no acepta un documento cuyo
  nombre pida un certificado de no embarazo, una prueba de VIH o datos de salud reproductiva (C-14).
- **Datos del contrato.** CURP, RFC y NSS van a Organización (que llena el sexo con la CURP; la persona lo confirma). El
  estado civil, la nacionalidad y el domicilio (art. 25 fr. I) se guardan cifrados solo en el contrato de su expediente,
  igual que los beneficiarios. Se piden solo a la persona ya contratada, nunca en la postulación.
- **CURP leída del PDF** (`Support\DocumentCurp`; registro de jornada, Disposición Cuarta III). Al subir el documento cuyo
  nombre dice «CURP», si es un PDF con texto (como lo da RENAPO), se lee su CURP con `smalot/pdfparser` y Organización la
  valida (`IdentityDocuments::curpIn`: una sola, con su dígito verificador); se guarda cifrada en el documento
  (`read_curp`) y otro archivo en su lugar la borra. Nunca de una foto ni con IA. Quien revisa los documentos la ve en la
  ventana del documento junto a la registrada (nueva, coincide, no coincide, foto o PDF sin texto) y la guarda con
  «Guardar como su CURP» o «Usar la del PDF» (`UseDocumentCurp`); en «Mi ingreso» el campo llega con ella mientras la
  persona no tenga una. Nada se guarda solo; los logs llevan ids, nunca la CURP.
- **Archivos.** Disco privado `onboarding_files` detrás de `StorageGuard`. Abrir un documento queda en la bitácora
  (`RecordAudit`); el archivo reemplazado sale del disco.
- **Contrato.** Se arma con la oferta aceptada, lo que capturó la persona y lo que escribe RH; mientras falte una
  fracción no se imprime y la pantalla dice cuál falta y qué le falta. El periodo de prueba respeta el límite de C-12. Se
  imprime con el navegador en el membrete de la empresa (C-15).
- **Acuse** (C-16). Es un acta de firma: trazo y llave de la persona, nunca en la tableta ni sin firma (sin llave, la crea
  antes). Guarda el id del acta, la fecha, la huella SHA-256 y el texto que leyó, cifrado; los acuses anteriores a las
  actas conservan la llave que los firmó. Imprime el acta de otra persona quien revisa los documentos. Un cambio de RH a
  los términos lo deja sin valor y reabre «Mi ingreso»; un cambio hecho en otra parte (centro, puesto, razón social) no. La
  pantalla dice que no sustituye la firma en papel. El expediente se completa con todos los documentos obligatorios
  aceptados y un acuse vigente.
- **Logs** `onboarding.*` con ids, nunca datos de la persona ni contenido de documentos. Las pantallas `onboarding/`
  están en `UNRECORDED` (`resources/js/lib/session-recording.ts`).

## Correos

`OnboardingDocumentsRequested` (los documentos por subir, 5 minutos después de abrirse el expediente, para que la
invitación al portal llegue antes), `DocumentRejected` (con el motivo y qué corregir) y `ContractAcknowledgementRequested`,
por `Notifications/` del módulo, en jobs de un correo con `tries=3` y `backoff=[60,300]`. La invitación al portal la manda
WorkerAccess. Criterio C-17.

Cada uno sale siempre por correo a quien tiene correo y además por WhatsApp (`WorkerAccess\Contracts\PortalNotices`,
tema «Nuevo ingreso», obligatorio): `onboarding_documents_v1`, `onboarding_document_rejected_v1` y
`contract_to_acknowledge_v1`, con solo el nombre de la empresa; el botón abre «Mi ingreso». A quien ya no está activo no le
llega nada. **Quien vino en un padrón sindical incompleto** (sin género o sin centro) recibe **solo correo**: el remitente
de WhatsApp lee el `Roster`, que lo deja fuera, y `Newcomers` no expone el celular, a propósito.

Los recordatorios son diarios (`onboarding:remind-newcomers`, 08:30, `RemindNewcomers`, criterio C-18): los documentos
pendientes cada 3 días hábiles desde que se abrió el expediente, máximo 2 (`OnboardingDocumentsReminder`,
`onboarding_documents_reminder_v1` con cuántos faltan), y el primer día el día hábil anterior, una vez, salvo a quien cambia
de puesto (`FirstDayReminder`, `first_day_reminder_v1` con la fecha). El expediente se marca antes de encolar
(`documents_reminders`, `documents_reminded_at`, `first_day_reminded_at`): correrla dos veces no repite nada.

## Humi

`Assistant/Support/Readers/OnboardingReader` lee `OnboardingStanding`: pendiente si hay un documento por revisar, en
curso con un expediente abierto. `GetRecruitmentStatus` suma los ingresos que deben un documento. Solo conteos: nunca una
persona ni un documento.

## Demo

`database/seeders/Demo/Stories/OnboardingStory.php`: el expediente, a medias, de la operadora que Reclutamiento acaba de
pasar de eventual a planta. RH aceptó su INE, CURP, constancia fiscal y NSS, rechazó su comprobante de domicilio (muy
viejo, con su nota), tiene por revisar el acta de nacimiento, y faltan la cuenta para nómina y el aviso Infonavit. RH ya
escribió el contrato y la persona aún no firma el acuse.
