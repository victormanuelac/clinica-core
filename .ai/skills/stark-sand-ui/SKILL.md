---
name: stark-sand-ui
description: >-
  Builds and maintains UI screens and Blade/Livewire components in clinica-app
  using the Stark Sand neo-brutalist warm design system (sand/cream surfaces,
  stark-dark 2px-2.5px borders, brutal offset shadows, Space Grotesk + Figtree,
  <x-stark-*> components, and Flux UI Free coexistence). Use when creating new
  clinical views, agenda layouts, FEV-RIPS boards, auth/settings screens, or
  reusable Stark Sand components. Do not use for pure backend PHP or migrations.
license: MIT
metadata:
  author: clinica-app (adapted from Fluvia Stark Sand)
---

# Stark Sand UI (`clinica-app`)

Implementa interfaces en `clinica-app` siguiendo `docs/09_sistema_diseno_stark_sand.md` y la fuente de verdad en `resources/css/app.css`.

## 1. Principios de Diseño Stark Sand

1. **Tema claro único (sin modo oscuro):** nunca agregues `class="dark"`, `@fluxAppearance` ni clases `dark:`.
2. **Base cálida arena y crema:** fondo `bg-stark-bg` (`#F5F0EA`), tarjetas/inputs `bg-stark-surface` (`#FDFAF6`), cabeceras de tabla / pies de tarjeta `bg-stark-surface2` (`#EDE8E0`).
3. **Bordes y sombras duras sin desenfoque:**
   - Controles y tarjetas `stark-*`: `border-[2.5px] border-stark-dark` (`#1C1008`), `rounded-[6px]`, `shadow-brutal` (`3px 3px 0 #1C1008`).
   - Botones: `shadow-brutal-btn` en reposo, `hover:-translate-y-0.5 hover:shadow-brutal`, `active:translate-y-0.5 active:shadow-brutal-sm`.
   - Campos en reposo: `border-2 border-stark-border`, foco `focus:border-stark-dark focus:shadow-brutal-sm`.
4. **Un solo acento primario por bloque:** `stark-brand` (`#C2410C`). Secundario: `stark-secondary` (`#4D7C0F`). Prohibido usar hexadecimales sueltos o colores Tailwind genéricos cuando exista un token `stark-*`.

## 2. Tipografía y Jerarquía

- **Títulos, botones, badges y cifras KPI:** `font-display` (**Space Grotesk**).
- **Cuerpo, formularios, tablas y notas clínicas:** `font-sans` (**Figtree**).
- **Códigos clínicos y valores:** `font-mono tabular-nums` (CUPS, CIE-10/11, CUV, CUCON, cédulas, signos vitales, COP).
- **Mayúsculas espaciadas (`uppercase tracking-wider`):** exclusivamente en `<x-stark-button>`, `<x-status-badge>` y `<th>`. Todo lo demás usa *sentence case*.
- **`font-black` / `font-extrabold`:** exclusivamente en `<h1>`.
- **Tamaño mínimo:** `>= 11px` en toda la interfaz (`text-base sm:text-sm` en inputs móviles).

## 3. Componentes Disponibles (Usar Antes de Escribir HTML Custom)

| Componente | Uso | Notas |
| :--- | :--- | :--- |
| `<x-stark-button>` | Acciones (`brand`, `secondary`, `white`, `dark`, `accent`, `warning`, `danger`, `success`) | Con `href` renderiza `<a>`; soporta `busy` y `wire:loading`. |
| `<x-stark-card>` | Paneles y bloques de módulo | Slots opcionales `header` (`stark-dark`) y `footer` (`stark-surface2`), `contentClass`. |
| `<x-stark-input>` / `<x-stark-select>` | Campos de formulario | `<label for>`, `hint` y `$errors` con `aria-describedby`. |
| `<x-stark-search>` | Buscador rápido de listados | `aria-label` por defecto, foco `shadow-brutal-sm`. |
| `<x-stark-modal>` | Diálogos modales accesibles | `role="dialog"`, `aria-modal="true"`, cierre con `Escape`. |
| `<x-status-badge>` | Estados clínicos, RIPS y agenda | Variantes semánticas o color dinámico con contraste automático (`ContrastColor`). |
| `<flux:*>` (Free) | Sidebar, toast, OTP, tablas | Usar edición Free y verificar que no dependa de `dark:`. |

## 4. Mapeo Semántico Clínico

- **`stark-danger` (`#B91C1C` / `#FEE2E2`):** alerta roja permanente de alergias, rechazo MUV, vencimiento 22 días hábiles, acciones destructivas.
- **`stark-accent` / `stark-warning`:** plazo MUV próximo a vencer, citas por confirmar, estado sin conexión.
- **`stark-success` (`#4D7C0F` / `#ECFCCB`):** HCE firmada/inmutable, CUV validado, turno de caja Fluvia abierto.
- **`stark-info` (`#1D4ED8` / `#DBEAFE`):** sincronización Google Calendar (cero PHI), notas de privacidad.
- **`stark-alt` (`#6B21A8` / `#F3E8FF`):** indicador exclusivo de **especialistas de visitas recurrentes** (siempre acompañado de texto y `.schedule-stripes` / `.schedule-block-stripes` en agenda).

## 5. Invariantes y Verificación Obligatoria

1. Respetar **Regla de los 3 Clics**, **HCE en 3 columnas**, `Ctrl + K` y `es-CO`.
2. Prohibido `transition-all`, `hover:scale-*` en tarjetas, `style="..."` en vistas web (salvo PDFs/correos/`status-badge`) y `fold: true` de Blaze sobre datos con `auth()` o PHI.
3. Antes de terminar cambios de UI:
   - Ejecutar `node .ai/skills/unslop/scripts/detect.js --platform web resources/views resources/css`
   - Si cambiaron archivos CSS/JS: `npm run build`
   - Correr tests Pest relevantes y `php artisan view:clear` si aplica.
