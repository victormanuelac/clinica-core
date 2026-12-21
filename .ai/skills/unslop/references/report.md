# Reporte, Rúbrica de 24 Puntos y Autochequeo (`clinica-app`)

Adaptado de `report.md`, `treatment.md` y `performance.md` de **unslop-anything** (Erkam Yaman, MIT) y el checklist de **unslop** (Damir Sokolovsky / `@heydamir`, CC BY 4.0).

---

## 1. Severidades y Críticos a Primera Vista (*High on Sight*)

- **Crítico:** Bloquea o rompe una tarea clínica, muestra datos falsos/engañosos, impide leer/alcanzar un control primario o expone riesgo de seguridad multi-tenant/PHI.
- **Notable:** Vuelve lenta o confusa la tarea, incumple el piso web o evidencia *slop* visual claro.
- **Menor:** Pulido puntual que no frena la tarea (máximo 8 ítems listados; resumir el resto en conteo).
- **Consultar antes:** Cualquier cambio que mueva controles frecuentes, altere la navegación, la identidad visual o el flujo clínico acordado.

### Críticos a primera vista (basta uno para marcar la pantalla como "no lista")
- Control interactivo sin nombre accesible o sin indicador `:focus-visible`.
- Control alcanzable con ratón pero inaccesible con teclado (`clickable-div`, trampa de foco), o acción de teclado sin efecto visible.
- Contenido recortado a `375px` o al `200%` de zoom, o barra fija tapando un input enfocado.
- Significado clínico/regulatorio transmitido **solo por color** (ej. alergia, estado MUV).
- Acción destructiva sin confirmación ni opción de deshacer.
- Error sin camino de recuperación, o valor crítico truncado (CUPS/CIE-10/CUV/alergia) sin forma de leerlo completo.
- Fallo de carga mostrado como estado vacío, o formulario que reporta éxito sin haber enviado nada.
- Uso de `fold: true` de `livewire/blaze` en componentes dependientes de `auth()`, `tenant_id`, sesión, CSRF o PHI.

---

## 2. Regla de Evidencia y Rendimiento

- Cada hallazgo cita **`archivo:línea`** y describe lo que el código hace actualmente + corrección específica.
- Si solo se revisó código (sin navegador ni captura), marcar como `No verificado` cualquier aspecto visual/runtime que no se pudo comprobar; nunca inventar defectos ni marcar como pasado lo que no se ejecutó.
- Si una misma causa raíz se repite en varios lugares, reportarla una sola vez indicando el conteo.
- **Rendimiento:** Jamás puntuar rendimiento desde código estático. Incluir siempre la línea `Rendimiento: No perfilado.` (con pistas estáticas marcadas como *sospechadas* si las hay) salvo que se haya medido con herramientas reales (Lighthouse/DevTools/Clockwork).

---

## 3. Rúbrica de 24 Puntos (6 Dimensiones × 0–4)

Si la revisión fue solo desde código, anteponer `~` a los puntajes estimados de *Ajuste web/Flux*, *Estados* y *Accesibilidad*.

| Dimensión | Qué evalúa | 0 | 4 |
| :--- | :--- | :--- | :--- |
| **Ruta de tarea** | ¿El médico/recepcionista completa la tarea en ≤ 3 clics, con controles esperables y sin estorbos? | Tarea bloqueada o interrumpida | Directa, rápida, teclado y ratón fluidos |
| **Veracidad** | ¿Etiquetas, cifras, alertas y estados dicen la verdad (sin falsos vacíos ni datos inventados)? | Fallos como vacío o datos falsos | Cada cifra, estado y error MUV es veraz |
| **Ajuste web / Flux** | Botones/enlaces reales, URLs/Atrás funcionales, `<flux:*>` Free, Tailwind v4, zoom activo | `div` clicables, Flux Pro o web rota | Plataforma nativa limpia y predecible |
| **Estados e interacción** | Carga (`skeleton`/`data-loading`), vacío, error recuperable, offline, foco, press y guardado SOAP | Solo camino feliz | Todos los estados diseñados y alcanzables |
| **Accesibilidad** | Contraste `≥ 4.5:1`, objetivos `≥ 24/44px`, zoom `200%`, lector de pantalla, `motion-reduce` | Inusable con teclado o zoom | Etiquetado, ordenado y escalable |
| **Especificidad clínica** | ¿Se siente como `clinica-app` o como una plantilla genérica (vieja o nueva)? | Podría ser cualquier SaaS genérico | Claridad clínica y precisión tabular propias |

**Bandas sobre 24:** `21–24` Listo (pulido menor) · `16–20` Ambulatorio (corregir dimensiones débiles) · `11–15` Requiere intervención · `0–10` Crítico (empezar por Críticos y Ruta de tarea).

---

## 4. Formato de Reporte

```text
Diagnóstico UI/UX — clinica-app
Veredicto: <una frase directa y específica nombrando lo más importante, sin relleno>
Alcance: <vistas/rutas, tareas principales, y si se revisó en ejecución o solo código>
Puntaje: <total>/24 (<banda>)  Tarea <n> · Veracidad <n> · Web/Flux <n> · Estados <n> · Accesibilidad <n> · Especificidad <n>
Rendimiento: <"No perfilado." + pistas estáticas sospechadas, o medición real>

Crítico
- <archivo:línea> <qué ocurre y a quién afecta> -> <corrección concreta>

Notable
- <archivo:línea> <qué ocurre> -> <corrección concreta>

Menor
- <archivo:línea> <qué ocurre> -> <corrección concreta>

Consultar antes
- <archivo:línea> <qué ocurre> -> <cambio propuesto y su impacto para el usuario>

A conservar
- <qué ya está bien resuelto y debe mantenerse intacto>

No verificado
- <todo lo que no se pudo comprobar: siempre incluir rendimiento si no se perfiló, y captura/zoom/dark si solo fue revisión de código>
```

Omitir secciones vacías excepto `No verificado`. En modo `scan`, omitir la línea `Puntaje`.

### Al finalizar un `treat`
1. Resumir cambios por vista + nueva puntuación (`Tarea 2 -> 4`, etc.).
2. Incluir la lista **`Copy reescrito`** si se modificó algún texto de interfaz:
   ```text
   Copy reescrito
   - <archivo:línea> "<antes>" -> "<después>" (<regla o señal>)
   ```
3. Responder en una línea cada punto del autochequeo final:
   - **Cubrir el logo:** ¿La pantalla se reconoce como `clinica-app` y no como cualquier SaaS genérico?
   - **Contenedores:** ¿Disminuyeron tarjetas anidadas, bordes redundantes y fondos tintados?
   - **Color con significado:** ¿Todo color comunica acción o estado clínico/regulatorio real y es legible sin depender solo del color?
   - **Tarea y wiring:** ¿Las tareas clave siguen en ≤ 3 clics y `record.js --check` pasó sin pérdidas?
   - **Detector y Blaze:** ¿`detect.js` quedó limpio (o con excepciones justificadas) y cero `fold: true` inseguro?
   - **No verificado:** Declarar qué quedó pendiente de validación en navegador real o perfilado.
