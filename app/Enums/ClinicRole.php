<?php

declare(strict_types=1);

namespace App\Enums;

enum ClinicRole: string
{
    case AdminIps = 'admin_ips';
    case Medico = 'medico';
    case EspecialistaVisitante = 'especialista_visitante';
    case Recepcion = 'recepcion';
    case Facturador = 'facturador';
    case Auditor = 'auditor';

    public function label(): string
    {
        return match ($this) {
            self::AdminIps => 'Administrador IPS',
            self::Medico => 'Médico',
            self::EspecialistaVisitante => 'Especialista visitante',
            self::Recepcion => 'Recepción',
            self::Facturador => 'Facturador',
            self::Auditor => 'Auditor',
        };
    }

    /**
     * @return array<int, ClinicPermission>
     */
    public function defaultPermissions(): array
    {
        return match ($this) {
            self::AdminIps => ClinicPermission::cases(),
            self::Medico => [
                ClinicPermission::PatientsView,
                ClinicPermission::PatientsManage,
                ClinicPermission::AppointmentsView,
                ClinicPermission::ClinicalRecordsView,
                ClinicPermission::ClinicalRecordsWrite,
                ClinicPermission::ClinicalRecordsSign,
                ClinicPermission::ClinicalAddendaCreate,
            ],
            self::EspecialistaVisitante => [
                ClinicPermission::PatientsView,
                ClinicPermission::AppointmentsView,
                ClinicPermission::VisitingSchedulesManage,
                ClinicPermission::ClinicalRecordsView,
                ClinicPermission::ClinicalRecordsWrite,
                ClinicPermission::ClinicalRecordsSign,
                ClinicPermission::ClinicalAddendaCreate,
            ],
            self::Recepcion => [
                ClinicPermission::PatientsView,
                ClinicPermission::PatientsManage,
                ClinicPermission::AppointmentsView,
                ClinicPermission::AppointmentsManage,
            ],
            self::Facturador => [
                ClinicPermission::PatientsView,
                ClinicPermission::AppointmentsView,
                ClinicPermission::RipsView,
                ClinicPermission::RipsManage,
                ClinicPermission::PayerContractsManage,
            ],
            self::Auditor => [
                ClinicPermission::PatientsView,
                ClinicPermission::AppointmentsView,
                ClinicPermission::ClinicalRecordsView,
                ClinicPermission::RipsView,
                ClinicPermission::AuditLogsView,
            ],
        };
    }
}
