<?php

declare(strict_types=1);

namespace App\Services\Rips;

use App\Enums\DiagnosisSystem;
use App\Enums\RipsOperationType;
use App\Models\ClinicalEncounter;
use App\Models\CupsProcedure;
use App\Models\DiagnosisCode;
use App\Models\HealthInvoice;
use App\Models\MedicationCode;
use App\Models\Tenant;
use App\Support\Rips\RipsReference;

/**
 * Aplica localmente las reglas del Documento Técnico 1 v002 que se pueden comprobar sin consultar SISPRO.
 *
 * @phpstan-type Finding array{rule_code: string, severity: string, field_path: string, muv_message: string, friendly_hint: string}
 */
readonly class RipsPreValidator
{
    private const string USER = 'usuarios[0].';

    /** Finalidades sin pago moderador (RVC084). */
    private const array PURPOSES_WITHOUT_MODERATOR = ['11', '12', '14', '19', '20', '21', '22', '23', '24', '25', '27'];

    /** Finalidad => [regla, causas admitidas]. */
    private const array PURPOSE_CAUSES = [
        '11' => ['RVC067', ['40']],
        '22' => ['RVC068', ['42']],
        '23' => ['RVC070', ['42']],
        '24' => ['RVC052', ['34', '35', '36', '42', '49']],
        '25' => ['RVC069', ['42']],
        '27' => ['RVC071', ['42']],
    ];

    /**
     * @param  array<string, mixed>  $payload
     * @return list<Finding>
     */
    public function validate(
        array $payload,
        Tenant $tenant,
        ClinicalEncounter $encounter,
        RipsOperationType $operationType,
        ?HealthInvoice $invoice = null,
    ): array {
        /** @var array<string, mixed> $user */
        $user = $payload['usuarios'][0] ?? [];
        /** @var array<string, list<array<string, mixed>>> $services */
        $services = $user['servicios'] ?? [];

        $raw = [
            ...$this->transactionFindings($payload, $tenant, $encounter, $operationType, $invoice),
            ...$this->userFindings($user, $encounter),
        ];

        $sections = [
            'consultas' => $services['consultas'] ?? [],
            'procedimientos' => $services['procedimientos'] ?? [],
            'medicamentos' => $services['medicamentos'] ?? [],
            'otrosServicios' => $services['otrosServicios'] ?? [],
        ];

        if (array_merge(...array_values($sections)) === []) {
            $raw[] = ['RVG03', self::USER.'servicios'];
        }

        // Los valores solo son obligatorios con FEV y pago por evento.
        $needsValue = $operationType !== RipsOperationType::RipsSinFactura && RipsReference::reportsValues($encounter);

        foreach ($sections as $section => $items) {
            foreach ($items as $index => $item) {
                $path = sprintf('%sservicios.%s[%d].', self::USER, $section, $index);
                $raw = [
                    ...$raw,
                    ...$this->commonFindings($item, $path, $encounter, $user, $needsValue),
                    ...match ($section) {
                        'consultas' => [
                            ...$this->careFindings($item, $path, 'codConsulta', 'consultation'),
                            ...$this->consultationFindings($item, $path, $user),
                        ],
                        'procedimientos' => [
                            ...$this->careFindings($item, $path, 'codProcedimiento', 'procedure'),
                            ...$this->procedureFindings($item, $path, $sections['otrosServicios']),
                        ],
                        'medicamentos' => $this->medicationFindings($item, $path),
                        'otrosServicios' => $this->otherServiceFindings($item, $path),
                    },
                ];
            }
        }

        if ($invoice !== null && $needsValue) {
            $raw = [...$raw, ...$this->totalFindings($sections, $invoice)];
        }

        return $this->describe($raw);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{0: string, 1?: string, 2?: string}>
     */
    private function transactionFindings(
        array $payload,
        Tenant $tenant,
        ClinicalEncounter $encounter,
        RipsOperationType $operationType,
        ?HealthInvoice $invoice,
    ): array {
        $findings = [];

        if (preg_match('/^\d{4,12}$/', (string) ($payload['numDocumentoIdObligado'] ?? '')) !== 1) {
            $findings[] = ['RVC002'];
        }

        if (preg_match('/^\d{12}$/', trim((string) ($tenant->reps_code ?? ''))) !== 1) {
            $findings[] = ['RVC011'];
        }

        $invoiceNumber = $payload['numFactura'] ?? null;
        $noteNumber = $this->text($payload['numNota'] ?? null);
        $withInvoice = $operationType !== RipsOperationType::RipsSinFactura;

        if (
            ($payload['tipoNota'] ?? null) !== $operationType->tipoNotaCode()
            || ($operationType->tipoNotaCode() !== null && ($noteNumber === '' || mb_strlen($noteNumber) > 20))
            || (! $withInvoice && $invoiceNumber !== null)
            || ($operationType === RipsOperationType::NotaAjuste && $this->text($invoiceNumber) === '')
        ) {
            $findings[] = ['LOC001'];
        }

        if ($withInvoice && $invoice !== null && $invoiceNumber !== $invoice->invoice_number) {
            $findings[] = ['RVC004'];
        }

        $contract = $encounter->payerContract;

        if ($withInvoice && $contract !== null && (trim($contract->cucon_code) === '' || ! $contract->isValidOn($encounter->opened_at))) {
            $findings[] = ['LOC002'];
        }

        return $findings;
    }

    /**
     * @param  array<string, mixed>  $user
     * @return list<array{0: string, 1?: string, 2?: string}>
     */
    private function userFindings(array $user, ClinicalEncounter $encounter): array
    {
        $findings = [];
        $content = static function (string $field, string $hint) use (&$findings): void {
            $findings[] = ['RVG06', self::USER.$field, $hint];
        };

        if ($this->text($user['tipoDocumentoIdentificacion'] ?? null) === '' || mb_strlen($this->text($user['numDocumentoIdentificacion'] ?? null)) < 4) {
            $content('numDocumentoIdentificacion', 'Corrija el documento de identidad del paciente (entre 4 y 20 caracteres).');
        }

        if (! RipsReference::has('user_types', $user['tipoUsuario'] ?? null)) {
            $content('tipoUsuario', 'Seleccione el tipo de usuario en la atención o el régimen de afiliación del paciente.');
        }

        foreach (['codPaisResidencia' => 'residencia', 'codPaisOrigen' => 'origen'] as $field => $label) {
            if (! RipsReference::has('countries', $user[$field] ?? null)) {
                $content($field, sprintf('Seleccione el país de %s en los datos del paciente.', $label));
            }
        }

        if (($user['codPaisResidencia'] ?? null) === '170') {
            if (preg_match('/^\d{5}$/', $this->text($user['codMunicipioResidencia'] ?? null)) !== 1) {
                $content('codMunicipioResidencia', 'Registre el municipio DANE de 5 dígitos donde reside el paciente.');
            }

            if (! RipsReference::has('zones', $user['codZonaTerritorialResidencia'] ?? null)) {
                $content('codZonaTerritorialResidencia', 'Seleccione la zona de residencia del paciente.');
            }
        }

        if (($user['tipoUsuario'] ?? null) === RipsReference::USER_TYPE_SOAT && $this->text($user['registroSIRAS'] ?? null) === '') {
            $findings[] = ['RVC095'];
        }

        $birthDate = $encounter->patient?->birth_date;

        if ($birthDate !== null) {
            if ($birthDate->isFuture()) {
                $findings[] = ['RVC006'];
            } elseif (! $this->documentMatchesAge((string) ($user['tipoDocumentoIdentificacion'] ?? ''), (int) $birthDate->diffInYears($encounter->opened_at))) {
                $findings[] = ['RVC007'];
            }
        }

        return $findings;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $user
     * @return list<array{0: string, 1?: string, 2?: string}>
     */
    private function commonFindings(array $item, string $path, ClinicalEncounter $encounter, array $user, bool $needsValue): array
    {
        $findings = [];
        $value = (float) ($item['vrServicio'] ?? 0);

        if ($needsValue && $value <= 0.0) {
            $findings[] = ['RVC034', $path.'vrServicio'];
        }

        if ($encounter->opened_at->isFuture()) {
            $findings[] = ['RVC013'];
        }

        $birthDate = $encounter->patient?->birth_date;

        if ($birthDate !== null && $encounter->opened_at->lessThan($birthDate)) {
            $findings[] = ['RVC079'];
        }

        $concept = $item['conceptoRecaudo'] ?? null;
        $moderator = (float) ($item['valorPagoModerador'] ?? 0);

        if ($concept === '02' && ! in_array($user['tipoUsuario'] ?? null, ['01', '02', '03'], true)) {
            $findings[] = ['RVC035', $path.'conceptoRecaudo'];
        }

        if ($concept !== RipsReference::CONCEPT_NOT_APPLICABLE && $moderator < 1.0) {
            $findings[] = ['RVC060', $path.'valorPagoModerador'];
        }

        if ($concept === RipsReference::CONCEPT_NOT_APPLICABLE && $moderator > 0.0) {
            $findings[] = ['RVC061', $path.'valorPagoModerador'];
        }

        if (array_key_exists('codDiagnosticoPrincipal', $item)) {
            $findings = [...$findings, ...$this->diagnosisFindings($item, $path, $encounter, $user)];
        }

        return $findings;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $user
     * @return list<array{0: string, 1?: string, 2?: string}>
     */
    private function diagnosisFindings(array $item, string $path, ClinicalEncounter $encounter, array $user): array
    {
        $findings = [];
        $principal = strtoupper($this->text($item['codDiagnosticoPrincipal'] ?? null));

        if (strlen($principal) !== 4) {
            $findings[] = ['RVG06', $path.'codDiagnosticoPrincipal', 'Agregue un diagnóstico principal CIE-10 de 4 caracteres. El código CIE-11 es adicional y no lo reemplaza.'];
        } elseif (! $this->diagnosisExists(DiagnosisSystem::Cie10, $principal)) {
            $findings[] = ['RVG06', $path.'codDiagnosticoPrincipal', 'El diagnóstico principal no existe o no está activo en el catálogo CIE-10.'];
        }

        $cie11 = $this->text($item['codDiagnosticoPrincipalCIE11'] ?? null);

        if ($cie11 !== '' && ! $this->diagnosisExists(DiagnosisSystem::Cie11, $cie11)) {
            $findings[] = ['RVG06', $path.'codDiagnosticoPrincipalCIE11', 'El diagnóstico no existe o no está activo en el catálogo CIE-11.'];
        }

        $related = [];

        foreach (['codDiagnosticoRelacionado', 'codDiagnosticoRelacionado1', 'codDiagnosticoRelacionado2', 'codDiagnosticoRelacionado3'] as $field) {
            $code = strtoupper($this->text($item[$field] ?? null));

            if ($code === '') {
                continue;
            }

            if ($code === $principal) {
                $findings[] = ['RVC086', $path.$field];
            } elseif (in_array($code, $related, true)) {
                $findings[] = ['RVC087', $path.$field];
            }

            $related[] = $code;
        }

        $sex = (string) ($user['codSexo'] ?? '');
        $age = $encounter->patient?->birth_date !== null
            ? (int) $encounter->patient->birth_date->diffInYears($encounter->opened_at)
            : null;

        foreach ([$principal, strtoupper($cie11), ...$related] as $code) {
            if ($this->hasDemographicDiagnosisConflict($code, $sex, $age)) {
                $findings[] = ['RVC028', $path.'codDiagnosticoPrincipal'];

                break;
            }
        }

        return $findings;
    }

    /**
     * Reglas compartidas por consultas y procedimientos.
     *
     * @param  array<string, mixed>  $item
     * @return list<array{0: string, 1?: string, 2?: string}>
     */
    private function careFindings(array $item, string $path, string $codeField, string $purposeScope): array
    {
        $findings = [];

        if (! $this->cupsExists($this->text($item[$codeField] ?? null))) {
            $findings[] = ['RVC096', $path.$codeField];
        }

        if (! RipsReference::has('modalities', $item['modalidadGrupoServicioTecSal'] ?? null)) {
            $findings[] = ['RVG06', $path.'modalidadGrupoServicioTecSal', 'La modalidad de atención no existe en la tabla ModalidadAtencion.'];
        }

        if (! RipsReference::has('service_groups', $item['grupoServicios'] ?? null)) {
            $findings[] = ['RVG06', $path.'grupoServicios', 'Corrija el grupo de servicios del CUPS en el catálogo (01 a 05).'];
        }

        $service = RipsReference::table('services')[$item['codServicio'] ?? 0] ?? null;

        if ($service === null) {
            $findings[] = ['RVG06', $path.'codServicio', 'Asigne el servicio habilitado (REPS) al profesional en el módulo de médicos o al CUPS en el catálogo.'];
        } elseif (is_array($service) && $service['group'] !== ($item['grupoServicios'] ?? null)) {
            $findings[] = ['RVC059', $path.'codServicio'];
        }

        $purpose = RipsReference::table('purposes')[$item['finalidadTecnologiaSalud'] ?? ''] ?? null;

        if (! is_array($purpose) || $purpose[$purposeScope] !== true) {
            $findings[] = ['RVG06', $path.'finalidadTecnologiaSalud', $purposeScope === 'consultation'
                ? 'Seleccione una finalidad válida para consultas.'
                : 'Seleccione una finalidad válida para procedimientos.'];
        }

        if (
            ! in_array($item['tipoDocumentoIdentificacion'] ?? null, RipsReference::table('professional_document_types'), true)
            || mb_strlen($this->text($item['numDocumentoIdentificacion'] ?? null)) < 4
        ) {
            $findings[] = ['RVG06', $path.'numDocumentoIdentificacion', 'Registre el tipo y número de documento de identidad del profesional en el módulo de médicos. El RETHUS no lo reemplaza.'];
        }

        return $findings;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $user
     * @return list<array{0: string, 1?: string, 2?: string}>
     */
    private function consultationFindings(array $item, string $path, array $user): array
    {
        $findings = [];
        $purpose = (string) ($item['finalidadTecnologiaSalud'] ?? '');
        $cause = (string) ($item['causaMotivoAtencion'] ?? '');

        if (! RipsReference::has('external_causes', $cause)) {
            $findings[] = ['RVG06', $path.'causaMotivoAtencion', 'Seleccione una causa que motiva la atención válida (21 a 49).'];
        }

        if (isset(self::PURPOSE_CAUSES[$purpose]) && ! in_array($cause, self::PURPOSE_CAUSES[$purpose][1], true)) {
            $findings[] = [self::PURPOSE_CAUSES[$purpose][0], $path.'causaMotivoAtencion'];
        }

        if ($purpose === '24' && ($user['codSexo'] ?? null) !== 'F') {
            $findings[] = ['RVC010'];
        }

        if (in_array($purpose, self::PURPOSES_WITHOUT_MODERATOR, true) && ($item['conceptoRecaudo'] ?? null) !== RipsReference::CONCEPT_NOT_APPLICABLE) {
            $findings[] = ['RVC084', $path.'conceptoRecaudo'];
        }

        $principal = $this->text($item['codDiagnosticoPrincipal'] ?? null);

        if ($purpose === '11' && $principal !== '' && ! str_starts_with(strtoupper($principal), 'Z')) {
            $findings[] = ['RVC085', $path.'codDiagnosticoPrincipal'];
        }

        return $findings;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  list<array<string, mixed>>  $otherServices
     * @return list<array{0: string, 1?: string, 2?: string}>
     */
    private function procedureFindings(array $item, string $path, array $otherServices): array
    {
        $findings = [];
        $principal = strtoupper($this->text($item['codDiagnosticoPrincipal'] ?? null));

        if (str_starts_with($principal, 'R')) {
            $findings[] = ['RVC032', $path.'codDiagnosticoPrincipal'];
        } elseif (str_starts_with($principal, 'Z')) {
            $findings[] = ['RVC033', $path.'codDiagnosticoPrincipal'];
        }

        if (($item['grupoServicios'] ?? null) === '04' && $otherServices === []) {
            $findings[] = ['RVC090', $path.'codProcedimiento'];
        }

        return $findings;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<array{0: string, 1?: string, 2?: string}>
     */
    private function medicationFindings(array $item, string $path): array
    {
        $findings = [];
        $code = $this->text($item['codTecnologiaSalud'] ?? null);

        if ($code === '' || (MedicationCode::query()->exists() && ! MedicationCode::query()->active()
            ->where(static fn ($query) => $query->where('cum_code', $code)->orWhere('ium_code', $code))
            ->exists())) {
            $findings[] = ['RVC063', $path.'codTecnologiaSalud'];
        }

        if (! RipsReference::has('dispense_units', $item['unidadMinDispensa'] ?? null)) {
            $findings[] = ['RVG06', $path.'unidadMinDispensa', 'Seleccione la unidad de dispensación del medicamento (tableta, frasco, vial).'];
        }

        if ((int) ($item['diasTratamiento'] ?? 0) < 1) {
            $findings[] = ['RVG06', $path.'diasTratamiento', 'Registre los días de tratamiento del medicamento.'];
        }

        $expected = (float) ($item['cantidadMedicamento'] ?? 0) * (float) ($item['vrUnitMedicamento'] ?? 0);

        if (abs($expected - (float) ($item['vrServicio'] ?? 0)) >= 0.01) {
            $findings[] = ['RVC094', $path.'vrServicio'];
        }

        return $findings;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<array{0: string, 1?: string, 2?: string}>
     */
    private function otherServiceFindings(array $item, string $path): array
    {
        $findings = [];
        $type = (string) ($item['tipoOS'] ?? '');
        $code = $this->text($item['codTecnologiaSalud'] ?? null);

        if (! RipsReference::has('other_service_types', $type)) {
            $findings[] = ['RVG06', $path.'tipoOS', 'Corrija el tipo de otro servicio en el catálogo (OS01 a OS05).'];
        }

        if ($code === '') {
            $findings[] = ['RVG06', $path.'codTecnologiaSalud', 'Registre el código del insumo o servicio.'];
        } elseif (in_array($type, ['02', '03', '05'], true) && ! $this->cupsExists($code)) {
            $findings[] = ['RVC096', $path.'codTecnologiaSalud'];
        }

        if ($type === '01' && $this->text($item['nomTecnologiaSalud'] ?? null) === '') {
            $findings[] = ['RVC066', $path.'nomTecnologiaSalud'];
        }

        if ($type === '03') {
            $findings[] = ['RVC056', $path.'tipoOS'];
        }

        if (in_array($type, ['01', '04'], true) && $this->text($item['numDocumentoIdentificacion'] ?? null) === '') {
            $findings[] = ['RVC050', $path.'numDocumentoIdentificacion'];
        }

        return $findings;
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $sections
     * @return list<array{0: string, 1?: string, 2?: string}>
     */
    private function totalFindings(array $sections, HealthInvoice $invoice): array
    {
        $items = array_merge(...array_values($sections));
        $services = array_sum(array_map(static fn (array $item): float => (float) ($item['vrServicio'] ?? 0), $items));
        $moderator = array_sum(array_map(static fn (array $item): float => (float) ($item['valorPagoModerador'] ?? 0), $items));
        $findings = [];

        // Los valores se informan en pesos enteros: se tolera únicamente ese redondeo.
        if (abs($services - (float) $invoice->subtotal_amount) >= 1.0) {
            $findings[] = ['RVG08'];
        }

        if (abs($moderator - (float) $invoice->copay_amount) >= 1.0) {
            $findings[] = ['RVG09'];
        }

        if ($moderator > $services) {
            $findings[] = ['LOC003'];
        }

        return $findings;
    }

    /**
     * @param  list<array{0: string, 1?: string, 2?: string}>  $raw
     * @return list<Finding>
     */
    private function describe(array $raw): array
    {
        /** @var array<string, array{severity: string, field_path: string, message: string, friendly_hint: string}> $catalog */
        $catalog = (array) config('rips_rules.rules', []);
        $findings = [];

        foreach ($raw as $item) {
            $definition = $catalog[$item[0]];
            $path = $item[1] ?? $definition['field_path'];
            $findings[$item[0].'|'.$path] ??= [
                'rule_code' => $item[0],
                'severity' => $definition['severity'],
                'field_path' => $path,
                'muv_message' => $definition['message'],
                'friendly_hint' => $item[2] ?? $definition['friendly_hint'],
            ];
        }

        return array_values($findings);
    }

    private function cupsExists(string $code): bool
    {
        if (preg_match('/^[0-9A-Z]{6}$/i', $code) !== 1) {
            return false;
        }

        return ! CupsProcedure::query()->exists() || CupsProcedure::query()->active()->where('code', $code)->exists();
    }

    private function diagnosisExists(DiagnosisSystem $system, string $code): bool
    {
        $catalog = DiagnosisCode::query()->where('system', $system->value);

        return ! (clone $catalog)->exists() || $catalog->active()->where('code', $code)->exists();
    }

    /**
     * Tipo de documento según edad, con el margen de tolerancia de un año (U04, RVC007).
     */
    private function documentMatchesAge(string $documentType, int $age): bool
    {
        return match ($documentType) {
            'CC', 'AS' => $age >= 17,
            'TI' => $age >= 6 && $age <= 19,
            'RC' => $age <= 7,
            'CN' => $age <= 4,
            'MS' => $age <= 18,
            default => true,
        };
    }

    /**
     * Consistencia básica de sexo y edad frente a diagnósticos CIE-10 y CIE-11.
     */
    private function hasDemographicDiagnosisConflict(string $code, string $sex, ?int $ageYears): bool
    {
        if ($code === '') {
            return false;
        }

        // Diagnósticos obstétricos o ginecológicos exclusivos de sexo femenino (CIE-10 O00-O99, N70-N98, Z32-Z36; CIE-11 JA*)
        if ($sex === 'M' && preg_match('/^(O\d{2}|N7[0-7]|N8\d|N9[0-8]|Z3[2-6]|JA\d)/', $code) === 1) {
            return true;
        }

        // Diagnósticos urológicos/genitales exclusivos de sexo masculino (CIE-10 N40-N51, C60-C63; CIE-11 GA90-GA91)
        if ($sex === 'F' && preg_match('/^(N4\d|N5[0-1]|C6[0-3]|GA9[0-1])/', $code) === 1) {
            return true;
        }

        // Diagnósticos perinatales/neonatales (CIE-10 P00-P96; CIE-11 KA*) en pacientes mayores de 1 año
        return $ageYears !== null && $ageYears > 1 && preg_match('/^(P\d{2}|KA\d)/', $code) === 1;
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
