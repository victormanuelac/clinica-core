<?php

declare(strict_types=1);

namespace App\Http\Controllers\Clinical;

use App\Actions\Clinical\IssueClinicalDocumentAction;
use App\Contracts\Clinical\ClinicalDocumentPdfRendererInterface;
use App\Enums\ClinicalDocumentType;
use App\Models\ClinicalDocumentToken;
use App\Models\ClinicalEncounter;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Clinical\ClinicalQrGenerator;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ClinicalDocumentController extends Controller
{
    public function download(
        Request $request,
        ClinicalEncounter $encounter,
        string $type,
        TenantContext $tenantContext,
        IssueClinicalDocumentAction $issuer,
        ClinicalDocumentPdfRendererInterface $pdfRenderer,
    ): Response {
        $tenant = $tenantContext->get();
        $user = $request->user();

        if ($tenant === null || ! $user instanceof User || $encounter->tenant_id !== $tenant->id) {
            abort(404);
        }

        Gate::forUser($user)->authorize('issueOutput', $encounter);

        $documentType = ClinicalDocumentType::tryFrom($type);

        if (! $documentType instanceof ClinicalDocumentType) {
            abort(404);
        }

        $token = $issuer->handle($encounter, $documentType, $user);
        $verificationUrl = route('clinical-documents.verify', ['token' => $token->token]);
        $pdfBytes = $pdfRenderer->render($tenant, $encounter, $token, $documentType, $verificationUrl);
        $filename = sprintf('%s-%s.pdf', strtolower($token->document_number), $encounter->encounter_number);

        return response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0, private',
        ]);
    }

    public function printView(
        Request $request,
        ClinicalEncounter $encounter,
        string $type,
        TenantContext $tenantContext,
        IssueClinicalDocumentAction $issuer,
        ClinicalQrGenerator $qrGenerator,
    ): View {
        $tenant = $tenantContext->get();
        $user = $request->user();

        if ($tenant === null || ! $user instanceof User || $encounter->tenant_id !== $tenant->id) {
            abort(404);
        }

        Gate::forUser($user)->authorize('issueOutput', $encounter);

        $documentType = ClinicalDocumentType::tryFrom($type);

        if (! $documentType instanceof ClinicalDocumentType) {
            abort(404);
        }

        $encounter->loadMissing(['patient', 'professional.user', 'evolution', 'diagnoses', 'procedures', 'addenda.author', 'informedConsents']);

        $token = $issuer->handle($encounter, $documentType, $user);
        $verificationUrl = route('clinical-documents.verify', ['token' => $token->token]);
        $qrSvg = $qrGenerator->svgForUrl($verificationUrl, 132);

        return view('prints.clinical-document', [
            'tenant' => $tenant,
            'encounter' => $encounter,
            'token' => $token,
            'documentType' => $documentType,
            'verificationUrl' => $verificationUrl,
            'qrSvg' => $qrSvg,
        ]);
    }

    public function verify(string $token): View
    {
        // Ley 1581: consulta pública exclusivamente metadatos institucionales y de validez; CERO PHI ni diagnósticos.
        $documentToken = ClinicalDocumentToken::withoutGlobalScopes()
            ->where('token', $token)
            ->firstOrFail();

        $tenant = Tenant::query()->find($documentToken->tenant_id);

        return view('clinical.verify-document', [
            'documentToken' => $documentToken,
            'clinicName' => $tenant instanceof Tenant ? $tenant->name : 'IPS Registrada',
            'clinicNit' => $tenant instanceof Tenant ? $tenant->nit : null,
            'timezone' => $tenant instanceof Tenant ? $tenant->timezone : (string) config('clinica.display_timezone', 'America/Bogota'),
        ]);
    }
}
