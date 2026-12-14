---
name: feedback-engineering-standards
description: Estándares de ingeniería que el dueño exigió tras incidentes; dependencias aprobadas
metadata:
  type: feedback
---

- **Paginación del servidor, sin excepciones** (2026-10-29: rechazó una pantalla con 120 filas sin paginar, «no puedes entregarme cosas de esa calidad»). Antes de listar, evaluar si un resumen con conteos sirve mejor y dejar el detalle paginado a un clic; revisar capturas de listas largas antes de entregar.
- **Paquetes instalados primero**: roles con spatie/laravel-permission con equipos (llave de equipo = tenant), nunca una columna o enum casero («no quiero sistemas raros»). Antes de diseñar auth, roles, medios, etc., mirar composer.json/package.json.
- **Laravel Boost primero** (2026-11-24): consultar `search-docs`, `database-schema`, `last-error`, `read-log-entries`, `application-info` antes de web o código del vendor; pocas consultas por llamada y límite de tokens modesto; si da 500, reintentar más chico.
- **Base**: logs obligatorios en todo backend (siempre redactados), sin `as`/`!`/`any` en TypeScript, cada pantalla bien a 375 px (prueba desde el celular).
- **Dependencias nuevas** solo con aprobación (CLAUDE.md regla 5); las aprobadas son las que están en `composer.json` y `package.json`.
- **Observaciones sobre `qr`**: `readFrame` es asíncrono (el README se equivoca); `NotAllowedError` al firmar con passkey se trata como reintentable.
