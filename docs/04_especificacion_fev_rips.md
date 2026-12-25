# 04. Especificación Técnica FEV-RIPS (Resolución 948 de 2026) e Integración MUV

**Normativa rectora:** Resolución 948 del 14 de mayo de 2026 (deroga la Resolución 2275 de 2023) y Documentos Técnicos 1 y 2 publicados en el micrositio de SISPRO del Ministerio de Salud y Protección Social.

---

## 1. Cambios Normativos Clave que Impactan el Diseño Técnico

1. **Validación Conjunta Obligatoria (FEV + RIPS → CUV):** El archivo JSON de RIPS no tiene validez aislada para cobro; debe validarse conjuntamente con el XML de la Factura Electrónica de Venta (FEV con Anexo Técnico Sector Salud) ante el **Mecanismo Único de Validación (MUV)** para obtener el **Código Único de Validación (CUV)**.
2. **Plazo Perentorio de 22 Días Hábiles:** Existe un límite estricto de 22 días hábiles para radicar la factura soportada con su CUV ante la entidad pagadora (EPS/aseguradora).
3. **Nuevos Campos Obligatorios 2026:**
   * Soporte para **CIE-10 y CIE-11** (código y denominación diagnóstica).
   * **CUCON:** Código Único de Contrato generado en SIIFA.
   * **Código VIDA:** Identificador para articulación con interoperabilidad nacional.
   * **Registro SIRAS:** Obligatorio cuando la atención corresponde a víctimas de accidentes de tránsito.
   * **Valor de dispensación:** Detalle explícito en los nodos de medicamentos y otros servicios.
4. **Endurecimiento de Reglas (Junio 2026):** 16 reglas de validación que anteriormente emitían advertencias pasaron a generar **rechazo automático**.
5. **Motor de Reglas Desacoplado:** Dado que las reglas técnicas se actualizan dinámicamente vía Documentos Técnicos 1 y 2 en SISPRO, el pre-validador local debe construirse con reglas versionables por configuración/catálogo, nunca quemadas en condicionales monolíticos.

---

## 2. Escenarios Operativos Soportados

| Escenario | XML FEV DIAN | `numFactura` en JSON | `tipoNota` en JSON | Objetivo |
| :--- | :---: | :--- | :--- | :--- |
| **FEV + RIPS (Estándar)** | Sí | Número de factura (ej. `FEV10245`) | `null` | `✅` Soporte clínico de consulta/procedimiento facturado. |
| **RIPS sin Factura** | No | `null` | `null` | `✅` Reporte asistencial de entidades con objeto social diferente o atenciones sin FEV. |
| **Nota de Ajuste de RIPS** | Referencia FEV | Número de factura original | `"RS"` | `✅` Corregir errores clínicos (diagnóstico, CUPS, finalidad) **sin alterar montos** de la factura electrónica. |
| **Nota Crédito / Débito** | Sí (NC/ND DIAN) | Número de factura afectada | `"NC"` / `"ND"` | `🔭` Fase posterior (enum y rutas Docker SISPRO preparados; falta emisión fiscal NC/ND DIAN y UI). |
| **Modalidad Cápita / Agrupada** | Sí (1 FEV periódica) | Número de factura del periodo | `null` | `🔭` Fase posterior (contratos `capita` registrados; falta consolidación multi-usuario/multi-atención por periodo). |

> **Una sola vía por atención:** una atención se reporta con FEV o como RIPS sin factura, nunca por ambas. Al facturar, el borrador sin factura pasa a `superseded`; si el RIPS sin factura ya se envió, la atención no puede facturarse. La FEV exige atención cerrada y valor mayor que cero.

---

## 3. Estructura del JSON RIPS (Ejemplo Comentado — Res. 948 de 2026)

