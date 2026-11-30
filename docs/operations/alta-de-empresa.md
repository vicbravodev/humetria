# Alta de la primera empresa, de punta a punta

El alta es solo por demo: no hay registro abierto. Cada tramo tiene sus pruebas, pero ninguna encadena todo; por eso, antes del
cliente real, recorre esta lista **completa con una empresa de prueba en producción** y luego termínala (sección 7).

Marca cada casilla el día del alta. Las direcciones son relativas a `https://humetria.com.mx`.

## 0. Una sola vez: la plataforma

- [ ] Existe el superadmin. Si se reconstruyó producción desde cero, en la terminal de `web`:
      `php artisan humetria:create-superadmin` (solo funciona si no hay ninguno; los siguientes se crean desde la app).
- [ ] `/health` responde `200` y el monitor externo está puesto (`docs/operations/salud.md`).
- [ ] El correo sale por Resend con el dominio verificado y el webhook dado de alta (`docs/operations/correo-dominio.md`).
- [ ] Respaldo de Postgres activo y ensayado; `APP_KEY` en el gestor de contraseñas (`respaldo-y-restauracion.md`, `app-key.md`).
- [ ] Revisión legal hecha del aviso de privacidad, términos y contrato de encargado (fuera del código; bloquea la firma).

## 1. De la solicitud de demo a la empresa

- [ ] `/admin/demo-requests`: abre la solicitud del cliente (si llegó por la landing) y confirma razón social, RFC y contacto.
- [ ] *Dar de alta empresa* con la solicitud elegida (`/admin/companies?demo=<id de la solicitud>` abre el formulario ya lleno):
      nombre, RFC, `slug` (la dirección `/admin/<slug>`; no se cambia después sin romper enlaces) y tipo. Se crea en **prueba de
      14 días**.

## 2. Plan, herramientas y activación

Los pasos de cobro y herramientas salen de las rutas de la consola; confirma en el ensayo (sección 7) dónde está cada botón y
corrige esta lista.

- [ ] Cuenta de cobro: `/admin/billing/accounts` → crea la cuenta del cliente (datos fiscales) y asóciale la empresa.
- [ ] Plan y cargos de la cuenta según lo firmado (asientos, centros); revisa que la empresa muestre sus límites en
      «Plan y uso».
- [ ] Herramientas: en la ficha de la empresa (`/admin/companies/<id>`), *Conceder módulo* para las que entran en lo contratado y
      que el plan no trae (p. ej. encuestas personalizadas, solo por concesión).
- [ ] **Activa la empresa el mismo día**: en `/admin/companies`, menú de acciones de la fila → *Activar* → **«Activa hasta»** = fin
      del periodo pagado. Sin esto,
      al día 15 la empresa pasa sola a solo lectura a mitad de su primera campaña. Pon un recordatorio en tu calendario 15 días
      antes de esa fecha para renovar.

## 3. El dueño entra

- [ ] `/admin/companies`, menú de acciones de la fila → *Invitar owner* con el correo del dueño. Sale por correo (reintenta solo si Resend falla un momento);
      en la consola se puede *reenviar* si no le llegó.
- [ ] El dueño abre la invitación, crea su contraseña (y su passkey o 2FA) y entra a `/admin/<slug>`; ve los primeros pasos.
- [ ] Si el cliente usa SSO (plan Integral): se configura después de que el dueño entre (`app/Modules/Sso/README.md`).

## 4. La empresa por dentro (lo hace el dueño o RH, con nosotros al lado)

- [ ] Centros de trabajo (`/admin/<slug>/work-centers`) con su domicilio: NOM-035 se aplica **por centro**.
- [ ] Mínimo de respuestas por grupo en `/admin/<slug>/privacy` (5 por omisión; solo el dueño lo cambia; cada campaña lo congela
      al lanzarse).
- [ ] Equipo de RH: *Miembros* → invitar con su rol.
- [ ] Correo de respuesta de la empresa (opcional): el dueño confirma la dirección desde el enlace que le llega.

## 5. Carga de personas

- [ ] `/admin/<slug>/employees/import` → descarga la plantilla, llénala con el cliente, súbela. Revisa la vista previa (altas,
      cambios, errores) antes de confirmar.
- [ ] Confirma que el número de personas activas cabe en los asientos del plan (si no, la importación lo dice).
- [ ] Revisa 3 personas al azar: área, centro, jefe directo, correo.

## 6. Primera campaña NOM-035

- [ ] `/admin/<slug>/campaigns` → nueva campaña por centro: la app elige la guía según el tamaño del centro (≤15 solo Guía I;
      16–50 Guías I y II; >50 Guías I y III).
- [ ] Antes de lanzar: un correo de prueba a 2 o 3 personas reales del cliente (`correo-dominio.md`, sección 2.3).
- [ ] Lanzar. Revisar en la campaña que las invitaciones pasan a «entregado»; si hay rebotes, corregir correos y reenviar.
- [ ] Al día siguiente: avance de la campaña y la consola «Salud del sistema» (sin trabajos fallidos).

## 7. Ensayo con empresa de prueba

Recorre las secciones 1 a 6 con una empresa ficticia, tus propios correos y 3 personas de prueba; contesta la encuesta desde
un celular. Al terminar, restringe esa empresa desde la consola para que no cuente ni mande nada. Anota lo que no coincidió con
esta lista y corrígela.

`Ensayo hecho el: ________ · Alta real el: ________ · «Activa hasta»: ________`
