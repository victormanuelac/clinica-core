# 01. Marco Normativo Colombiano, Estándares OMS y Estudio de Mercado

**Proyecto:** Plataforma SaaS de Gestión Clínica, Historias Clínicas Electrónicas (HCE) y Agendamiento de Citas (Colombia)  
**Alcance inicial:** Atención ambulatoria con escalabilidad arquitectónica para módulo futuro de Urgencias  
**Corte normativo:** Diciembre de 2026

---

## 1. Marco Legal y Normativo Vigente en Colombia

El software clínico en Colombia no es un simple gestor documental: opera sobre datos sensibles de especial protección y soporta directamente la validez jurídica del acto médico y el recaudo financiero ante EPS, aseguradoras y pacientes particulares.

| Norma | Alcance Principal | Impacto Directo en el Software |
| :--- | :--- | :--- |
| **Ley 23 de 1981** | Código de Ética Médica. Define la historia clínica como documento privado, sometido a reserva. | Control de acceso por rol y aislamiento multi-tenant + bitácora auditable de consulta e impresión (restricción individual por relación médico-paciente `🔭` fase posterior). |
| **Resolución 1995 de 1999** | Normas para el manejo de la Historia Clínica (integralidad, secuencialidad, racionalidad científica, disponibilidad, oportunidad). | Evoluciones **inmutables** una vez cerradas/firmadas; correcciones permitidas únicamente mediante **notas aclaratorias** anexadas con fecha, hora y autor. |
| **Resolución 839 de 2017** | Modifica tiempos de retención y conservación documental de la historia clínica. | Prohibición de borrado físico de HCE/auditoría y respaldos cifrados AES-256 (`docker/scripts/backup-db.sh`); archivado cloud de **15 años** (5 gestión + 10 central) en AWS S3 Object Lock `🔭` infraestructura productiva. |
| **Ley 527 de 1999** | Comercio electrónico, mensajes de datos y firmas digitales/electrónicas. | Garantía de autenticidad, integridad (hash criptográfico SHA-256 por atención firmada) y no repudio de evoluciones, fórmulas y consentimientos informados. |
| **Ley Estatutaria 1581 de 2012 y Decreto 1377 de 2013** | Protección de Datos Personales (Habeas Data). Clasifica los datos de salud como **datos sensibles**. | Autorización previa y expresa del titular, cifrado en reposo y en tránsito, minimización de datos hacia servicios de terceros (Google Calendar, ERP Fluvia, IA) y cero PHI/PII en logs técnicos. |
| **Resolución 3100 de 2019** | Sistema Único de Habilitación (SUH) y Registro Especial de Prestadores de Servicios de Salud (REPS). | Registro obligatorio del código **REPS** de cada sede/IPS, soporte a consentimientos informados, identificación del profesional (ReTHUS) y evidencias para auditoría de habilitación. |
| **Ley 2015 de 2020** | Crea y regula la Interoperabilidad de la Historia Clínica Electrónica (IHCE). | Arquitectura orientada a estándares internacionales para intercambiar resúmenes clínicos con el ecosistema nacional. |
| **Resolución 1888 de 2025 (mod. Res. 1799 de 2026)** | Reglamenta el **Resumen Digital de Atención en Salud (RDA)** para la IHCE usando **HL7 FHIR R4** y el identificador **VIDA**. | Estructura de datos clínicos preparada desde el MVP para mapear y transmitir el RDA al cierre de la atención sin pasos extra para el médico. |
| **Resolución 948 del 14 de mayo de 2026** | **Deroga la Resolución 2275 de 2023.** Regula los RIPS en formato JSON como soporte obligatorio de la Factura Electrónica de Venta (FEV) en salud ante el MUV. | Validación conjunta XML FEV + JSON RIPS ante el **MUV** para obtener el **CUV**; plazo de **22 días hábiles**; campos de **CIE-10 y CIE-11**, **CUCON (SIIFA)**, **Código VIDA**, **SIRAS**, valor de dispensación; soporte a **RIPS sin factura** y **Notas de Ajuste de RIPS**; reglas actualizables vía Documentos Técnicos 1 y 2 en SISPRO. |
| **Resolución 1644 del 31 de julio de 2026** | **Deroga la Resolución 2654 de 2019.** Regula Telesalud, Telemedicina y en su **Artículo 23** el uso de Inteligencia Artificial en salud. | Diferenciación entre teleconsulta (permite prescripción) y teleorientación (no permite prescripción). Para funciones IA: aviso previo al paciente, validación final exclusiva del médico (*human-in-the-loop*), auditoría en HCE y evitar funciones diagnósticas autónomas clasificables como SaMD ante INVIMA. |

