# Sistema de Diseño Stark Sand (`clinica-app`)

Todas las vistas Livewire/Blade siguen el sistema **Stark Sand** (`docs/09_sistema_diseno_stark_sand.md`), fuente de verdad en `resources/css/app.css` y `resources/views/components/stark-*.blade.php`.

## 1. Reglas Visuales Innegociables
- **Tema claro único (sin modo oscuro):** prohibido agregar `class="dark"`, `@fluxAppearance` o variantes `dark:` en código nuevo.
- **Paleta estricta por tokens:** usar exclusivamente `stark-bg` (`#F5F0EA`), `stark-surface` (`#FDFAF6`), `stark-surface2` (`#EDE8E0`), `stark-dark` (`#1C1008`), `stark-text` (`#2C2416`), `stark-muted` (`#6F6457`), `stark-border` (`#C9BFB0`), `stark-brand` (`#C2410C`), `stark-secondary` (`#4D7C0F`), `stark-accent` (`#B45309`), `stark-warning` (`#F4A261`), `stark-success` (`#4D7C0F`), `stark-danger` (`#B91C1C`), `stark-info` (`#1D4ED8`) y `stark-alt` (`#6B21A8`). Prohibido `bg-[#...]` o colores genéricos de Tailwind cuando exista token.
- **Tipografía:** `Space Grotesk` (`font-display`) para títulos, botones, badges y cifras KPI; `Figtree` (`font-sans`) para cuerpo, tablas y formularios; `font-mono tabular-nums` para códigos clínicos (CUPS, CIE-10/11, CUV, CUCON, cédulas, signos vitales) y montos COP.
- **Mayúsculas y pesos:** `uppercase tracking-wider` **solo** en `<x-stark-button>`, `<x-status-badge>` y `<th>`; lo demás en *sentence case*. `font-black`/`font-extrabold` solo en `<h1>`. Texto mínimo `11px`.
- **Forma y movimiento:** bordes de `2px–2.5px` en `stark-dark`, sombras duras `shadow-brutal*` (cero sombras difusas, gradientes entre tonos o glows), radios `6px` (`rounded-[6px]`) / `rounded-sm` / `rounded-xs`, grilla de `4px`, pulsación `hover:-translate-y-0.5` / `active:translate-y-0.5`, cero `transition-all` y soporte `prefers-reduced-motion`.

## 2. Componentes, Accesibilidad y Límites
- Preferir `<x-stark-button>`, `<x-stark-card>`, `<x-stark-input>`, `<x-stark-select>`, `<x-stark-search>`, `<x-stark-modal>` y `<x-status-badge>` sobre HTML ad-hoc. Para componentes complejos no cubiertos, usar Flux UI **Free** (`fluxui-development`) estilizado con Stark Sand.
- **Piso de accesibilidad:** foco `:focus-visible` visible (`ring-2 ring-stark-dark`), botones reales (`<button>`) y enlaces reales (`<a href>`), `<label for>` explícito en cada campo, zoom habilitado, sin desbordamiento a `375px` y el color nunca como único portador de significado.
- **Estilos en línea (`style="..."`):** prohibidos salvo en PDFs (`dompdf`), correos y contraste dinámico en `<x-status-badge>`.
- **Invariantes clínicos intactos:** Regla de los 3 Clics, HCE en 3 columnas, alerta permanente de alergias (`stark-danger`), semáforo de 22 días MUV y especialista visitante (`stark-alt` + `.schedule-stripes`).
