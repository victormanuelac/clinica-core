# Tokens de Diseño Clínico y Piso Web (`clinica-app`)

Valores de partida armonizados con `resources/css/app.css` (Tailwind CSS v4 + Flux UI Free), `docs/05_guia_vistas_funcionales.html` y el piso de accesibilidad web. Cuando un módulo ya usa un token de `@theme` o de Flux, respetar esa convención y corregir únicamente su consistencia.

Adaptado de `tokens.md` (**unslop**, Damir Sokolovsky / `@heydamir`, CC BY 4.0) y el piso web de **unslop-anything** (Erkam Yaman, MIT).

---

## 1. Escala de Espaciado (Grilla 4px)

Usar pasos estándar de Tailwind v4: `1` (4px), `2` (8px), `3` (12px), `4` (16px), `5` (20px), `6` (24px), `8` (32px), `10` (40px), `12` (48px).

- **Dentro de un control:** `4px` a `12px` (`gap-1.5` a `gap-3`, `px-3 py-2`).
- **Entre ítems relacionados (filas de menú o agenda):** `2px` a `8px` (`gap-1` a `gap-2`).
- **Entre grupos (etiqueta y su bloque, o tarjetas hermanas):** `12px` a `24px` (`gap-3` a `gap-6`).
- **Entre secciones de página:** `24px` a `32px` (`gap-6` a `gap-8`).
- **Alturas de fila:** `32px` compacta (`h-8`), `36px` por defecto (`h-9`), `40–44px` táctil/móvil (`h-10` / `h-11`).

## 2. Piso de Accesibilidad y Superficies del Navegador

Estas medidas no se negocian en ningún cambio:
- **Objetivos interactivos:** mínimo `24 × 24px` en escritorio; `44 × 44px` en acciones táctiles principales y móvil.
- **Contraste WCAG:** mínimo `4.5:1` en texto normal y `3:1` en texto grande e íconos significativos, tanto en modo claro como en `dark:`.
- **Zoom y reflow:** cero recorte ni solapamiento al `200%` de zoom y sin scroll horizontal a `375px` de ancho.
- **Inputs en móvil:** tamaño efectivo `≥ 16px` (`text-base sm:text-sm`) para evitar auto-zoom no deseado en iOS al enfocar campos.
- **Foco visible:** todo control interactivo muestra `:focus-visible` nítido en el acento de la paleta (`ring-2`).
- **Color nunca como única señal:** toda alerta o estado lleva texto o ícono comprensible para personas con daltonismo o lector de pantalla.

## 3. Proporciones de Aplicación Clínica

- **Sidebar (`<flux:sidebar>`):** `240px–280px` de ancho; ítems de `32–36px` de alto con `gap-1`; encabezado de grupo con mayor espacio arriba (`mt-5` / `mt-6`) que abajo (`mb-1.5` / `mb-2`).
- **Topbar / cabecera operativa:** `56px–64px` de alto, sticky, con buscador rápido (`Ctrl + K`) y estados operativos (turno de caja Fluvia, sincronización Gmail).
- **Padding de contenido:** `20px–24px` (`p-5` / `p-6`) en escritorio; `16px` (`p-4`) en móvil.
- **HCE en 3 columnas (`lg:` / `xl:`):** `280px` (contexto/alergias) · `1fr` (SOAP/signos vitales/CIE-10/CUPS) · `300px` (salidas/RIPS/firma inmutable).
- **Tarjetas KPI:** 3 a 4 tarjetas compactas de igual altura en fila (`grid-cols-2 lg:grid-cols-4 gap-4`), solo etiqueta + cifra tabular + referencia comparativa.

## 4. Paleta Neutra y Semántica Clínica

Las superficies de una app clínica usada durante horas permanecen neutras (rampa `zinc` de `resources/css/app.css` / Flux UI). El color comunica **acción principal o significado clínico**, nunca decoración.

### Superficies y Texto (Rampa Neutra `zinc`)

| Rol | Modo Claro (Prioritario en consultorio) | Modo Oscuro (`dark:`) |
| :--- | :--- | :--- |
| Fondo de página | `bg-zinc-50` (`#fafafa`) | `dark:bg-zinc-950` (`#0a0a0a`) |
| Sidebar / superficie base | `bg-zinc-50` o `bg-white` | `dark:bg-zinc-900` (`#171717`) |
| Tarjeta / panel | `bg-white` | `dark:bg-zinc-900` (`#171717`) |
| Superficie elevada (fila activa / input) | `bg-zinc-100` (`#f5f5f5`) | `dark:bg-zinc-800` (`#262626`) |
| Borde hairline | `border-zinc-200` (`#e5e5e5`) | `dark:border-zinc-800` / `dark:border-zinc-700` |
| Texto primario | `text-zinc-900` (`#171717`) | `dark:text-zinc-100` (`#f5f5f5`) |
| Texto secundario | `text-zinc-600` (`#525252`) | `dark:text-zinc-400` (`#a3a3a3`) |
| Texto atenuado e íconos | `text-zinc-500` (`#737373`) | `dark:text-zinc-500` (`#737373`) |

### Acento Clínico y Semánticos Estrictos