---

## 2. Recomendaciones y Estándares de la OMS e Interoperabilidad Internacional

Para asegurar calidad clínica, comparabilidad epidemiológica y preparación internacional, el diseño adopta los siguientes pilares recomendados por la Organización Mundial de la Salud (OMS):

* **Clasificación Diagnóstica Dual (CIE-10 y CIE-11):** Captura estructurada en CIE-10 con soporte nativo para **CIE-11** (ICD-11), cumpliendo tanto la transición promovida por la OMS como los nuevos campos de la Resolución 948 de 2026.
* **Terminologías Clínicas Estandarizadas:**
  * **CUPS:** Clasificación Única de Procedimientos en Salud (obligatoria en Colombia).
  * **CUM / IUM / DCI:** Identificación estandarizada de medicamentos por denominación común internacional y código sanitario.
  * **SNOMED CT y LOINC (`🔭` Fase 4):** Mapeo extensible de hallazgos clínicos y resultados de laboratorio planificado para la fase de interoperabilidad HL7 FHIR R4.
* **Seguridad del Paciente (Metas Internacionales OMS):**
  * Identificación inequívoca con doble verificador (tipo/número de documento + nombre completo y fecha de nacimiento).
  * Banner persistente de **alergias, alertas clínicas y medicamentos activos** visible en toda la consulta.
  * Conciliación medicamentosa y plan de manejo traducible a lenguaje claro para fortalecer la adherencia terapéutica.
* **Resumen Internacional del Paciente (IPS / HL7 FHIR R4):** Estructura modular compatible con el *International Patient Summary* y con el perfil colombiano de RDA.
* **Registro Clínico Estructurado (Modelo SOAP):** Subjetivo, Objetivo, Análisis y Plan, garantizando racionalidad científica y lectura ágil en menos de 15 segundos.

---

## 3. Glosario de Conceptos Clave

* **HCE (Historia Clínica Electrónica):** Conjunto cronológico, integral, confidencial e inmutable de registros asistenciales en formato digital que documentan el estado de salud y las atenciones de un paciente.
* **IHCE (Interoperabilidad de la Historia Clínica Electrónica):** Capacidad técnica y normativa de intercambiar datos clínicos relevantes entre prestadores autorizados a nivel nacional.
* **RDA (Resumen Digital de Atención en Salud):** Conjunto mínimo de datos clínicos estandarizados en HL7 FHIR R4 que se transmite a la plataforma IHCE.
* **Código VIDA:** Identificador único definido por el Ministerio de Salud para trazabilidad del paciente/atención en la interoperabilidad sectorial y reportes RIPS 2026.
* **FEV en Salud:** Factura Electrónica de Venta ante la DIAN que incorpora el **Anexo Técnico del Sector Salud** (REPS, modalidad, cobertura, CUCON, periodo facturado, copagos y cuotas moderadoras).
* **RIPS (Registro Individual de Prestación de Servicios de Salud):** Archivo estructurado en formato **JSON** (Resolución 948 de 2026) que soporta clínicamente la factura electrónica o las atenciones sin factura.
* **MUV (Mecanismo Único de Validación):** Plataforma oficial del Ministerio de Salud (disponible en línea y mediante API en contenedores Docker) que valida conjuntamente el XML de la FEV y el JSON de RIPS.
* **CUV (Código Único de Validación):** Certificado alfanumérico emitido por el MUV que acredita que la FEV y el RIPS superaron las reglas de validación; es indispensable para radicar y cobrar sin glosas.
* **CUCON:** Código Único de Contrato generado en la plataforma **SIIFA** para identificar el acuerdo vigente entre el prestador (IPS) y el pagador (EPS/aseguradora).
* **Nota de Ajuste de RIPS:** Documento JSON que permite corregir datos clínicos o administrativos de un RIPS previamente validado sin modificar el valor monetario de la factura electrónica.
* **RIPS sin Factura:** Reporte de atenciones asistenciales exigido cuando no existe una FEV asociada (ej. entidades con objeto social diferente, campañas o modalidades específicas).
* **SIRAS:** Sistema de Información de Reporte de Atenciones en Salud a Víctimas de Accidentes de Tránsito.
* **REPS / ReTHUS:** Registro Especial de Prestadores de Servicios de Salud (instituciones/profesionales independientes) y Registro Único Nacional del Talento Humano en Salud.
* **Glosa:** Objeción formal presentada por una EPS o aseguradora sobre una factura de servicios de salud por inconsistencias clínicas, contractuales o de RIPS.
* **Especialista Visitante Recurrente:** Médico especialista que no atiende jornada fija diaria en la clínica, sino mediante visitas programadas periódicas (ej. quincenales o mensuales) con gestión propia de cupos y liquidación de honorarios.

