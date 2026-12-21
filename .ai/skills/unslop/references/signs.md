# Catálogo de Señales de Slop y Fallas UX (`clinica-app`)

Revisar en este orden — de mayor impacto para el usuario clínico a detalle visual. Cuando el detector `scripts/detect.js` puede señalar un patrón en código, su identificador aparece entre corchetes `[rule-id]`.

Unificación curada de `signs.md` (**unslop** por Damir Sokolovsky / `@heydamir`, CC BY 4.0) y `tells.md` + `web.md` (**unslop-anything** por Erkam Yaman, MIT), adaptada al stack Laravel + Livewire 4 + Flux UI Free + Tailwind v4 y al dominio salud en Colombia (`es-CO`).

---

## 1. Fricción de tarea clínica (Prioridad máxima)

- Controles frecuentes (agendar, abrir HCE, firmar, corregir RIPS) movidos, escondidos o que exigen más de 3 clics.
- Acciones destructivas (anular cita, eliminar borrador) colocadas pegadas a la acción primaria sin separación ni confirmación/undo.
- Modales para flujos que deben ser página o edición en línea; toasts fugaces para errores que el usuario debe corregir (ej. rechazo MUV).
- Estados activo, seleccionado, leído/no leído o bloqueado (HCE firmada) difíciles de distinguir, especialmente en modo oscuro.
- Cromo o márgenes exagerados que roban espacio útil a la HCE (3 columnas) o a la agenda diaria.
- Funcionalidades de IA futura o badges promocionales bloqueando o desplazando la tarea asistencial principal [`sparkle-icon`].

## 2. Veracidad y estados de interacción

- **Fallo de carga mostrado como estado vacío** (*"No hay citas hoy"* cuando falló la consulta o Livewire devolvió error) — Crítico.
- **Solo camino feliz:** ausencia de estados de carga (`<flux:skeleton>` / `data-loading`), vacío accionable, error con recuperación (`Reintentar`) o desconexión (`wire:offline`).
- Números inventados, totales calculados sobre una sola página de tabla o etiquetas engañosas (*"En vivo"* sobre datos viejos) [`invented-stat`, `unverified-claim`].
- Placeholders de prueba olvidados (`Lorem ipsum`, `John Doe`, `$123,456`, `[X]`) o **datos reales de pacientes (PHI/PII)** [`placeholder-content`].
- Alerta de alergia, estado MUV o especialista visitante comunicado **solo mediante color** sin texto o ícono complementario.
- Acciones irreversibles sin confirmación explícita; acciones reversibles interrumpidas por modales innecesarios donde basta un `Deshacer`.

## 3. Piso web y accesibilidad (No negociable)

- Click handler (`wire:click`, `x-on:click`, `onclick`) sobre `<div>`, `<span>` o `<article>` en lugar de `<button>` o `<a href>` [`clickable-div`].
- Contorno de foco eliminado (`outline-none` / `outline: none`) sin reemplazo `:focus-visible` visible [`focus-removed`], o estilos solo en `:hover` sin `:focus-visible` [`hover-no-focus`].
- Zoom deshabilitado (`user-scalable=no`, `maximum-scale=1`) [`zoom-disabled`] o tamaños de texto fijos que recortan texto al 200% de zoom [`fixed-text-size`].
- Controles solo-ícono (botones de acción en tabla/sidebar/modal) sin `aria-label` o texto accesible; imágenes informativas sin `alt` [`img-no-alt`].
- Inputs que usan `placeholder` en lugar de `<flux:label>` visible [`placeholder-label`], sin tipo/autocomplete adecuado o que pierden lo escrito tras un error de validación.
- Contenido oculto al cargar (`opacity: 0` esperando JS) [`hidden-at-rest`].
- Scroll horizontal no deseado a `375px` o controles tapados por barras sticky / modales.
- Valores truncados (`truncate` / `ellipsis`) en códigos largos (CUPS, CIE-10, CUV, nombres de pacientes) sin forma de leer el texto completo.
- URLs que rompen el botón Atrás del navegador o filtros/búsquedas importantes que no sobreviven recarga cuando corresponde.

## 4. Slop clásico (El "default 2023")

- Gradientes entre distintos tonos (`from-purple-*`, `from-indigo-* to-cyan-*`) en fondos, tarjetas, botones o navegación [`slop-gradient`].
- Acento morado/índigo por defecto de plantilla (`#4f46e5`, `#7c3aed`, `bg-indigo-600`) sin pertenecer a la marca [`default-accent`, `template-theme`].
- Texto con gradiente (`bg-clip-text text-transparent`) [`gradient-text`], sombras luminosas de color [`glow-shadow`], manchas/blobs difuminados [`decorative-blob`] o glassmorphism en paneles operativos [`glass-everywhere`].
- Emojis usados como íconos o decoración (`🔍`, `⚠️`, `📅`, `✨`, `🚀`, `✅`, `👤`) [`emoji-icon`] o chispas `✨` decorativas [`sparkle-icon`].
- Tarjetas dentro de tarjetas (`card > card`) [`nested-cards`].
- Badges estáticos tipo `PRO`, `Nuevo ✨`, `Beta 🚀` sin fecha de expiración ni utilidad operativa [`static-badge`].

