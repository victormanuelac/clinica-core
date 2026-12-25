<?php

declare(strict_types=1);

return [
    'version' => 'res_948_2026_2026_06',

    'rules' => [
        'RVC001' => [
            'severity' => 'error',
            'field_path' => 'usuarios[*].servicios.consultas[*].codPrestador',
            'message' => 'Falta el código de habilitación REPS del prestador.',
            'friendly_hint' => 'Configure el código REPS de 12 dígitos de la clínica antes de generar RIPS.',
        ],
        'RVC002' => [
            'severity' => 'error',
            'field_path' => 'numDocumentoIdObligado',
            'message' => 'Falta el NIT del obligado a reportar.',
            'friendly_hint' => 'Registre el NIT institucional de la IPS en la configuración del tenant.',
        ],
        'RVC010' => [
            'severity' => 'error',
            'field_path' => 'usuarios[*].servicios.consultas[*].codDiagnosticoPrincipal',
            'message' => 'Toda atención reportada en RIPS debe contar con diagnóstico principal CIE-10 o CIE-11.',
            'friendly_hint' => 'Agregue al menos un diagnóstico principal en la Columna 2 de la historia clínica.',
        ],
        'RVC014' => [
            'severity' => 'error',
            'field_path' => 'usuarios[*].servicios.consultas[*].cucon',
            'message' => 'Falta el Código Único de Contrato (CUCON) SIIFA para factura EPS.',
            'friendly_hint' => 'Seleccione el contrato CUCON vigente de la EPS pagadora en la Columna 3 de la atención.',
        ],
        'RVC018' => [
            'severity' => 'error',
            'field_path' => 'usuarios[*].servicios.consultas[*].codConsulta',
            'message' => 'Debe existir un código CUPS y finalidad/causa externa válidos para la atención.',
            'friendly_hint' => 'Asocie un código CUPS válido (ej. 890201) y verifique finalidad/causa externa en Columna 3.',
        ],
        'RVC019' => [
            'severity' => 'error',
            'field_path' => 'usuarios[*].servicios.procedimientos[*].codProcedimiento',
            'message' => 'Uno o más procedimientos reportados carecen de código CUPS vigente en el catálogo SISPRO.',
            'friendly_hint' => 'Verifique que cada procedimiento en Columna 3 corresponda a un código CUPS activo.',
        ],
        'RVC022' => [
            'severity' => 'error',
            'field_path' => 'usuarios[*].servicios.consultas[*].numRegistroSIRAS',
            'message' => 'Para causa externa 22 (accidente de tránsito) el número SIRAS es obligatorio desde junio de 2026.',
            'friendly_hint' => 'Diligencie el número de registro SIRAS en la Columna 3 de la historia clínica.',
        ],
        'RVC025' => [
            'severity' => 'error',
            'field_path' => 'usuarios[*].servicios.consultas[*].codDiagnosticoPrincipal',
            'message' => 'Inconsistencia entre el diagnóstico reportado y el sexo biológico o la edad del paciente (Res. 948/2026).',
            'friendly_hint' => 'Verifique el código CIE-10/CIE-11 frente al sexo biológico y fecha de nacimiento del paciente.',
        ],
        'RVC040' => [
            'severity' => 'error',
            'field_path' => 'usuarios[*].servicios.consultas[*].valorPagoModerador',
            'message' => 'El valor de pago moderador/copago no puede superar el valor total del servicio.',
            'friendly_hint' => 'Corrija el copago o el valor del servicio para que no sea inconsistente.',
        ],
        'RVC050' => [
            'severity' => 'error',
            'field_path' => 'tipoNota',
            'message' => 'Inconsistencia entre escenario RIPS, número de factura y tipo de nota.',
            'friendly_hint' => 'Verifique que RIPS sin factura tenga numFactura nulo y Nota de Ajuste use tipo RS con factura base.',
        ],
        'RVC060' => [
            'severity' => 'error',
            'field_path' => 'usuarios[*].servicios.consultas[*].codDiagnosticoPrincipalCIE11',
            'message' => 'Código o equivalencia diagnóstica CIE-11 requerida o inválida según regla SISPRO 2026.',
            'friendly_hint' => 'Agregue el diagnóstico equivalente CIE-11 en Columna 2 y emita una Nota de Ajuste RS sin anular la factura DIAN.',
        ],
        'FEV001' => [
            'severity' => 'error',
            'field_path' => 'numFactura',
            'message' => 'El XML de la Factura Electrónica de Venta (FEV) con Anexo Sector Salud no está emitido o carece de CUFE.',
            'friendly_hint' => 'Emita primero la factura FEV-Salud ante el proveedor DIAN antes de transmitir este paquete como FEV + RIPS.',
        ],
        'FEV002' => [
            'severity' => 'error',
            'field_path' => 'usuarios[*].servicios.consultas[*].numFEVPagoModerador',
            'message' => 'Inconsistencia entre el CUFE/número de factura del XML FEV y el campo numFactura del JSON RIPS.',
            'friendly_hint' => 'Verifique que el paquete XML FEV corresponda al mismo número de factura del JSON RIPS.',
        ],
        'MUV001' => [
            'severity' => 'error',
            'field_path' => 'usuarios',
            'message' => 'El MUV rechazó el paquete por estructura incompleta del nodo usuarios/servicios.',
            'friendly_hint' => 'Regenere el JSON RIPS desde la atención clínica verificando documento del paciente, CUPS y profesional firmante.',
        ],
    ],

    'semaphore' => [
        'total_business_days' => 22,
        'green_max_elapsed' => 12,
        'yellow_max_elapsed' => 17,
        'orange_max_elapsed' => 20,
    ],
];