---

## 4. Evaluación y Comparativa del Mercado (Colombia)

Se evaluaron las categorías dominantes del mercado colombiano de software médico ambulatorio frente al enfoque de nuestra plataforma.

| Solución / Categoría | Fortalezas Principales | Debilidades / Dolores Frecuentes | Curva de Aprendizaje | Cumplimiento FEV-RIPS CO |
| :--- | :--- | :--- | :---: | :--- |
| **Saludtools** | Fuerte presencia en Colombia, buena interfaz web, enfoque en consultorios e IPS pequeñas, telemedicina y RIPS. | Menor flexibilidad para acoplarse a un ERP administrativo propio o flujos personalizados de especialistas visitantes; costos escalan por módulos/usuarios. | Baja - Media | Alto (nativo Colombia) |
| **Medilink / Dentalink** | Excelente UX en odontología y estética, agenda visual ágil, recordatorios y caja integrada. | Limitado en especialidades médicas complejas, contratos EPS/CUCON y flujos hospitalarios o futuras urgencias. | Baja | Medio (orientado a particular) |
| **Doctoralia Pro / TuoTempo** | Alta visibilidad comercial (marketplace), agenda intuitiva y recordatorios automáticos. | HCE básica frente a exigencias de auditoría IPS en Colombia; escasa profundidad en FEV-RIPS Res. 948/2026 y cartera EPS. | Baja | Bajo - Medio |
| **HuliPractice / Medesk** | Interfaz moderna, buena experiencia de usuario, fuerte enfoque internacional y teleconsulta. | Adaptación parcial a particularidades normativas locales (MUV, CUV, CUCON/SIIFA, Anexo Sector Salud DIAN). | Baja | Bajo - Medio |
| **ERP Hospitalarios Tradicionales (Dinámica, SIESA Salud, Softland IPS)** | Cobertura completa de alta complejidad, urgencias, hospitalización, glosas y contabilidad integrada. | Interfaces densas y anticuadas, implementación lenta (meses), licenciamiento costoso y curva de aprendizaje muy alta para médicos. | Muy Alta | Alto |
| **Nuestra Plataforma (App Clínica + Fluvia ERP)** | UX minimalista en 3 columnas (< 1 día de aprendizaje), cumplimiento nativo **Res. 948/2026 (MUV + CUV + CUCON)**, **Google Calendar Sync** (sin PHI), autogestión de **especialistas visitantes**, arquitectura preparada para urgencias y separación limpia hacia **Fluvia ERP**. | Requiere disciplina de integración API/Webhooks entre App Clínica y Fluvia ERP y despliegue aislado del validador MUV. | **Muy Baja** | **Alto (diseñado desde cero para 2026)** |

---

## 5. Propuesta de Valor Diferenciadora

1. **Cero doble digitación normativa:** Los campos exigidos por la Resolución 948 de 2026 (CUPS, CIE-10/11, finalidad, causa externa, CUCON) se capturan de forma natural durante la consulta y el agendamiento.
2. **Curva de aprendizaje corta:** Diseñada para que recepcionistas y médicos operen en menos de una jornada laboral (regla de máximo 3 clics en tareas frecuentes).
3. **Resolución de un dolor real en clínicas regionales:** Soporte nativo para **especialistas visitantes recurrentes** (programación periódica, control de cupos, sincronización privada con su Gmail y liquidación clara de honorarios vía ERP).
4. **Arquitectura dual segura:** Aislamiento total entre datos sensibles de salud (App Clínica) y operación financiera/caja/cartera (Fluvia ERP).
5. **Preparación para crecer sin reescribir:** Modelo de datos diseñado para activar un futuro módulo de **Urgencias** sin alterar el núcleo ambulatorio.
