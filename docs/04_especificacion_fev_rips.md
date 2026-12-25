# 04. Especificación Técnica FEV-RIPS (Resolución 948 de 2026) e Integración MUV

**Normativa rectora:** Resolución 948 del 14 de mayo de 2026 (deroga la Resolución 2275 de 2023) y Documentos Técnicos 1 y 2 publicados en el micrositio de SISPRO del Ministerio de Salud y Protección Social.

---

## 1. Cambios Normativos Clave que Impactan el Diseño Técnico

1. **Validación Conjunta Obligatoria (FEV + RIPS → CUV):** El archivo JSON de RIPS no tiene validez aislada para cobro; debe validarse conjuntamente con el XML de la Factura Electrónica de Venta (FEV con Anexo Técnico Sector Salud) ante el **Mecanismo Único de Validación (MUV)** para obtener el **Código Único de Validación (CUV)**.
2. **Plazo Perentorio de 22 Días Hábiles:** Existe un límite estricto de 22 días hábiles para radicar la factura soportada con su CUV ante la entidad pagadora (EPS/aseguradora).
3. **Nuevos Campos Obligatorios 2026:**
   * Soporte para **CIE-10 y CIE-11** (código y denominación diagnóstica).
   * **CUCON:** Código Único de Contrato generado en SIIFA. Va en el XML de la factura, **no** en el JSON RIPS.
   * **`codigoVIDA`:** identificador de la atención en IHCE, por servicio. Se informa `null` hasta que IHCE opere.
   * **`registroSIRAS`:** a nivel de usuario; obligatorio cuando `tipoUsuario` es `10` (SOAT).
   * **`vrDispensacion`:** exclusivo de gestores farmacéuticos con compra directa de la EPS; una IPS informa `0`.
4. **Endurecimiento de Reglas (Junio 2026):** 16 reglas de validación que anteriormente emitían advertencias pasaron a generar **rechazo automático**.
5. **Motor de Reglas Desacoplado:** Dado que las reglas técnicas se actualizan dinámicamente vía Documentos Técnicos 1 y 2 en SISPRO, el pre-validador local debe construirse con reglas versionables por configuración/catálogo, nunca quemadas en condicionales monolíticos.

---

## 2. Escenarios Operativos Soportados

| Escenario | XML FEV DIAN | `numFactura` en JSON | `tipoNota` en JSON | Objetivo |
| :--- | :---: | :--- | :--- | :--- |
| **FEV + RIPS (Estándar)** | Sí | Número de factura (ej. `FEV10245`) | `null` | `✅` Soporte clínico de consulta/procedimiento facturado. |
| **RIPS sin Factura** | No | `null` | `"RS"` | `✅` Reporte asistencial sin FEV. `numNota` lleva un consecutivo propio (`RSF-00001`) y los valores van en `0`. |
| **Nota de Ajuste de RIPS** | Referencia FEV | Número de factura original | `"NA"` | `✅` Corregir errores clínicos (diagnóstico, CUPS, finalidad) **sin alterar montos** de la factura electrónica. |
| **Nota Crédito / Débito** | Sí (NC/ND DIAN) | Número de factura afectada | `"NC"` / `"ND"` | `🔭` Fase posterior (enum y rutas Docker SISPRO preparados; falta emisión fiscal NC/ND DIAN y UI). |
| **Modalidad Cápita / Agrupada** | Sí (1 FEV periódica) | Número de factura del periodo | `null` | `🔭` Fase posterior (contratos `capita` registrados; falta consolidación multi-usuario/multi-atención por periodo). |

> **Una sola vía por atención:** una atención se reporta con FEV o como RIPS sin factura, nunca por ambas. Al facturar, el borrador sin factura pasa a `superseded`; si el RIPS sin factura ya se envió, la atención no puede facturarse. La FEV exige atención cerrada y valor mayor que cero.

---

## 3. Estructura del JSON RIPS (Ejemplo Comentado — Res. 948 de 2026)

> Estructura según el Documento Técnico 1 v002 (26 de junio de 2026). Antes de pasar a producción debe contrastarse con la última revisión publicada en SISPRO. Las tablas oficiales están en `config/rips_tables.php`.

