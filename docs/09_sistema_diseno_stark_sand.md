# 09. Sistema de Diseño Stark Sand — App Clínica (Colombia)

> **Fuente de verdad de los valores:** bloques `@theme` en `resources/css/app.css` (Tailwind CSS 4) y componentes `resources/views/components/stark-*.blade.php` y `status-badge.blade.php`. Este documento adapta el sistema **Stark Sand** de Fluvia ERP al dominio clínico de `clinica-app` para mantener coherencia visual entre ambos productos sin comprometer la usabilidad médica ni la normativa colombiana.

---

## 1. Qué es Stark Sand en `clinica-app`

Stark Sand es un sistema visual **neo-brutalista cálido** pensado para jornadas clínicas prolongadas en consultorios iluminados y recepción de alto ritmo:

1. **Arena y crema como base (`#F5F0EA` / `#FDFAF6`):** nunca blanco puro ni gris frío; reduce deslumbramiento sin perder nitidez.
2. **Bordes definidos en `stark-dark` (`#1C1008`):** `2.5px` en tarjetas y controles `stark-*`, `2px` en contenedores estructurales y `stark-border` (`#C9BFB0`) en campos en reposo.
3. **Sombras duras sin desenfoque (`shadow-brutal*`):** desplazamiento nítido en `#1C1008` hacia abajo y a la derecha.
4. **Pulsación táctil clara:** los botones suben `2px` al pasar el puntero y bajan al pulsarlos cambiando de sombra (`shadow-brutal-btn` → `shadow-brutal` → `shadow-brutal-sm`).

### Qué NO es Stark Sand
* Sin modo oscuro (la aplicación opera en un único tema claro de alto contraste).
* Sin sombras difusas o de color, desenfoques decorativos, degradados entre matices, texto en degradado, brillos (*glows*) ni tarjetas que crecen (`hover:scale-*`) al pasar el puntero.

---

## 2. Invariantes Clínicos (No Negociables)

Stark Sand viste la interfaz, pero la filosofía funcional de `docs/03_ux_seguridad_y_roadmap.md` manda sobre cualquier decisión estética:

1. **Regla de los 3 Clics:** ninguna acción frecuente (agendar cita, abrir HCE, firmar evolución, corregir y reenviar RIPS) se oculta detrás de menús extra.
2. **HCE en 3 Columnas:** Contexto y alertas (izquierda) · SOAP, signos vitales, CIE-10/11 y CUPS (centro) · Salidas, RIPS y Firma Inmutable (derecha).
3. **Seguridad del paciente visible:** la alerta de alergias (`stark-danger`), el bloqueo de evolución firmada (`stark-success` / `is_locked`) y el semáforo de **22 días hábiles MUV** deben leerse al instante y **nunca depender solo del color** (siempre acompañados de texto o ícono claro).
4. **Cero PHI en elementos decorativos y datos sintéticos únicamente en desarrollo/pruebas.**

---

## 3. Paleta de Tokens

Prohibido usar hexadecimales sueltos (`bg-[#...]`) o escalas genéricas (`red-500`, `zinc-100`) donde exista un token `stark-*`.

### 3.1 Base
| Token | Hex | Uso |
| :--- | :--- | :--- |
| `stark-bg` | `#F5F0EA` | Fondo general de página (arena cálida) |
| `stark-surface` | `#FDFAF6` | Tarjetas, paneles y campos de formulario (crema) |
| `stark-surface2` | `#EDE8E0` | Encabezados de tabla, hover de filas y pie de tarjetas |
| `stark-dark` | `#1C1008` | Bordes principales, sombras duras y cabeceras oscuras |
| `stark-text` | `#2C2416` | Texto principal |
| `stark-muted` | `#6F6457` | Texto secundario y metadatos (contraste mínimo ≥ 4.5:1 sobre arena/crema) |
| `stark-border` | `#C9BFB0` | Separadores internos y bordes de campos en reposo |

### 3.2 Acción y Acento
| Token | Hex | Uso |
| :--- | :--- | :--- |
| `stark-brand` | `#C2410C` | Acción principal de la pantalla (un solo foco primario por bloque) |
| `stark-primary-l` | `#EA580C` | Variante clara de acento naranja |
| `stark-secondary` | `#4D7C0F` | Acción secundaria |
| `stark-accent` / `stark-accent-bg` | `#B45309` / `#FEF3C7` | Ámbar: advertencias operativas, pendiente, aviso sin conexión |
| `stark-warning` | `#F4A261` | Insignias de advertencia (ej. plazo MUV 13–20 días) y fallback neutro |

### 3.3 Semánticos Clínicos y Regulatorios
Cada familia incluye color principal, `-bg` (fondo suave) y `-br` (borde):

| Familia | Color | `-bg` | `-br` | Significado en `clinica-app` |
| :--- | :--- | :--- | :--- | :--- |
| `stark-success` | `#4D7C0F` | `#ECFCCB` | `#A3E635` | HCE firmada/inmutable, CUV validado, turno de caja Fluvia abierto, en línea |
| `stark-danger` | `#B91C1C` | `#FEE2E2` | `#FCA5A5` | **Alerta roja permanente de alergias**, rechazo MUV, plazo 22 días vencido, acción destructiva |
| `stark-info` | `#1D4ED8` | `#DBEAFE` | `#93C5FD` | Sincronización Google Calendar (cero PHI), notas de privacidad, en proceso |
| `stark-alt` | `#6B21A8` | `#F3E8FF` | `#D8B4FE` | **Especialistas de visitas recurrentes** en agenda (complementado con texto y rayas `.schedule-stripes`) |

---

## 4. Tipografía