> Nota: Las claves exactas deben contrastarse siempre contra la última revisión vigente del Documento Técnico 1 de SISPRO antes del paso a producción; la estructura siguiente refleja el esquema de mapeo canónico del motor generador.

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
      "codZonaTerritorialResidencia": "01",
      "incapacidad": "NO",
      "codPaisOrigen": "170",
      "codigoVIDA": "VIDA-CO-2026-0001928374",
      "consecutivo": 1,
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
            "nomDiagnosticoPrincipalCIE11": "Hipertensión esencial",
            "codDiagnosticoRelacionado1": null,
            "codDiagnosticoRelacionado2": null,
            "codDiagnosticoRelacionado3": null,
            "tipoDiagnosticoPrincipal": "01",
            "tipoDocumentoIdentificacion": "CC",
            "numDocumentoIdentificacion": "1112223334",
            "cucon": "CUCON-SIIFA-2026-00491",
            "numRegistroSIRAS": null,
            "vrServicio": 85000,
            "conceptoRecaudo": "02",
            "valorPagoModerador": 4500,
            "numFEVPagoModerador": "CLIN10452",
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

1. **Pre-validación local (Síncrona al cerrar HCE y al generar en `/rips`):** Verifica sintaxis JSON, vigencia de códigos CUPS/CIE-10/CIE-11 (`RVC010`/`RVC018`/`RVC019`), consistencia sexo biológico y edad vs. diagnóstico (`RVC025`), presencia de `CUCON` (`RVC014`), `SIRAS` (`RVC022`) y coherencia de copagos (`RVC040`) antes de consumir la API del MUV. Incluye soporte para nodos `consultas`, `procedimientos`, `medicamentos` (CUM/IUM + `valorDispensacion`) y `otrosServicios` (grupo `04`).
2. **Despacho a Cola (`SubmitRipsToMuvJob` en Redis/Horizon):**
   * Crea registro en `rips_transmissions` con estado `queued` y guarda el JSON versionado en almacenamiento cifrado.
   * Envía el paquete (`XML FEV` + `JSON RIPS`) al endpoint del MUV con timeout controlado y *backoff* exponencial (30s, 2m, 10m) ante indisponibilidad temporal del Ministerio.
3. **Caso Exitoso (Obtención de CUV):**
   * Almacena el **CUV**, timestamp oficial y acuse en `rips_transmissions` (`muv_status = validated`).
   * Empaqueta automáticamente el soporte de radicación (PDF gráfico FEV + XML DIAN + JSON RIPS + Certificado CUV).
   * Dispara `SyncValidatedInvoiceToFluviaJob` para registrar la factura y cuenta por cobrar en Fluvia ERP vinculando `CUFE` y `CUV`.
4. **Caso Rechazado (Gestión Guiada de Errores):**
   * Parsea cada regla fallida devuelta por el MUV y la inserta en `rips_validation_errors` (`rule_code`, `field_path`, `muv_message`, `friendly_hint`).
   * Si el error es de datos clínicos/catálogo (sin alterar valores de la factura DIAN), guía al facturador para emitir una **Nota de Ajuste de RIPS (`RS`)** o corregir el borrador y reenviar individualmente sin rehacer lotes completos.

---

## 6. Semáforo Operativo de 22 Días Hábiles

El sistema calcula la fecha límite (`due_radication_date`) usando un calendario oficial de **días hábiles de Colombia** (excluyendo sábados, domingos y festivos nacionales bajo Ley Emiliani):

| Color | Ventana Restante | Acción Automática del Sistema |
| :---: | :--- | :--- |
| **Verde** | Días hábiles 1 a 12 | Operación normal en cola de facturación/validación. |
| **Amarillo** | Días hábiles 13 a 17 | Prioridad media en tablero FEV-RIPS; resumen diario al coordinador de facturación. |
| **Naranja** | Días hábiles 18 a 20 | Alerta activa en panel y correo al administrador de la IPS. |
| **Rojo Crítico** | Días hábiles 21 a 22 (o vencido) | Escalamiento inmediato en parte superior del dashboard para intervención urgente y prevención de glosa por extemporaneidad. |