## 5. El nuevo default genérico (El "falso minimalismo IA")

Evitar cambiar gradientes morados por la otra plantilla igual de reconocible:
- Todo envuelto en tarjetas blancas con borde gris y `shadow-sm` en rejillas uniformes donde una lista o sección con divisores comunica mejor jerarquía.
- Un ícono metido dentro de un cuadro redondeado tintado al inicio de cada fila o tarjeta [`icon-tile`].
- Una franja gruesa de color pegada al borde izquierdo de cada panel que no sea alerta, callout ni indicador real de especialista visitante [`edge-stripe`].
- Un puntito de color junto a cada etiqueta sin representar un estado real accionable [`status-dot`].
- Encabezados de sección genéricos (`Resumen`, `Acciones rápidas`, `Actividad reciente`) en mayúsculas pequeñas con tracking ancho (`uppercase tracking-widest`) [`tracked-caps-label`].
- Numeración decorativa (`01`, `02`, `03`) en tarjetas que no son pasos secuenciales [`decorative-numbering`].
- Puntuación de plantilla repetida en cada fila (`Clínica · Consulta · Hoy`) o flechas pegadas a cada botón/enlace (`Ver más →`) [`template-punctuation`].
- Una palabra resaltada en color de acento dentro de cada titular [`accent-word`].
- Subtítulos grises bajo cada título repitiendo lo mismo con otras palabras; fila fija de 3–4 KPIs arriba desplazando el trabajo principal.
- Pesos extremos (`font-extrabold` / `font-black`, 800–900) [`heavy-weight`], fuente `Inter` sin elección de marca [`default-font`], valores fuera de la grilla `4px` (`mt-[13px]`, `gap-[7px]`) [`off-grid-spacing`] o proliferación de radios/pesos arbitrarios [`token-sprawl`].

## 6. Copy (`es-CO` clínico) y errores normativos

- Saludos ocupando espacio principal (`¡Bienvenido de nuevo, Dr. Pérez! 👋`) [`welcome-back`].
- Palabras infladas (*potencia, revolucionario, mágico, sin fricción, todo en uno*) [`buzzword-copy`], signos de exclamación (`!`, `!!`) o eslóganes cortados (`Agenda. Atiende. Factura.`) [`staccato-slogan`].
- Errores genéricos sin causa ni salida (`¡Ups! Algo salió mal`) [`oops-error`], o **errores MUV/DIAN mostrados como código crudo (`RVC014`) o JSON** sin indicar campo afectado ni botón `Corregir y reenviar`.
- Botones vagos (`Enviar`, `Aceptar`) donde un verbo concreto da seguridad (`Firmar evolución`, `Reenviar al MUV`, `Agendar cita`) [`vague-button`].
- Texto que narra la interfaz (`Haz clic en el botón de abajo para...`, `Usa el formulario superior...`) [`narrated-ui`], notas tranquilizadoras genéricas bajo botones [`reassurance-note`] o rayas em-dash (`—`) abusivas en copy corto [`em-dash`].
- Puntos finales en títulos, botones, etiquetas o badges; variaciones numéricas sin referencia (`+12%` en lugar de `+12% vs mes anterior`).

## 7. Flux UI Free, Tailwind v4 y `livewire/blaze`

- Uso de componentes o props exclusivos de **Flux Pro** no disponibles en la edición Free.
- SVGs inline hechos a mano existiendo `<flux:icon>` (Heroicons o Lucide vía `php artisan flux:icon`), o íconos genéricos de marketing (`Zap`, `Rocket`, `Shield`) sin relación con la acción [`default-lucide`].
- Clases deprecadas de Tailwind v3 (`bg-opacity-*`, `flex-shrink-*`, `flex-grow-*`) o márgenes entre hermanos en lugar de `gap-*`.
- **`fold: true` de `livewire/blaze`** en componentes que dependen de `auth()`, `tenant_id`, sesión, CSRF o datos de pacientes — Crítico de seguridad multi-tenant.

## 8. Movimiento y pistas estáticas de rendimiento

- `transition-all` [`transition-all`], tarjetas que crecen en hover (`hover:scale-*`) [`hover-scale`], puntos/badges pulsando sin ser señal en vivo [`decorative-pulse`], animaciones de propiedades de layout (`width`, `height`, `top`, `left`, `margin`) [`animate-layout`], contadores que suben desde cero [`count-up`] o cada tarjeta volando al entrar [`entrance-everywhere`].
- Animaciones sin soporte `prefers-reduced-motion` / `motion-reduce:` [`reduced-motion`].
- **Pistas estáticas de rendimiento** (siempre reportar como *sospechadas*, nunca como perfiladas): listas masivas sin paginación/lazy-loading, imágenes sin `width`/`height` (CLS), consultas N+1 dentro de vistas Livewire o exceso de re-renders sin `@island` / `wire:key`.
