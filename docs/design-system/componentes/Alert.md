Mensaje en línea que la persona debe leer sin interrumpir su tarea (`components/ui/alert.tsx`, sobre `Alert` de shadcn). Para algo de la página que hay que revisar, con su acción, usa `Notice`.

**Recibe:** `variant` (`default`, `destructive`) y, dentro, un ícono opcional de `lucide-react`, `AlertTitle` y `AlertDescription`.

- `default`: fondo `background` con borde. Con el candado en `primary`, es el aviso de confidencialidad.
- `destructive` lleva borde, ícono y título en `destructive`; el texto de cuerpo se queda en `foreground` para no saturar.
- Nada de bordes laterales de color: el ícono y el título bastan.

**`Notice` confidencial.** Con `tone="confidential"`, `Notice` dice quién puede ver lo que la página muestra, sin
alarma: caja `muted` con el candado en `primary` (Iconografía: el candado de confidencialidad va en `primary`) y, a la
derecha, la nota de que la consulta quedó registrada. Así van el aviso sobre las quejas (bandeja y caso) y el de los
tamizajes de la Guía I; ninguno se arma a mano (`DesignSystemReuseTest`).
