---
name: unslop
description: >-
  Audits, scores, and refines Livewire, Blade, and Stark Sand / Flux UI screens
  in clinica-app to eliminate AI-generated UI/UX ("slop", old and new defaults),
  enforce web accessibility and clinical truthfulness, protect Livewire/HTML
  wiring, and verify visual fidelity to the Stark Sand design system without
  altering short-learning-curve clinical UX or Colombian healthcare domain rules.
  Supports review, treat, and scan modes with deterministic static analysis.
  Use when auditing, reviewing, polishing, or cleaning up Blade/Livewire views,
  dashboards, clinical forms (HCE), agenda views, or FEV-RIPS panels. Do not use
  for backend-only PHP logic, migrations, RIPS serialization, or pure API work.
license: CC-BY-4.0 AND MIT
metadata:
  authors: Damir Sokolovsky (unslop, CC-BY-4.0) & Erkam Yaman (unslop-anything, MIT) — unified and adapted for clinica-app + Stark Sand
  upstream_unslop: https://github.com/heydamir/unslop
  upstream_unslop_anything: https://github.com/erkamyaman/unslop-anything
---

# Unslop — Auditoría UX/UI, Detección Estática y Craft Stark Sand (`clinica-app`)

Skill unificada y curada para `clinica-app` que combina:
- **Craft visual, triaje y 8 pasadas ordenadas** de **unslop** por Damir Sokolovsky ([@heydamir](https://x.com/heydamir), [heydamir/unslop](https://github.com/heydamir/unslop), licencia **CC BY 4.0**).
- **Prioridad UX funcional, piso web de accesibilidad, rúbrica de 24 puntos, escalera de corrección, anti-"nuevo default" y scripts deterministas** (`detect.js`, `record.js`, `dom-probe.js`) de **unslop-anything** por Erkam Yaman ([erkamyaman/unslop-anything](https://github.com/erkamyaman/unslop-anything), licencia **MIT**, ver [scripts/LICENSE.MIT](scripts/LICENSE.MIT)).
- **Reglas del sistema de diseño propio del proyecto: Stark Sand** (`docs/09_sistema_diseno_stark_sand.md` y `.ai/skills/stark-sand-ui/SKILL.md`).

Conservar ambos créditos en copias o adaptaciones.

Los usuarios de software clínico no abandonan una app por su paleta: la abandonan cuando una acción clave se movió, un fallo de red parece una lista vacía, un modal bloquea el teclado o una pantalla satura la vista tras 8 horas de consulta. **Primero se revisa la tarea clínica, la veracidad y la accesibilidad; después el oficio visual Stark Sand.**

---

## Modos de Uso

| Modo | Cuándo usarlo | Dónde se detiene |
| :--- | :--- | :--- |
| **`review [vistas]`** | Auditar, evaluar o criticar pantallas sin editar código (por defecto ante *"revisa"*, *"audita"*, *"evalúa"*). | Reporte con puntaje `/24`, evidencia `archivo:línea` y `No verificado` |
| **`treat [vistas]`** | Diagnosticar, proteger wiring, corregir y verificar (por defecto ante *"pule"*, *"mejora"*, *"unslop"*, *"arregla la UI"*). | Cambios verificados, `record.js --check` limpio y lista `Copy reescrito` |
| **`scan [ruta]`** | Pasada rápida de código únicamente con el detector determinista (`detect.js`). | Lista triada por severidad (sin puntaje ni edición) |

---

## Frontera con las Skills Existentes (Cero Conflictos)

| Dominio | Skill responsable | Relación con `unslop` |
| :--- | :--- | :--- |
| Sistema visual y componentes propios | `stark-sand-ui` | Fuente de diseño: tokens `stark-*`, `Space Grotesk` + `Figtree`, bordes `2px–2.5px`, `shadow-brutal*`, `<x-stark-*>`, tema claro único. |
| Componentes `<flux:*>` e íconos | `fluxui-development` | Usar **Flux UI Free** estilizado con Stark Sand cuando no exista `<x-stark-*>`. Heroicons por defecto; Lucide solo vía `php artisan flux:icon`. |
| Utilidades y tokens CSS v4 | `tailwindcss-development` | Tailwind CSS v4 (`@theme` en `resources/css/app.css`, `gap`, cero utilidades v3 deprecadas). |
| Reactividad y Livewire 4 | `livewire-development` | Formato SFC/MFC/Class, `wire:navigate`, `@island`, `data-loading`. |
| Compilación Blade | `blaze-optimize` | **PROHIBIDO** `fold: true` en componentes que lean `auth()`, sesión, CSRF, `tenant_id` o datos de pacientes (PHI). |
| Estándares web / HTML moderno | `modern-web-guidance` | Formularios, foco accesible, `<dialog>`, popovers nativos y CWV. |

---

## Invariantes Clínicos y de Diseño (No Negociables)

1. **Regla de los 3 Clics y HCE en 3 Columnas:** Nunca ocultar acciones frecuentes ni fragmentar en pestañas la HCE (contexto izquierda · SOAP/CIE/CUPS centro · salidas/RIPS/firma derecha).
2. **Seguridad del paciente:** Alerta roja permanente de alergias (`stark-danger`), bloqueo de HCE firmada (`stark-success`) y semáforo 22 días MUV visibles al instante y **nunca solo por color**.
3. **Tema claro único Stark Sand:** Sin modo oscuro (`class="dark"`, `@fluxAppearance`, `dark:`). Superficies `stark-bg` (`#F5F0EA`) y `stark-surface` (`#FDFAF6`), bordes `#1C1008`, sombras duras `shadow-brutal*`, acento primario `stark-brand` (`#C2410C`).
4. **Privacidad estricta (Ley 1581):** Cero datos reales de pacientes en vistas o seeds; usar datos sintéticos creíbles (jamás `[X]` ni `123,456`).
5. **Idioma `es-CO`:** Español de Colombia, `America/Bogota`, COP consistente y errores MUV traducidos a lenguaje humano.

---

## Flujo de Trabajo

### Paso 1. Delimitar alcance y leer el contexto real
Leer las vistas Blade/Livewire y `resources/css/app.css`. Nombrar las 1 o 2 tareas principales. Si la app está corriendo y hay navegador/DOM probe (`scripts/dom-probe.js`), verificar en `375px`, `768px`, `1280px`, `1920px` y zoom `200%` (solo tema claro Stark Sand). Si solo se revisa código, declararlo en `No verificado`.

### Paso 2. Lectura como tres usuarios clínicos (antes del detector)
Recorrer la tarea como: (1) usuario nuevo en su primer día (`< 1 día` aprendizaje), (2) usuario frecuente con teclado (`Ctrl + K`, `Tab`, `Enter`, `Esc`), y (3) usuario con zoom al `200%` o lector de pantalla.

### Paso 3. Ejecutar el detector determinista (cero dependencias)
```bash
node .ai/skills/unslop/scripts/detect.js --platform web <rutas> --json
```
- **Cada hit es una pista, no un veredicto:** confirmar en `archivo:línea` antes de reportar.
- **Excepciones deliberadas de Stark Sand:** `shadow-brutal*` (sombras duras en `#1C1008`) son del sistema, **no** `glow-shadow`; mayúsculas en `<x-stark-button>`, `<x-status-badge>` y `<th>` son deliberadas, mientras que en títulos de sección/etiquetas sí son `tracked-caps-label`.
- Silenciar falsos positivos confirmados solo con `{{-- unslop-anything-ignore <rule-id> --}}` o `/* unslop-anything-ignore <rule-id> */`.

### Paso 4. Diagnosticar y puntuar
Consultar [references/signs.md](references/signs.md) y [references/report.md](references/report.md). Priorizar **Fricción de tarea → Veracidad/Estados → Piso web/Accesibilidad → Oficio Stark Sand**. En `review` o `scan`, entregar reporte y detenerse.

### Paso 5. Triaje honesto (solo en `treat`)
- **Heavy:** múltiples fallas o puntaje `<= 2` en *Ruta de tarea* o *Veracidad* → presentar plan y confirmar antes de editar (salvo instrucción directa).
- **Light (Modo Polish):** corregir solo hallazgos confirmados respetando `<x-stark-*>` y estructura.
- **Saludable:** decirlo claro; máximo 2–3 micro-ajustes opcionales y no tocar nada sin permiso.

### Paso 6. Proteger el wiring antes de editar (solo en `treat`)
```bash
node .ai/skills/unslop/scripts/record.js --file /tmp/unslop-wiring.json <rutas>
```

### Paso 7. Aplicar correcciones (Escalera de costo + 8 Pasadas Stark Sand)
**Orden:** 1) Tokens (`resources/css/app.css`) → 2) Componentes (`resources/views/components`) → 3) Pantallas (`Crítico → Notable → Menor`).

**Escalera de costo:** Borrar ruido → usar `<x-stark-*>` / HTML nativo / Flux Free → reutilizar token `stark-*` → ajustar escala de [references/tokens.md](references/tokens.md) → nuevo wrapper solo si es indispensable.

**Las 8 pasadas:**
1. **Spacing:** Grilla `4px`, `gap-*` entre hermanos, cero valores arbitrarios fuera de componentes `stark-*`.
2. **Color:** Solo tokens `stark-*`, tema claro único (cero `dark:`), un acento `stark-brand`, semánticos estrictos y cero gradientes/glows.
3. **Icons:** Cero emojis; `<flux:icon>` (`size-4` / `size-5`) en color heredado o semántico real.
4. **Copy (`es-CO`):** Títulos operativos sin saludos ni exclamaciones, sin punto final en etiquetas/botones, deltas con comparación, errores MUV humanos, editando en fuente de traducción si usa `__()` / `lang/`.
5. **Type:** `Space Grotesk` (`font-display`) + `Figtree` (`font-sans`) + `font-mono tabular-nums`, mayúsculas **solo** en botones/badges/`<th>`, `font-black` **solo** en `<h1>`, mínimo `11px`, sin cursiva de énfasis.
6. **Layout:** Sidebar `272px` en escritorio, HCE 3 columnas, una acción primaria por bloque, sin scroll horizontal a `375px` ni recorte a `200%`.
7. **Details:** Bordes `2px–2.5px` `stark-dark`, sombras `shadow-brutal*`, radios `6px`/`rounded-sm`/`rounded-xs` anidados, sin `style="..."` en línea (salvo PDFs/correos/`status-badge`), estados `loading`/`empty`/`error` reales.
8. **Motion:** Pulsación `hover:-translate-y-0.5` / `active:translate-y-0.5`, cero `transition-all`, cero `hover:scale-*`, `animate-pulse` solo en señales en vivo, soporte `prefers-reduced-motion` y `data-loading`.

### Paso 8. Verificación obligatoria
1. Re-ejecutar `detect.js --platform web <rutas> --json`.
2. Ejecutar `node .ai/skills/unslop/scripts/record.js --check --file /tmp/unslop-wiring.json` (restaurar cualquier enlace, `wire:*` o `data-test` perdido).
3. Pasar autochequeo de [references/report.md](references/report.md), `npm run build` si cambió CSS/JS, y Pest/Pint si cambió PHP/Livewire.