| Rol | Uso exclusivo | Claro | Oscuro (`dark:`) |
| :--- | :--- | :--- | :--- |
| **Acento clínico (Teal)** | Acción primaria, selección activa, foco clave | `#0f766e` (`teal-700`, hover `teal-800`, texto blanco ≥ 4.5:1) | `#14b8a6` / `#2dd4bf` (texto oscuro sobre claro, o texto claro sobre `teal-700`) |
| **Peligro / Alergia (Rojo)** | **Alerta roja permanente de alergias**, rechazo MUV, plazo 22 días vencido, acción destructiva | `bg-red-50 border-red-200 text-red-800` / acento `red-600` | `dark:bg-red-950/50 dark:border-red-900 dark:text-red-200` |
| **Advertencia (Ámbar)** | Plazo MUV próximo a vencer (≤ 5 días hábiles), pendiente de validación/confirmación | `bg-amber-50 border-amber-200 text-amber-800` / acento `amber-600` | `dark:bg-amber-950/50 dark:border-amber-900 dark:text-amber-200` |
| **Éxito (Verde)** | CUV validado, HCE firmada con hash SHA-256, turno Fluvia abierto | `bg-emerald-50 border-emerald-200 text-emerald-800` / acento `emerald-700` | `dark:bg-emerald-950/50 dark:border-emerald-900 dark:text-emerald-200` |
| **Información (Azul)** | Sincronización Google Calendar, notas de privacidad (cero PHI) | `bg-sky-50 border-sky-200 text-sky-800` / acento `sky-700` | `dark:bg-sky-950/50 dark:border-sky-900 dark:text-sky-200` |
| **Especialista Visitante (Violeta acotado)** | Exclusivamente indicador de franjas/citas de especialistas de visita recurrente | `border-s-violet-600 bg-violet-50/60 text-violet-800` | `dark:border-s-violet-400 dark:bg-violet-950/30 dark:text-violet-200` |

## 5. Tipografía

- **Interfaz:** `'Instrument Sans', ui-sans-serif, system-ui, sans-serif` (definida en `resources/css/app.css`).
- **Códigos y cifras técnicas:** `font-mono tabular-nums` para cédulas, CUPS, CIE-10/CIE-11, CUV, CUCON, signos vitales, horas y montos COP.

| Uso | Tamaño | Interlineado | Peso | Notas |
| :--- | :--- | :--- | :--- | :--- |
| Metadatos, badges, `<kbd>` | `12px` (`text-xs`) | `16px` (`leading-4`) | `400–500` | `tabular-nums`, sin tracking negativo |
| Etiquetas de campo, texto secundario | `13–14px` (`text-sm`) | `20px` (`leading-5`) | `400–500` | *Sentence case* |
| Cuerpo, ítems de navegación, celdas | `14px` (`text-sm`) | `20–22px` | `400–500` | Lectura clínica cómoda |
| Título de tarjeta / sección | `15–16px` (`text-base`) | `22–24px` | `500–600` | Sin punto final |
| Título de vista operativa | `20–24px` (`text-xl` / `text-2xl`) | `1.2` | `500–600` | Descriptivo del contexto |
| Cifra KPI principal | `24–30px` (`text-2xl` / `text-3xl`) | `1.1` | `500–600` | `tabular-nums` obligatorio |

## 6. Radios de Borde (Regla Anidada)

Regla: **`radio interno = radio externo − padding`**, nunca menor a `4px`.

| Elemento | Radio | Clase Tailwind |
| :--- | :--- | :--- |
| Keycap (`Ctrl + K`), tag compacto | `4–6px` | `rounded` / `rounded-md` |
| Input, select, botón, fila activa | `8px` | `rounded-lg` |
| Tarjeta estándar | `12px` | `rounded-xl` |
| Modal, panel principal | `16px` | `rounded-2xl` |

## 7. Íconos

- Set primario: **Heroicons** vía `<flux:icon>` (`fluxui-development`).
- Set secundario (solo si Heroicons no cubre un ícono clínico): **Lucide** importado con `php artisan flux:icon <nombre>`.
- Tamaño base: `size-4` (`16px`) en botones, inputs, tablas y navegación; `size-5` (`20px`) solo en encabezados puntuales.

## 8. Profundidad y Movimiento

- **Modo claro:** `shadow-xs` neutro solo donde aporte separación real; `shadow-lg` neutro solo en modales/dropdowns flotantes.
- **Modo oscuro:** Pasos de superficie + bordes hairline (`border-zinc-800`); evitar sombras difusas.
- **Curva única:** `cubic-bezier(0.22, 1, 0.36, 1)`.
- **Duraciones:** `120–180ms` (`duration-150`) en hover/press/toggles; `160–220ms` (`duration-200`) en menús/tooltips/modales.
- **Propiedades permitidas:** `color`, `background-color`, `border-color`, `opacity`, `transform` (`transition-colors`, `transition-opacity`, `transition-[transform,opacity]`) + `motion-reduce:transition-none`.
- **Prohibido:** `transition-all`, `hover:scale-*` en tarjetas, loops `animate-pulse` en estados estáticos y animaciones de `width`/`height`/`margin`.
