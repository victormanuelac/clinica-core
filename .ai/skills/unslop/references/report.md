# Reporte, Rúbrica de 24 Puntos y Autochequeo Stark Sand (`clinica-app`)

---

## 1. Severidades y Críticos a Primera Vista (*High on Sight*)

- **Crítico:** Bloquea o rompe una tarea clínica, muestra datos falsos/engañosos, impide leer/alcanzar un control primario o expone riesgo multi-tenant/PHI.
- **Notable:** Vuelve lenta o confusa la tarea, incumple el piso web o rompe reglas núcleo de Stark Sand (modo oscuro accidental, falta de foco, hex sueltos en código nuevo, `transition-all`).
- **Menor:** Pulido puntual (máximo 8 ítems listados; resumir el resto).
- **Consultar antes:** Cualquier cambio que mueva controles frecuentes, altere navegación o flujos clínicos.

### Críticos a primera vista
- Control sin nombre accesible o sin `:focus-visible`.
- Control alcanzable con ratón pero inaccesible con teclado (`clickable-div`, trampa de foco).
- Contenido recortado a `375px` o `200%` de zoom, o barra fija tapando un input enfocado.
- Significado clínico/regulatorio transmitido **solo por color**.
- Acción destructiva sin confirmación ni undo.
- Error sin recuperación, valor crítico truncado sin forma de leerlo completo o fallo de carga mostrado como vacío.
- `fold: true` de `livewire/blaze` en componente con `auth()`, `tenant_id`, sesión, CSRF o PHI.

---

## 2. Evidencia y Rendimiento

- Citar siempre **`archivo:línea`**. Lo no comprobado en navegador va en `No verificado`.
- Incluir siempre `Rendimiento: No perfilado.` (con pistas estáticas *sospechadas* si las hay) salvo medición real.

---

## 3. Rúbrica de 24 Puntos (6 Dimensiones × 0–4)

Anteponer `~` a *Ajuste web/Stark*, *Estados* y *Accesibilidad* cuando la revisión sea solo de código.

| Dimensión | Qué evalúa | 0 | 4 |
| :--- | :--- | :--- | :--- |
| **Ruta de tarea** | Flujos en ≤ 3 clics, HCE 3 columnas, teclado `Ctrl + K` | Bloqueada o confusa | Directa y fluida |
| **Veracidad** | Sin falsos vacíos, sin datos inventados, errores MUV humanos | Engañosa | Veraz y accionable |
| **Ajuste web / Stark Sand** | `<button>`/`<a href>`, URLs, `<x-stark-*>`, tema claro arena/crema, sombras duras | `div` clicables, modo oscuro, genérico | Plataforma nativa + Stark Sand puro |
| **Estados e interacción** | Carga, vacío, error, offline, foco, pulsación `stark-button`, autoguardado | Solo camino feliz | Todos alcanzables |
| **Accesibilidad** | Contraste `≥ 4.5:1`, objetivos `≥ 24/44px`, zoom `200%`, lector, `motion-reduce` | Inusable | Etiquetada y escalable |
| **Especificidad clínica** | Se reconoce como `clinica-app` (ecosistema Fluvia) y no plantilla genérica | Genérico | Identidad clínica + Stark Sand |

**Bandas:** `21–24` Listo · `16–20` Ambulatorio · `11–15` Requiere intervención · `0–10` Crítico.

---

## 4. Formato de Reporte y Autochequeo Post-`treat`

```text
Diagnóstico UI/UX — clinica-app
Veredicto: <una frase directa y específica>
Alcance: <vistas/rutas, tareas, ejecución o código>
Puntaje: <total>/24 (<banda>)  Tarea <n> · Veracidad <n> · Web/Stark <n> · Estados <n> · Accesibilidad <n> · Especificidad <n>
Rendimiento: <"No perfilado." + pistas sospechadas, o medición real>
```

Al terminar un `treat`:
1. Mostrar `Copy reescrito` por cada cadena modificada (`archivo:línea "antes" -> "después"`).
2. Confirmar en una línea:
   - **Tema Stark Sand:** ¿Sin `dark:`, sin `@fluxAppearance`, usando tokens `stark-*`, `Space Grotesk` + `Figtree` y sombras `shadow-brutal*`?
   - **Contenedores y color:** ¿Sin tarjetas anidadas innecesarias y cada color ligado a significado clínico/acción?
   - **Wiring y detector:** ¿`record.js --check` y `detect.js` sin pérdidas ni hallazgos notables nuevos?
   - **Blaze y no verificado:** ¿Cero `fold: true` inseguro y qué quedó pendiente en navegador real?
