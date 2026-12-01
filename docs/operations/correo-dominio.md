# Dominio del correo: SPF, DKIM y DMARC en Resend

Las invitaciones de una campaña van a cientos de correos corporativos. Sin el dominio verificado y alineado, los filtros del
cliente las mandan a spam o las rechazan, y la participación cae sin que nadie lo vea. El envío sale por la API de Resend
(`MAIL_MAILER=resend`, `docs/operations/resend-webhook.md`); esto es lo que falta del lado del DNS.

Ya hubo un envío de prueba por la API el 2026-11-18 (`resend-webhook.md`), así que probablemente un dominio ya está verificado.
**Empieza por revisar lo que hay:** Resend → *Domains* (qué dominio, qué marcas en verde) y Dokploy → *Environment*
(`MAIL_MAILER`, `MAIL_FROM_ADDRESS`). Lo que ya esté en verde no se repite; lo que falte, abajo.

Recomendación: enviar desde un **subdominio** (p. ej. `correo.humetria.com.mx`), para que la reputación del envío masivo no afecte
al correo personal del dominio principal. Si ya se verificó el dominio principal, se puede seguir con él: lo importante es que
`MAIL_FROM_ADDRESS` use el dominio verificado. Los registros exactos (nombres y valores) los da Resend: cópialos de ahí, no de
este documento.

## 1. Pasos (Victor, en Resend y Cloudflare)

1. Si no hay dominio verificado: Resend → *Domains* → *Add domain* → `correo.humetria.com.mx`, región `us-east-1` (o la más
   cercana que ofrezca).
2. Resend muestra los registros. En Cloudflare → DNS de `humetria.com.mx`, agrégalos **con el proxy apagado** (nube gris):
   - **DKIM**: un `TXT` `resend._domainkey.correo` con la llave pública que da Resend.
   - **SPF**: un `MX` y un `TXT` en el subdominio de rebote que indica Resend (p. ej. `send.correo`), con
     `v=spf1 include:amazonses.com ~all`. Si ya existe un SPF en ese nombre, se combinan en uno solo: nunca dos `TXT v=spf1`.
3. Pulsa *Verify* en Resend; puede tardar minutos. Las tres marcas deben quedar en verde.
4. **DMARC**: un `TXT` en `_dmarc.humetria.com.mx` (aplica también al subdominio):
   - Primero, monitoreo: `v=DMARC1; p=none; rua=mailto:dmarc@humetria.com.mx; adkim=r; aspf=r`.
   - Tras 2–4 semanas sin fallas en los reportes: `p=quarantine`. Si ya existe un `_dmarc`, se edita, no se duplica.
5. En Dokploy: `MAIL_FROM_ADDRESS=no-responder@correo.humetria.com.mx` (el dominio verificado), `MAIL_FROM_NAME=Humetria`,
   `RESEND_API_KEY` con una llave de **solo envío** para ese dominio, y despliega.
6. Webhook de entregas: `docs/operations/resend-webhook.md` («Alta del endpoint») y `RESEND_WEBHOOK_SECRET`.

## 2. Comprobar antes del primer cliente

1. Manda una invitación de prueba a una cuenta de Gmail y a una de Outlook. En Gmail, *Mostrar original*: `SPF: PASS`,
   `DKIM: PASS` con dominio `correo.humetria.com.mx`, `DMARC: PASS`.
2. Pásala por <https://www.mail-tester.com> (puntaje 9 o más).
3. **Con el cliente:** pide a su TI un correo de prueba a 2 o 3 personas reales antes de lanzar la campaña. Si lo filtran, que
   agreguen `correo.humetria.com.mx` a su lista de remitentes permitidos. Pregunta también si su filtro abre los enlaces (algunos
   los visitan para revisarlos): abrir no gasta el enlace de la encuesta, pero conviene saberlo.
4. En la consola, «Salud del sistema»: el webhook de Resend debe mostrar su último evento. En la campaña, las invitaciones
   pasan a «entregado»; un rebote aparece como tal.

Anota: `Dominio verificado el: ________ · DMARC en quarantine el: ________`.
