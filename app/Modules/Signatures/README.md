# Signatures

Firmas: el **acta** de cada documento que una persona (o una cuenta) firma, y su manifiesto canónico. Diseño:
`docs/superpowers/specs/2026-12-05-worker-signatures-design.md` (§8).

## El acta (`signatures`)

- Empresa; quién firma, **exactamente uno**: la persona (`signer_employee_id`) o la cuenta (`signer_user_id`), con su nombre de ese momento.
- El documento: tipo con el prefijo del módulo (`disclosure.policy`), referencia, título y **texto congelado** (cifrado), y la huella
  del archivo cuando el documento es un PDF.
- El trazo: **solo coordenadas** enteras en una caja de 1000 × 400 (de 1 a 40 trazos, de 2 a 500 puntos cada uno, 4 000 en total),
  sin presión, velocidad ni tiempos (`Data\Stroke`).
- Cómo se firmó (`SignatureMethod`): con llave (de la persona o de la cuenta, nivel fuerte), que guarda la respuesta completa y una
  copia de la llave pública para volver a verificar aunque la llave se revoque o se borre; o en la tableta con gafete y PIN (nivel
  medio), que guarda el gafete.
- Código de verificación único y la hora UTC. **Sin dirección IP** y sin `updated_at`.
- Solo inserción (trigger de Postgres): nadie la cambia, borra ni vacía; solo las filas de la empresa demo se borran, para reiniciarla.
  Id UUID v4 aleatorio.

## El manifiesto (`Support\Manifest`)

`json_encode` (`JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES`) de, en este orden: versión, empresa, firmante (tipo, id, nombre),
documento (tipo, referencia, título, huella del texto con `\r\n` leído como `\n`, huella del archivo), huella del trazo y el id del
acta como número único. Su SHA-256 es el reto que firma la llave. El logo y el color **no entran**: el acta se imprime con la marca
vigente.

## Fronteras

Nada liga un acta con una respuesta anónima: `Responses`, `Engagement`, `Campaigns`, `Surveys` y `Complaints` no usan este módulo
(`tests/Unit/ModuleBoundariesTest.php`).