```json
{
  "numDocumentoIdObligado": "901234567",
  "numFactura": "CLIN10452",
  "tipoNota": null,
  "numNota": null,
  "usuarios": [
    {
      "tipoDocumentoIdentificacion": "CC",
      "numDocumentoIdentificacion": "1098765432",
      "tipoUsuario": "01",
      "fechaNacimiento": "1988-05-14",
      "codSexo": "F",
      "codPaisResidencia": "170",
      "codMunicipioResidencia": "76622",
      "codZonaTerritorialResidencia": "02",
      "incapacidad": "NO",
      "consecutivo": 1,
      "codPaisOrigen": "170",
      "registroSIRAS": null,
      "servicios": {
        "consultas": [
          {
            "codPrestador": "766220123401",
            "fechaInicioAtencion": "2026-12-18 09:30",
            "numAutorizacion": "AUT-2026-88412",
            "codConsulta": "890201",
            "modalidadGrupoServicioTecSal": "01",
            "grupoServicios": "01",
            "codServicio": 328,
            "finalidadTecnologiaSalud": "16",
            "causaMotivoAtencion": "38",
            "codDiagnosticoPrincipal": "I10X",
            "codDiagnosticoPrincipalCIE11": "BA00",
            "nomCodDiagnosticoPrincipalCIE11": "Hipertensión esencial",
            "codDiagnosticoRelacionado1": null,
            "codDiagnosticoRelacionado1CIE11": null,
            "nomCodDiagnosticoRelacionado1CIE11": null,
            "codDiagnosticoRelacionado2": null,
            "codDiagnosticoRelacionado2CIE11": null,
            "nomCodDiagnosticoRelacionado2CIE11": null,
            "codDiagnosticoRelacionado3": null,
            "codDiagnosticoRelacionado3CIE11": null,
            "nomCodDiagnosticoRelacionado3CIE11": null,
            "tipoDiagnosticoPrincipal": "01",
            "tipoDocumentoIdentificacion": "CC",
            "numDocumentoIdentificacion": "1144000111",
            "vrServicio": 85000,
            "conceptoRecaudo": "02",
            "valorPagoModerador": 4500,
            "numFEVPagoModerador": null,
            "codigoVIDA": null,
            "consecutivo": 1
          }
        ],
        "procedimientos": [],
        "medicamentos": [],
        "otrosServicios": []
      }
    }
  ]
}
```

### Reglas de construcción

| Tema | Comportamiento |
| :--- | :--- |
| **Datos faltantes** | Se informan `null` y la pre-validación los señala. Nunca se inventan. |
| **`tipoUsuario`** | El elegido en la atención; si no, `12` (particular) sin contrato, o el del régimen de afiliación. SOAT, ARL y beneficiarios se eligen a mano. |
| **Zona** | `01` rural, `02` urbana. |
| **`codServicio`** | Servicio del procedimiento, si no el del CUPS en el catálogo, si no el del profesional. |
| **Consultas y procedimientos** | CUPS `890…` → `consultas`; el resto, incluidos los quirúrgicos (grupo `04`), → `procedimientos`. Cada unidad es un registro. |
| **`otrosServicios`** | CUPS de catálogo con grupo interno `OS01`…`OS05` (tabla TipoOtrosServicios). |
| **`medicamentos`** | Solo los dispensados por la clínica, es decir, con valor unitario. `vrServicio` = cantidad × valor unitario. |
| **Valores** | Solo en pago por evento y particular; en las demás modalidades y sin factura van en `0`. Con valor manual, la diferencia se reparte entre los CUPS sin tarifa y la suma coincide con la factura. |
| **Pago moderador** | `02` cuota moderadora (01–03, 06, 07, 13), `01` copago (04), `03` planes voluntarios (11), `05` no aplica (resto). Se informa en un solo registro. |

**Límites conocidos:** `numFEVPagoModerador` va `null` porque la app no emite la factura del recaudo al usuario. No se diferencia al profesional independiente, que en RIPS sin factura debe informar el valor pagado. Falta en el XML la justificación de factura sin contrato.

### Extensibilidad para Futuro Módulo de Urgencias
Cuando se active la Fase 5, el serializador añadirá al objeto `servicios` los arreglos opcionales:
* `"urgencias": [...]` (fecha ingreso, causa externa, diagnósticos ingreso/egreso, destino a la salida, estado salida).
* `"hospitalizacion": [...]` (vía de ingreso, fecha ingreso/egreso, complicaciones, diagnóstico de muerte si aplica).

---

## 4. Arquitectura de Integración con la API Docker del MUV

El Ministerio de Salud dispone del servicio web en línea y de una **API local en contenedores (`docker-compose` de pruebas y producción)** para integrar la validación dentro del flujo propio del software.

### 4.1 Requisitos de Infraestructura y Aislamiento
* **Recursos dedicados del contenedor MUV:** Mínimo **4 GB de RAM libres** y **100 GB libres en disco** (más el doble del volumen de archivos a procesar simultáneamente).
* **Aislamiento obligatorio:** El contenedor del MUV **nunca** debe compartir servidor con la instancia de **Fluvia ERP** (Lightsail 2 GB) ni competir por memoria con la base de datos MySQL de la App Clínica. Debe correr en una instancia/nodo EC2 independiente accesible solo por red privada (VPC) o túnel seguro.

