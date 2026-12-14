# Organization (Empleados)

Las personas de cada empresa y cómo se acomodan: áreas, empleados, niveles de puesto, líneas de reporte (organigrama),
centros de trabajo donde trabajan y los enlaces de alta por los que una persona pide que la registren.

## API pública (solo `Contracts` y `Data`)

Los demás módulos leen de aquí solo por contrato (`Contracts\Areas`, `Headcount`, `Roster`, `Newcomers`,
`IdentityDocuments`, `Placements`, `ReportingLines`, `JobGrades`, `Moves`, `Hires`, `Seniority`, `CompensationRoster`) y
escuchan sus eventos (`Events\EmployeeCreated`, `EmployeeReactivated`, `EmployeeDeactivated`, `EmployeeMoved`, entre
otros). Para los
enlaces de alta:

| Pieza                   | Para qué                                                                                                   |
| ----------------------- | ---------------------------------------------------------------------------------------------------------- |
| `Contracts\SignupInbox` | `waiting(): int` (solicitudes por revisar) y `openLinks(): int` (enlaces que reciben registros), para Humi |

`Support\SignupRequestsPendingWork` (etiquetado `PendingWork::TAG`, fuente `organization`) pone las solicitudes por
revisar en Pendientes, pestaña «Solicitudes de alta»; Empleados no se apaga, así que la pestaña siempre está, en 0 cuando
no hay ninguna.

## Enlaces de alta

RH crea un enlace por centro de trabajo, de muchos usos, con su QR y su cartel para imprimir. Quien lo abre pide que lo
registren; RH aprueba o rechaza cada solicitud, una por una o varias a la vez. Solo quien administra la organización
(`manage-organization`) los ve, desde los botones «Solicitudes de alta» (con cuántas esperan) y «Enlaces de alta» de
Empleados. Un sindicato no tiene enlaces.

- **El enlace** (`SignupLink`): dura 14 días (`CreateSignupLink::DAYS`); renovarlo da 14 más con la misma dirección, así los
  carteles pegados siguen sirviendo. Se puede pausar, reanudar y cerrar (cerrado es final). El token, de 32 letras y
  números, es la credencial y solo se muestra como dirección.
- **El formulario** (`/alta/{token}`, `routes/organization-signup-public.php`): sin cuenta, sesión ni cookies, como el canal
  de denuncias. Un boleto firmado hace de token contra falsificación (`SignupTicket`), con throttle por dirección y por
  enlace (`config/organization.php`, `signup`). Habla de «usted» y nunca nombra a Humetría. La persona acepta el aviso de
  privacidad de su empresa (`SignupNotice`, con versión; TODO-LEGAL: el texto, versión 2, espera revisión de un abogado).
- **Duplicados** (`SignupDuplicates`, una sola vez al llegar, nunca se recalcula): `repeated`, otra solicitud que espera
  tiene ese correo o celular; `exists`, alguien de la empresa, activo o dado de baja, tiene ese correo; `possible`, alguien
  tiene ese celular o ese mismo nombre en el mismo centro. Una repetida no cuenta como por revisar.
- **Aprobar** (`ApproveSignupRequest`, `ApproveSignupRequests`, siempre por `SignupApprover`): la persona queda como
  empleada con lo que envió y lo que RH completó, y recibe la invitación a su portal. Nunca en un centro que ya no se usa ni
  con el correo de alguien de la empresa, aunque se haya ido: eso se rechaza o se reactiva desde Empleados. En bloque solo
  entran las que no le piden nada a RH; las demás quedan para una por una. Todas o ninguna si al plan no le alcanzan los
  lugares.
- **Rechazar** (`RejectSignupRequest`, `RejectSignupRequests`): no se agrega a nadie y a la persona no se le avisa.
- **Avisos**: `organization:send-signup-digests`, a diario a las 08:45 (`app.display_timezone`), manda a quien administra la
  organización un resumen de lo que llegó en las últimas 24 horas, por centro (`Notifications\SignupRequestsDigest`). Una
  vez al día por empresa; nunca a una empresa demo ni bloqueada. Humi lee `SignupInbox` (`SignupReader`).
- **Limpieza**: `organization:purge-signup-requests`, a diario a las 03:55, borra las solicitudes aprobadas o rechazadas
  hace 30 días (`organization.signup.retention_days`) y deja en la bitácora `signup_request.purged` con cuántas. Quien fue
  aprobada sigue como empleada. Las que esperan, repetidas incluidas, no se borran.

## Rutas

- `routes/organization.php` (panel, `/admin/{tenant}/employees/...`): Empleados y, bajo `signup-links` y
  `signup-requests`, los enlaces (crear, pausar, reanudar, cerrar, renovar, cartel e impresión) y las solicitudes (lista,
  aprobar, rechazar, en bloque).
- `routes/organization-signup-public.php`: el formulario público de alta.
- `routes/organization-portal.php`: «Mi equipo» en el portal de la persona.
