---
name: feedback-design-process
description: Cómo se diseña y verifica UI para el dueño: lienzo con el DS, app real como fuente, anchos, estándares de acabado
metadata:
  type: feedback
---

- **Siempre lienzo** (2026-11-27): toda pantalla o módulo con UI tiene un artefacto Design construido con el design system «Humetría» (https://claude.ai/artifact/JA4ZDeATtbEkn7cHymwPmb), lo más cercano a la app real, con su enlace entregado al dueño; capturas o PDF no lo sustituyen. Se construye tras su visto bueno y el lienzo se actualiza a lo construido. La regla ya está en CLAUDE.md.
- **Parte del DS sincronizado y de la app real** (2026-11-26): no aceptó una maqueta plana de tokens («genérica»); el DS se sincroniza desde el código (`/design-sync`) y se montan componentes reales (marco de la app, migas, PageHeader, tarjetas, Notice, SettingRow). Si el DS atrasa, decirlo y resincronizar. La app que funciona manda: el DS se adapta a ella, nunca se reemplaza UI funcional para igualar al DS. Trampa del lienzo: `AppSidebarLayout` y `WorkerFrame` con `back=<archivo>` lanzan «Invalid base URL» en el sandbox; armar el marco como marcado y usar `back="#"`.
- **Capturas reales** (2026-11-23): «imágenes del front» = capturas de la app corriendo (claro, oscuro y 375 px) enviadas como archivo; un widget inline no se le mostró («No veo nada»). Él compara capturas contra el lienzo pantalla por pantalla: revisar cada tablero antes de decir que coincide.
- **Anchos y estados** (2026-11-18): un «arreglo» mío cambió un hueco vacío por otro y solo lo verifiqué a 1350 px. Verificar a 320, 375, 768, 820, 1024, 1350 y 2000 px, en claro y oscuro, y buscar desborde horizontal de página; el panel del navegador debe estar visible o no corren IntersectionObserver ni temporizadores.
- **Acabado fino** (2026-11-28): espera que las buenas prácticas se conozcan y apliquen sin que él las traiga: ajuste óptico, radios anidados, escalas cerradas, gramática de movimiento. El movimiento del panel explica, nunca parece landing ni «AI slop».
- **Una página = un trabajo** (2026-11-28): la configuración nunca queda enterrada bajo una lista que crece.
- **Landing**: Motion solo en la landing; Remotion vive solo en `video/`. Estados activos visibles en claro y oscuro y transiciones suaves.
