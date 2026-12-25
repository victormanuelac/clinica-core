<?php

declare(strict_types=1);

use App\Actions\Patients\RegisterPatientAction;
use App\Actions\Patients\UpdatePatientAction;
use App\Enums\AffiliationRegime;
use App\Enums\BiologicalSex;
use App\Enums\ColombianDocumentType;
use App\Models\Patient;
use App\Models\User;
use App\Support\ColombianId\ColombianIdParser;
use App\Support\Rips\RipsReference;
use App\Support\Tenancy\TenantContext;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Title('Pacientes')] class extends Component
{
    public string $searchDocument = '';

    public string $scanPayload = '';

    public ?string $scanError = null;

    public bool $showCreateForm = false;

    public ?int $editingPatientId = null;

    public string $document_type = 'CC';

    public string $document_number = '';

    public string $first_name = '';

    public string $last_name = '';

    public string $birth_date = '';

    public string $biological_sex = 'F';

    public string $phone = '';

    public string $email = '';

    public string $address = '';

    public string $municipality_code = '';

    public string $zone_code = '02';

    public string $residence_country_code = '170';

    public string $origin_country_code = '';

    public string $eps_code = '';

    public string $vida_code = '';

    public string $affiliation_regime = 'contributivo';

    public string $allergies = '';

    public bool $habeas_data_accepted = false;

    public function mount(): void
    {
        $this->authorize('viewAny', Patient::class);
    }

    public function interpretScan(ColombianIdParser $parser): void
    {
        $this->authorize('viewAny', Patient::class);
        $this->scanError = null;

        $parsed = $parser->parse($this->scanPayload);

        if ($parsed === null) {
            $this->scanError = 'No fue posible interpretar el código de la cédula. Verifique el lector o ingrese los datos manualmente.';

            return;
        }

        $tenantId = app(TenantContext::class)->id();

        if ($tenantId !== null) {
            $existing = Patient::query()
                ->findByDocument($tenantId, $parsed->documentNumber, $parsed->documentType)
                ->first();

            if ($existing instanceof Patient) {
                $this->searchDocument = $parsed->documentNumber;
                $this->showCreateForm = false;
                $this->scanPayload = '';

                Flux::toast(variant: 'info', text: 'Paciente encontrado en la clínica por lectura de cédula.');

                return;
            }
        }

        $this->authorize('create', Patient::class);

        $this->document_type = $parsed->documentType->value;
        $this->document_number = $parsed->documentNumber;
        $this->first_name = $parsed->firstName;
        $this->last_name = $parsed->lastName;
        $this->birth_date = $parsed->birthDate ?? '';
        $this->biological_sex = $parsed->biologicalSex !== null
            ? $parsed->biologicalSex->value
            : $this->biological_sex;
        $this->showCreateForm = true;
        $this->scanPayload = '';
    }

    public function startEdit(int $patientId): void
    {
        $patient = Patient::query()->findOrFail($patientId);
        $this->authorize('update', $patient);

        $this->editingPatientId = $patient->id;
        $this->document_type = $patient->document_type->value;
        $this->document_number = $patient->document_number_encrypted;
        $this->first_name = $patient->first_name_encrypted;
        $this->last_name = $patient->last_name_encrypted;
        $this->birth_date = $patient->birth_date->toDateString();
        $this->biological_sex = $patient->biological_sex->value;
        $this->phone = $patient->phone_encrypted ?? '';
        $this->email = $patient->email_encrypted ?? '';
        $this->address = $patient->address_encrypted ?? '';
        $this->municipality_code = $patient->municipality_code ?? '';
        $this->zone_code = $patient->zone_code;
        $this->residence_country_code = $patient->residence_country_code;
        $this->origin_country_code = $patient->origin_country_code ?? '';
        $this->eps_code = $patient->eps_code ?? '';
        $this->vida_code = $patient->vida_code ?? '';
        $this->affiliation_regime = $patient->affiliation_regime !== null
            ? $patient->affiliation_regime->value
            : 'contributivo';
        $this->allergies = $patient->allergies_encrypted ?? '';
        $this->habeas_data_accepted = $patient->habeas_data_accepted_at !== null;
        $this->showCreateForm = true;
    }

    public function cancelForm(): void
    {
        $this->reset([
            'editingPatientId',
            'document_number',
            'first_name',
            'last_name',
            'birth_date',
            'phone',
            'email',
            'address',
            'eps_code',
            'vida_code',
            'allergies',
            'habeas_data_accepted',
            'showCreateForm',
        ]);
        $this->municipality_code = '';
        $this->zone_code = '02';
        $this->residence_country_code = '170';
        $this->origin_country_code = '';
        $this->resetValidation();
    }

    public function registerPatient(RegisterPatientAction $registerAction, UpdatePatientAction $updateAction): void
    {
        $existing = $this->editingPatientId !== null ? Patient::query()->findOrFail($this->editingPatientId) : null;

        if ($existing instanceof Patient) {
            $this->authorize('update', $existing);
        } else {
            $this->authorize('create', Patient::class);
        }

        $rules = [
            'document_type' => ['required', Rule::enum(ColombianDocumentType::class)],
            'document_number' => ['required', 'string', 'max:32'],
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'birth_date' => ['required', 'date', 'before_or_equal:today'],
            'biological_sex' => ['required', Rule::enum(BiologicalSex::class)],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:160'],
            'address' => ['nullable', 'string', 'max:255'],
            'municipality_code' => ['nullable', 'regex:/^\d{5}$/'],
            'zone_code' => ['nullable', 'in:01,02'],
            'residence_country_code' => ['required', Rule::in(array_keys(RipsReference::table('countries')))],
            'origin_country_code' => ['nullable', Rule::in(array_keys(RipsReference::table('countries')))],
            'eps_code' => ['nullable', 'string', 'max:20'],
            'vida_code' => ['nullable', 'string', 'max:64'],
            'affiliation_regime' => ['nullable', Rule::enum(AffiliationRegime::class)],
            'allergies' => ['nullable', 'string', 'max:500'],
        ];

        if (! $existing instanceof Patient) {
            $rules['habeas_data_accepted'] = ['accepted'];
        }

        $validated = $this->validate($rules, [
            'habeas_data_accepted.accepted' => 'Debe confirmar la autorización de tratamiento de datos (Ley 1581 de 2012).',
            'municipality_code.regex' => 'El municipio debe ser el código DANE de 5 dígitos.',
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $payload = [
            'document_type' => $validated['document_type'],
            'document_number' => $validated['document_number'],
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'birth_date' => $validated['birth_date'],
            'biological_sex' => $validated['biological_sex'],
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'] ?? null,
            'municipality_code' => ($validated['municipality_code'] ?? '') !== '' ? trim((string) $validated['municipality_code']) : null,
            'zone_code' => ($validated['zone_code'] ?? '') !== '' ? (string) $validated['zone_code'] : '02',
            'residence_country_code' => $validated['residence_country_code'],
            'origin_country_code' => $validated['origin_country_code'] ?? null,
            'eps_code' => $validated['eps_code'] ?? null,
            'vida_code' => ($validated['vida_code'] ?? '') !== '' ? trim((string) $validated['vida_code']) : null,
            'affiliation_regime' => $validated['affiliation_regime'] ?? null,
            'allergies' => $validated['allergies'] ?? null,
        ];

        if ($existing instanceof Patient) {
            $updateAction->handle($existing, $payload, $user);
            $toastMessage = 'Datos del paciente actualizados.';
        } else {
            $registerAction->handle([...$payload, 'habeas_data_accepted' => true], $user);
            $toastMessage = 'Paciente registrado correctamente.';
        }

        $this->cancelForm();

        Flux::toast(variant: 'success', text: $toastMessage);
    }

    /**
     * @return Collection<int, Patient>
     */
    #[Computed]
    public function patients(): Collection
    {
        $tenantId = app(TenantContext::class)->id();

        if ($tenantId === null) {
            return new Collection;
        }

        $rawSearch = trim($this->searchDocument);

        if ($rawSearch === '') {
            return Patient::query()->latest('id')->limit(50)->get();
        }

        $cleanDoc = Patient::normalizeDocumentNumber($rawSearch);

        if ($cleanDoc !== '') {
            $byDocument = Patient::query()
                ->findByDocument($tenantId, $cleanDoc)
                ->limit(50)
                ->get();

            if ($byDocument->isNotEmpty()) {
                return $byDocument;
            }
        }

        $needle = mb_strtolower($rawSearch);

        return Patient::query()
            ->latest('id')
            ->limit(250)
            ->get()
            ->filter(static function (Patient $patient) use ($needle): bool {
                return str_contains(mb_strtolower($patient->full_name_encrypted), $needle)
                    || str_contains(mb_strtolower($patient->document_number_encrypted), $needle);
            })
            ->take(50)
            ->values();
    }

    /**
     * @return array<int, ColombianDocumentType>
     */
    #[Computed]
    public function documentTypes(): array
    {
        return ColombianDocumentType::cases();
    }

    /**
     * @return array<int, BiologicalSex>
     */
    #[Computed]
    public function biologicalSexes(): array
    {
        return BiologicalSex::cases();
    }

    /**
     * @return array<int, AffiliationRegime>
     */
    #[Computed]
    public function affiliationRegimes(): array
    {
        return AffiliationRegime::cases();
    }
};