### 4.2 Decisión: Validador Docker Propio vs. Pasarela Intermediaria FEV-RIPS

| Criterio | Contenedor Docker Oficial MUV (Propio) | Pasarela API FEV-RIPS de Tercero |
| :--- | :--- | :--- |
| **Costo variable por documento** | Cero (solo costo fijo de servidor EC2/VPS). | Fee por factura o paquete mensual. |
| **Control y privacidad de datos** | Máximo (el tráfico sale directo hacia el Ministerio). | Intermedio (requiere contrato de encargado de tratamiento Ley 1581). |
| **Mantenimiento normativo** | El equipo debe actualizar la imagen Docker cuando SISPRO publique nuevas versiones. | El proveedor actualiza el validador y absorbe cambios menores. |
| **Recomendación por fase** | **Ideal desde Fase 3–4** cuando hay volumen constante de varias clínicas. | **Excelente opción en Fase 2–3 inicial** para acelerar salida a piloto con bajo costo fijo. |

> Gracias a la interfaz `MuvClientInterface` definida en el backend Laravel, el sistema puede iniciar usando una pasarela intermediaria o descarga manual y conmutar al contenedor Docker oficial del MUV cambiando únicamente la configuración del driver.

---

## 5. Flujo Asíncrono, Manejo del CUV y Reprocesamiento

1. **Pre-validación local (Síncrona al cerrar HCE y al generar en `/rips`):** aplica las reglas del Documento Técnico 1 que no requieren consultar SISPRO, con su código y severidad oficiales (`config/rips_rules.php`). Rechazo = error y bloquea; notificación = advertencia y no bloquea. Los códigos `LOC`, `FEV` y `MUV` son controles propios:
   * **Estructura y contenido:** `RVG03`, `RVG06`, `LOC001`.
   * **Factura contra RIPS:** `RVC004`, `RVG08`, `RVG09`, `RVC034`, `RVC060`, `RVC061`, `RVC094`.
   * **Usuario:** `RVC006`, `RVC007`, `RVC095`.
   * **Códigos y relaciones clínicas:** `RVC096`, `RVC063`, `RVC028`, `RVC059`, `RVC067`–`RVC071`, `RVC084`–`RVC087`, `RVC090`.
   * **Contrato:** `LOC002` exige CUCON vigente solo si la atención tiene contrato; un particular se factura sin él.
2. **Despacho a Cola (`SubmitRipsToMuvJob` en Redis/Horizon):**
   * Crea registro en `rips_transmissions` con estado `queued` y guarda el JSON versionado en almacenamiento cifrado.
   * Envía el paquete (`XML FEV` + `JSON RIPS`) al endpoint del MUV con timeout controlado y *backoff* exponencial (30s, 2m, 10m) ante indisponibilidad temporal del Ministerio.
3. **Caso Exitoso (Obtención de CUV):**
   * Almacena el **CUV**, timestamp oficial y acuse en `rips_transmissions` (`muv_status = validated`).
   * Empaqueta automáticamente el soporte de radicación (PDF gráfico FEV + XML DIAN + JSON RIPS + Certificado CUV).
   * Dispara `SyncValidatedInvoiceToFluviaJob` para registrar la factura y cuenta por cobrar en Fluvia ERP vinculando `CUFE` y `CUV`.
4. **Caso Rechazado (Gestión Guiada de Errores):**
   * Parsea cada regla fallida devuelta por el MUV y la inserta en `rips_validation_errors` (`rule_code`, `field_path`, `muv_message`, `friendly_hint`), con la severidad que indica `Clase` (`RECHAZO` o `NOTIFICACION`).
   * Si el error es de datos clínicos/catálogo (sin alterar valores de la factura DIAN), guía al facturador para emitir una **Nota de Ajuste de RIPS (`NA`)** o corregir el borrador y reenviar individualmente sin rehacer lotes completos.

---

## 6. Semáforo Operativo de 22 Días Hábiles

El sistema calcula la fecha límite (`due_radication_date`) usando un calendario oficial de **días hábiles de Colombia** (excluyendo sábados, domingos y festivos nacionales bajo Ley Emiliani):

| Color | Ventana Restante | Acción Automática del Sistema |
| :---: | :--- | :--- |
| **Verde** | Días hábiles 1 a 12 | Operación normal en cola de facturación/validación. |
| **Amarillo** | Días hábiles 13 a 17 | Prioridad media en tablero FEV-RIPS; resumen diario al coordinador de facturación. |
| **Naranja** | Días hábiles 18 a 20 | Alerta activa en panel y correo al administrador de la IPS. |
| **Rojo Crítico** | Días hábiles 21 a 22 (o vencido) | Escalamiento inmediato en parte superior del dashboard para intervención urgente y prevención de glosa por extemporaneidad. |
