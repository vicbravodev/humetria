# `APP_KEY`: custodia y rotación

`APP_KEY` cifra las columnas sensibles (CURP, RFC y NSS de cada persona, entre otras), las sesiones y las cookies, firma las
direcciones firmadas, y es la llave de muchos HMAC: las huellas de CURP/RFC/NSS que hacen única a una persona por empresa, los
boletos y pases de asistencia, los enlaces de encuestas y del portal. **Sin ella, un respaldo de la base no sirve**: los datos
cifrados quedan ilegibles.

## 1. Custodia (hacer una vez, antes del primer cliente)

1. Copia de Dokploy (*Environment* del compose) los valores de `APP_KEY`, `APP_PREVIOUS_KEYS`, `MESSAGING_RECIPIENT_KEYS`,
   `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` y, si existe, `PASSKEYS_USER_HANDLE_SECRET`.
2. Guárdalos en el gestor de contraseñas (1Password, Bitwarden…) en un elemento «Humetria producción: llaves», con la fecha.
   Comparte ese elemento con una segunda persona de confianza o deja el acceso de emergencia del gestor configurado.
3. Nunca en el repositorio, en un correo, en un chat ni en el mismo bucket que los respaldos de la base.
4. Cada vez que una de estas cambie, actualiza el elemento el mismo día.
5. Prueba que la copia es buena en el ensayo de restauración (`docs/operations/respaldo-y-restauracion.md`, sección 3, paso 4).

## 2. ¿Cuándo se rota?

**Solo si se filtró** (un `.env` expuesto, una persona con acceso que se fue en malos términos, un servidor comprometido). No hay
rotación periódica: cada rotación rompe cosas en vuelo (sección 4).

## 3. Rotación, paso a paso

Elige una ventana **sin campañas, encuestas ni aplicaciones abiertas** si se puede (sección 4).

1. Genera la nueva en local: `php artisan key:generate --show` (no escribe nada; copia el `base64:…`).
2. **Passkeys:** si `PASSKEYS_USER_HANDLE_SECRET` no está puesta en Dokploy, el identificador opaco de cada cuenta ante su passkey
   se deriva de `APP_KEY`. Las passkeys ya registradas siguen entrando (se validan contra el identificador guardado con cada una),
   pero una passkey nueva de la misma cuenta saldría con otro identificador y el gestor de contraseñas la mostraría como otra
   cuenta. Antes de rotar, pon `PASSKEYS_USER_HANDLE_SECRET=<la APP_KEY actual>` y déjala así para siempre.
3. En Dokploy: `APP_PREVIOUS_KEYS=<la APP_KEY actual>` (si ya había alguna, sepáralas con comas, la más reciente primero) y
   `APP_KEY=<la nueva>`. Guarda las dos en el gestor de contraseñas.
4. Despliega (reinicia `web`, `horizon` y `scheduler`: la configuración se cachea al arrancar).
5. **En cuanto `web` esté sana** (si alguien registra una CURP repetida antes, el comando choca con el índice único), en la terminal
   de `web` recalcula las huellas de CURP, RFC y NSS con la llave nueva (lee el valor cifrado con la anterior):
   `php artisan organization:rehash-identity-documents`. Imprime cuántas personas recorrió; deja el log
   `organization.identity_rehashed` con el conteo. Se puede correr dos veces sin cambiar nada. Sin este paso, la unicidad de la
   CURP por empresa deja de valer contra las filas viejas.
6. Comprueba: `/health` en `200`, entra al panel, abre una persona con CURP y confirma que se ve.
7. **No quites la anterior de `APP_PREVIOUS_KEYS`.** Laravel descifra con ella todo lo que se cifró antes (columnas, sesiones) y
   los boletos y pases de asistencia la siguen aceptando. Mínimo 35 días (horizonte de un boleto, `docs/operations/pwa.md`
   sección 4); en la práctica, déjala: no hay comando para volver a cifrar todas las columnas con la nueva. Si la rotación fue por
   filtración, la llave vieja sigue sirviendo para leer lo cifrado *antes*: lo que importa es que nada nuevo se cifre con ella.

## 4. Qué se rompe al rotar aunque se siga el procedimiento

Lo que firma solo con `APP_KEY` (sin `APP_PREVIOUS_KEYS`) deja de reconstruirse con la llave nueva:

| Qué | Efecto | Qué hacer |
|---|---|---|
| Enlaces de encuesta NOM-035, clima/pulso y personalizadas (`Participant`, `Invitation`) | El enlace ya enviado **abre** (se busca por su hash), pero los recordatorios, el reenvío por correo y el botón del portal reconstruyen otro que no abre | Rotar sin campañas abiertas, o reenviar invitaciones (genera enlace nuevo) |
| Enlaces de un solo uso del portal (`WorkerAccessLink`) | El enviado abre; el reintento de WhatsApp o el correo de respaldo no lo reconstruyen | Vencen en 48 h; RH puede mandar otro |
| Enlaces del candidato (`CandidateLinks`), boletos de postulación y de denuncia | Dejan de validar | El candidato pide otro enlace; los boletos duran minutos |
| QR de asistencia (`QrToken`) | El QR en pantalla cambia en su siguiente ventana | Nada |
| Confirmación del correo de respuesta de la empresa (`SendReplyToConfirmation`) | La confirmación pendiente no valida | El dueño la pide otra vez |
| `distinct_id` de Humi en PostHog | Cambia: las métricas por usuario se cortan ese día | Nada |
| Huellas de CURP/RFC/NSS | Dejan de coincidir | `organization:rehash-identity-documents` (paso 5) |
| Passkeys nuevas | Con otro identificador si `PASSKEYS_USER_HANDLE_SECRET` no estaba puesta (las ya registradas siguen entrando) | Paso 2 |

`MESSAGING_RECIPIENT_KEYS` y VAPID son llaves aparte, con su propia rotación: el comentario de `MESSAGING_RECIPIENT_KEYS` en
`.env.production.example` (se agrega una versión nueva; nunca se quita una con bajas vivas) y `docs/operations/pwa.md` (rotar VAPID invalida todas las suscripciones push).
