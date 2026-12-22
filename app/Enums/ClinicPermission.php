<?php

declare(strict_types=1);

namespace App\Enums;

enum ClinicPermission: string
{
    case PatientsView = 'patients.view';
    case PatientsManage = 'patients.manage';
    case AppointmentsView = 'appointments.view';
    case AppointmentsManage = 'appointments.manage';
    case VisitingSchedulesManage = 'visiting_schedules.manage';
    case ClinicalRecordsView = 'clinical_records.view';
    case ClinicalRecordsWrite = 'clinical_records.write';
    case ClinicalRecordsSign = 'clinical_records.sign';
    case ClinicalAddendaCreate = 'clinical_addenda.create';
    case RipsView = 'rips.view';
    case RipsManage = 'rips.manage';
    case PayerContractsManage = 'payer_contracts.manage';
    case AuditLogsView = 'audit_logs.view';
    case TenantSettingsManage = 'tenant_settings.manage';
}
