# API de la persona trabajadora — rebanada 5: avisos al teléfono (push)

Sigue las reglas comunes de `registro-e-inicio.md` §1 (base, versión, errores, privacidad). Es el push de la app instalada, el
mismo que la web manda por Web Push (`app/Modules/Notifications/README.md`): solo dice de qué tipo es el aviso.

## 1. Activar los avisos

La app pide permiso al sistema (solo después de que la persona entró, nunca en la primera pantalla), lee el token que le da el
servicio de avisos del teléfono (`getDevicePushTokenAsync` de `expo-notifications`: en iPhone el de APNs, en hexadecimal; en
Android el de FCM) y lo manda:

`PUT /companies/{slug}/push` `{ "platform": "ios" | "android", "token": "…" }` (con sesión) → 204

- Un token por teléfono (por la llave de la sesión): uno nuevo reemplaza al que tenía. La app lo manda cada vez que entra, porque
  el sistema puede cambiarlo.
- Teléfono compartido, mejor esfuerzo: el token pasa a quien lo registró al último.
- `platform` desconocida, token de menos de 32 o más de 4096 caracteres, de iPhone que no sea hexadecimal en minúsculas o de
  Android con algo fuera de `A-Z a-z 0-9 _ : -`: 422 `invalid_request`.
- De quién es y de qué teléfono salen de la sesión, nunca del cuerpo.

## 2. Darlos de baja

`DELETE /companies/{slug}/push` (con sesión) → 204, lo tuviera o no. La app lo manda antes de cerrar la sesión («Salir») y de
«Quitar este teléfono». También se borra cuando Apple o Google dicen que el token ya no sirve, cuando RH revoca la llave de ese
teléfono (o todo el acceso de la persona) y cuando la persona deja la empresa.

## 3. Lo que llega

El aviso lleva el título y el texto fijos de su tipo (el servidor los manda porque Apple y Google los piden en el aviso mismo) y el
tipo en `kind`, nunca el nombre, la hora, la empresa, la encuesta ni el resultado:

| `kind`                | Título                | Texto                                       | Al tocarlo |
| --------------------- | --------------------- | ------------------------------------------- | ---------- |
| `mark_reviewed`       | Registro de jornada   | Recursos Humanos revisó una de sus marcas   | Semana     |
| `correction_resolved` | Registro de jornada   | Respondieron su solicitud de corrección     | Semana     |
| `overtime_reviewed`   | Registro de jornada   | Recursos Humanos revisó sus horas extra     | Semana     |
| `survey_pending`      | Encuestas             | Tiene una encuesta pendiente                | Hoy        |

- iPhone: `kind` va junto a `aps` en el cuerpo; Android: en `data.kind`, con el canal `notices` (la app lo crea con el nombre
  «Avisos») y la etiqueta `kind`: un segundo aviso del mismo tipo reemplaza al primero.
- Un `kind` que la app no conoce abre Hoy.
- Vence a la hora: un teléfono apagado más tiempo ve el estado al abrir la app.