| Familia | Clase | Uso | Pesos |
| :--- | :--- | :--- | :--- |
| **Space Grotesk** | `font-display` | Títulos (`h1`, `h2`), botones (`<x-stark-button>`), insignias (`<x-status-badge>`), cifras KPI | `400, 500, 600, 700` |
| **Figtree** | `font-sans` | Cuerpo, navegación, tablas, formularios y notas clínicas | `400, 500, 600` |
| **Monospace** | `font-mono` | Códigos CUPS, CIE-10/11, CUV, CUCON, cédulas, hash SHA-256 | Sistema + `tabular-nums` |

Las fuentes se cargan vía `@fonts` en `vite.config.js` (sin dependencias de CDN externas en tiempo de ejecución).

### Reglas tipográficas
* **MAYÚSCULAS espaciadas:** permitidas únicamente en botones (`<x-stark-button>`), insignias (`<x-status-badge>`) y encabezados de tabla (`<th>`). Etiquetas de formulario, subtítulos, menú lateral y títulos de sección van en **oración normal (*sentence case*)**.
* **`font-black` / `font-extrabold`:** reservados exclusivamente para el título principal de página (`<h1>`). El resto usa `font-bold` (`700`) o `font-semibold` (`600`).
* **Cifras clínicas y financieras:** siempre con `tabular-nums` y formato consistente COP / signos vitales.
* **Tamaño mínimo:** ningún texto por debajo de `11px` (`16px` mínimo efectivo en inputs móviles). Sin cursiva para enfatizar.

---

## 5. Forma, Sombras y Movimiento

* **Sombras:** `shadow-brutal-sm` (`2px 2px 0 #1C1008`), `shadow-brutal` (`3px 3px 0 #1C1008`), `shadow-brutal-btn` (`4px 4px 0 #1C1008`), `shadow-brutal-lg` (`5px 5px 0 #1C1008`), `shadow-brutal-top` (`0 -3px 0 #1C1008`), `shadow-brutal-accent` (`3px 3px 0 var(--color-marca-clinica)`).
* **Radios:** `6px` (`rounded-[6px]`) en botones y tarjetas, `rounded-sm` en inputs/selects, `rounded-xs` en badges. Regla anidada: `radio interno = radio externo − padding` (mínimo `4px`).
* **Espaciado:** grilla estricta de `4px` (`gap-*` entre hermanos).
* **Movimiento:**
  * Pulsación Stark Sand: `hover:-translate-y-0.5 hover:shadow-brutal` y `active:translate-y-0.5 active:shadow-brutal-sm`.
  * Prohibido `transition-all`; usar `transition-colors` o `transition-[transform,box-shadow]`.
  * `animate-pulse` / `animate-ping` solo en indicadores genuinamente en vivo (guardado SOAP en curso, transmisión MUV). `animate-pulse-slow` (`3s`) para latido sutil de estado vivo.
  * Respetar siempre `prefers-reduced-motion` (`motion-reduce:transition-none`).

---

## 6. Componentes Base (`resources/views/components/`) y Flux UI Free

Antes de crear HTML ad-hoc, reutilizar los componentes propios de Stark Sand o los componentes Free de Flux UI estilizados con el tema:

| Componente | Responsabilidad | Notas clave |
| :--- | :--- | :--- |
| `<x-stark-button>` | Toda acción primaria, secundaria o destructiva | Variantes `brand`, `secondary`, `white`, `dark`, `accent`, `warning`, `danger`, `success`. Con `href` renderiza `<a>`. Soporta estado ocupado (`wire:loading` / `busy`). |
| `<x-stark-card>` | Contenedor principal de módulos y paneles | Fondo `stark-surface`, borde `2.5px` `stark-dark`, `shadow-brutal`, slots opcionales `header` (`stark-dark`) y `footer` (`stark-surface2`). |
| `<x-stark-input>` / `<x-stark-select>` | Campos de formulario accesibles | Emiten `<label for>`, enlazan errores de `$errors` y `hint` vía `aria-describedby`, borde `stark-danger` si hay error. |
| `<x-stark-search>` | Buscador rápido de listados y catálogos | `aria-label` por defecto, foco `shadow-brutal-sm`. |
| `<x-stark-modal>` | Diálogos y confirmaciones críticas | `role="dialog"`, `aria-modal="true"`, cierre con `Escape` y foco contenido. |
| `<x-stark-validation-summary>` | Resumen accesible de errores de formulario | Consolida `$errors` en bloque `role="alert"` de alto contraste Stark Sand. |
| `<x-status-badge>` | Estados clínicos, RIPS y agenda | Mayúsculas `font-display`, borde `2px` `stark-dark`, `shadow-brutal-sm`, contraste calculado con `App\Support\Ui\ContrastColor`. |
| `<flux:*>` (Edición Free) | Navegación sidebar, toast, tablas, OTP y modales Fortify | Estilizados mediante tokens `@theme` en `resources/css/app.css`. Prohibido usar componentes Flux Pro o `fold: true` de Blaze sobre datos de usuario/paciente. |

---

## 7. Accesibilidad y Estilos en Línea

* **Foco visible siempre:** prohibido `outline-none` sin anillo de reemplazo (`focus-visible:ring-2 focus-visible:ring-stark-dark`).
* **Controles reales:** acciones con `<button>`, navegación con `<a href>` (nunca `<div>` clicable).
* **Estilos `style="..."` en línea:** prohibidos en vistas Blade, excepto en plantillas PDF clínicas (`dompdf`), correos transaccionales y el cálculo dinámico de contraste en `<x-status-badge>`.
* **Verificación estática:** `node .ai/skills/unslop/scripts/detect.js --platform web resources/views resources/css` debe mantenerse libre de hallazgos notables en todo código nuevo.
