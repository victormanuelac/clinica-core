# Tokens Stark Sand y Piso Web (`clinica-app`)

Fuente de verdad: bloques `@theme` en `resources/css/app.css` y `docs/09_sistema_diseno_stark_sand.md`.

---

## 1. Escala de Espaciado (Grilla 4px)

Usar pasos estándar de Tailwind v4 (`1` = 4px, `2` = 8px, `3` = 12px, `4` = 16px, `5` = 20px, `6` = 24px, `8` = 32px). Los valores arbitrarios como `px-[18px]` solo viven dentro de componentes `stark-*`.

- **Dentro de un control:** `4px` a `12px` (`gap-1.5` a `gap-3`).
- **Entre filas relacionadas:** `4px` a `8px` (`gap-1` a `gap-2`).
- **Entre grupos o tarjetas:** `12px` a `24px` (`gap-3` a `gap-6`).
- **Entre secciones:** `24px` a `32px` (`gap-6` a `gap-8`).

## 2. Piso de Accesibilidad

- **Objetivos interactivos:** mínimo `24 × 24px` en escritorio; `44 × 44px` en acciones táctiles principales y móvil.
- **Contraste WCAG:** mínimo `4.5:1` en texto normal (`stark-muted` `#6F6457` cumple ≥ 4.74:1 sobre arena/crema) y `3:1` en texto grande e íconos significativos.
- **Zoom y reflow:** cero recorte ni solapamiento al `200%` de zoom y sin scroll horizontal a `375px`.
- **Inputs móviles:** `>= 16px` (`text-base sm:text-sm`) para evitar auto-zoom en iOS.
- **Foco visible:** `focus-visible:ring-2 focus-visible:ring-stark-dark` (o `outline-stark-brand`), nunca `outline-none` sin reemplazo.
- **Color nunca solo:** badges e indicadores de agenda acompañados de texto, ícono o `.schedule-stripes`.

## 3. Paleta Stark Sand (Tema Claro Único — Sin Modo Oscuro)

| Token | Hex | Uso |
| :--- | :--- | :--- |
| `stark-bg` | `#F5F0EA` | Fondo general (arena cálida) |
| `stark-surface` | `#FDFAF6` | Tarjetas, paneles, inputs (crema) |
| `stark-surface2` | `#EDE8E0` | Encabezados de tabla, hover de fila, pie de tarjeta |
| `stark-dark` | `#1C1008` | Bordes principales (`2px`/`2.5px`), sombras duras, cabeceras oscuras |
| `stark-text` | `#2C2416` | Texto principal |
| `stark-muted` | `#6F6457` | Texto secundario y meta (≥ 4.5:1) |
| `stark-border` | `#C9BFB0` | Separadores suaves y campos en reposo |
| `stark-brand` | `#C2410C` | Acción principal de la pantalla (único acento primario) |
| `stark-primary-l` | `#EA580C` | Variante clara del naranja |
| `stark-secondary` | `#4D7C0F` | Acción secundaria |
| `stark-accent` / `-bg` | `#B45309` / `#FEF3C7` | Ámbar: advertencias, pendiente, sin conexión |
| `stark-warning` | `#F4A261` | Insignias de advertencia / fallback de estado |
| `stark-success` / `-bg` / `-br` | `#4D7C0F` / `#ECFCCB` / `#A3E635` | HCE firmada, CUV validado, turno Fluvia abierto |
| `stark-danger` / `-bg` / `-br` | `#B91C1C` / `#FEE2E2` / `#FCA5A5` | Alergia permanente, rechazo MUV, plazo 22d vencido, destructivo |
| `stark-info` / `-bg` / `-br` | `#1D4ED8` / `#DBEAFE` / `#93C5FD` | Sync Google Calendar (cero PHI), notas de privacidad, en proceso |
| `stark-alt` / `-bg` / `-br` | `#6B21A8` / `#F3E8FF` / `#D8B4FE` | Especialista visitante recurrente (con texto y `.schedule-stripes`) |

## 4. Tipografía

- **Display (`font-display`):** `Space Grotesk` (`400, 500, 600, 700`) — títulos, botones, badges, cifras KPI.
- **Interfaz (`font-sans`):** `Figtree` (`400, 500, 600`) — cuerpo, tablas, formularios, notas clínicas.
- **Técnica (`font-mono tabular-nums`):** CUPS, CIE-10/11, CUV, CUCON, cédulas, signos vitales, COP.
- **Mayúsculas espaciadas:** solo en `<x-stark-button>`, `<x-status-badge>` y `<th>`.
- **`font-black` / `font-extrabold`:** solo en `<h1>`. Mínimo `11px` en todo texto.

## 5. Forma, Sombras y Movimiento

- **Sombras duras:** `shadow-brutal-sm` (`2px 2px 0 #1C1008`), `shadow-brutal` (`3px 3px 0 #1C1008`), `shadow-brutal-btn` (`4px 4px 0 #1C1008`), `shadow-brutal-lg` (`5px 5px 0 #1C1008`), `shadow-brutal-top` (`0 -3px 0 #1C1008`).
- **Bordes y radios:** `border-[2.5px] border-stark-dark` y `rounded-[6px]` en botones/tarjetas; `border-2` en resto y `rounded-sm` en inputs; `rounded-xs` en badges.
- **Pulsación:** `hover:-translate-y-0.5 hover:shadow-brutal` y `active:translate-y-0.5 active:shadow-brutal-sm`.
- **Transiciones:** `transition-colors` o `transition-[transform,box-shadow]` + `motion-reduce:transition-none`. Prohibido `transition-all` y `hover:scale-*` en tarjetas.
