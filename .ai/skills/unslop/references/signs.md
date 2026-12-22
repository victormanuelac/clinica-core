# Catálogo de Señales de Slop y Desviaciones Stark Sand (`clinica-app`)

Revisar en orden de impacto para el usuario clínico. Los identificadores `[rule-id]` corresponden a `scripts/detect.js`.

---

## 1. Fricción de tarea clínica (Prioridad máxima)

- Controles frecuentes movidos, escondidos o con más de 3 clics.
- Acciones destructivas pegadas a la acción primaria sin confirmación/undo.
- Modales para flujos que deben ser página o edición en línea; toasts fugaces para errores accionables (ej. rechazo MUV).
- Estados activo, seleccionado o bloqueado (HCE firmada) difíciles de distinguir.
- Funcionalidades IA o promos bloqueando la tarea principal [`sparkle-icon`].

## 2. Veracidad y estados de interacción

- **Fallo de carga mostrado como estado vacío** (*"No hay citas hoy"* tras error de red) — Crítico.
- Ausencia de estados `loading`, `empty` accionable, `error` con reintento o `offline` (`wire:offline`).
- Cifras inventadas, placeholders (`Lorem ipsum`, `John Doe`, `$123,456`, `[X]`) o **PHI real** [`invented-stat`, `unverified-claim`, `placeholder-content`].
- Alerta de alergias, semáforo MUV o especialista visitante comunicado **solo por color** (sin texto, ícono ni `.schedule-stripes`).

## 3. Piso web y accesibilidad

- `<div>`/`<span>` clicables en lugar de `<button>` o `<a href>` [`clickable-div`].
- `outline-none` sin reemplazo `:focus-visible` visible (`ring-2 ring-stark-dark`) [`focus-removed`, `hover-no-focus`].
- Zoom deshabilitado [`zoom-disabled`] o recorte al `200%` [`fixed-text-size`].
- Controles solo-ícono sin `aria-label`; imágenes informativas sin `alt` [`img-no-alt`].
- Inputs sin `<label for>` visible [`placeholder-label`] o tamaño `< 16px` en móvil.
- Contenido oculto al cargar (`opacity: 0` esperando JS) [`hidden-at-rest`] o scroll horizontal a `375px`.

## 4. Desviaciones de Stark Sand y Slop Clásico

- Uso de **modo oscuro** (`class="dark"`, `@fluxAppearance`, variantes `dark:`) en una app de tema claro único Stark Sand.
- Fondo blanco puro (`bg-white`) o grises fríos genéricos (`bg-zinc-*`, `bg-slate-*`) en lugar de `stark-bg` (`#F5F0EA`), `stark-surface` (`#FDFAF6`) y `stark-surface2` (`#EDE8E0`).
- Hexadecimales sueltos (`bg-[#...]`) o colores sueltos (`red-500`, `green-600`, `indigo-600`) en lugar de tokens `stark-*` [`default-accent`, `template-theme`].
- Sombras difusas suaves (`shadow-md`, `shadow-lg` estándar), brillos de color [`glow-shadow`], gradientes entre matices [`slop-gradient`], texto en degradado [`gradient-text`], blobs [`decorative-blob`] o glassmorphism [`glass-everywhere`].
- Emojis como íconos [`emoji-icon`] o chispas `✨` [`sparkle-icon`].
- Tarjetas anidadas innecesarias (`card > card`) [`nested-cards`].
- Estilos `style="..."` en línea fuera de PDFs/correos/`status-badge`.

## 5. Tipografía y "Nuevo Default Genérico"

- `uppercase tracking-*` aplicado fuera de `<x-stark-button>`, `<x-status-badge>` y `<th>` (ej. en títulos de sección o labels de formulario) [`tracked-caps-label`].
- `font-black` o `font-extrabold` fuera de `<h1>` [`heavy-weight`].
- Texto menor a `11px` (ej. `text-[10px]`).
- Fuente `Inter` en lugar de `Space Grotesk` + `Figtree` [`default-font`].
- Íconos metidos en cuadros tintados repetitivos [`icon-tile`], puntitos decorativos sin estado [`status-dot`], numeración decorativa `01/02/03` [`decorative-numbering`] o puntuación de plantilla (`·` / `→` en todo) [`template-punctuation`].
- Valores fuera de la grilla `4px` fuera de componentes `stark-*` [`off-grid-spacing`], o radios inconsistentes [`token-sprawl`].

## 6. Copy (`es-CO` clínico) y errores normativos

- Saludos (`¡Bienvenido! 👋`) [`welcome-back`], exclamaciones, palabras infladas [`buzzword-copy`], errores genéricos (`¡Ups!`) [`oops-error`], botones vagos (`Enviar`) [`vague-button`], narración UI [`narrated-ui`], notas tranquilizadoras [`reassurance-note`] o rayas `—` en copy corto [`em-dash`].
- Códigos MUV/DIAN crudos sin traducción humana ni botón `Corregir y reenviar`.
- Puntos finales en etiquetas/botones o variaciones sin referencia (`vs mes anterior`).

## 7. Flux UI Free, Tailwind v4, Blaze y Movimiento

- Uso de componentes **Flux Pro** o clases deprecadas Tailwind v3.
- `fold: true` de `livewire/blaze` en componentes con `auth()`, `tenant_id`, sesión, CSRF o PHI — Crítico.
- `transition-all` [`transition-all`], `hover:scale-*` en tarjetas [`hover-scale`], `animate-pulse` en elementos no vivos [`decorative-pulse`], animación de layout [`animate-layout`], `count-up` [`count-up`] o falta de `prefers-reduced-motion` [`reduced-motion`].
- Pistas estáticas de rendimiento (siempre reportar como *sospechadas*): listas sin paginación, imágenes sin dimensiones, N+1 en Livewire.
