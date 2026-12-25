<?php

declare(strict_types=1);

namespace App\Enums;

enum LandlordAuditAction: string
{
    case TenantCreate = 'tenant_create';
    case TenantUpdate = 'tenant_update';
    case TenantSubdomainChange = 'tenant_subdomain_change';
    case TenantSuspend = 'tenant_suspend';
    case TenantReactivate = 'tenant_reactivate';
    case TenantArchive = 'tenant_archive';
    case TenantDelete = 'tenant_delete';
    case AdminProvision = 'admin_provision';
    case AdminMembershipToggle = 'admin_membership_toggle';
    case AdminPasswordReset = 'admin_password_reset';
    case PlanCreate = 'plan_create';
    case PlanUpdate = 'plan_update';
    case PlanToggle = 'plan_toggle';
    case SubscriptionAssign = 'subscription_assign';
    case SubscriptionChange = 'subscription_change';
    case BillingConnectionSave = 'billing_connection_save';
    case SaasInvoiceEmit = 'saas_invoice_emit';
    case SaasInvoicePaid = 'saas_invoice_paid';
    case SaasInvoiceVoided = 'saas_invoice_voided';
    case CatalogImport = 'catalog_import';
    case CatalogToggle = 'catalog_toggle';
    case SupportTicketReply = 'support_ticket_reply';
    case SupportTicketUpdate = 'support_ticket_update';
    case SupportAttachmentDownload = 'support_attachment_download';
    case SupportAttachmentPurge = 'support_attachment_purge';
    case IncidentCreate = 'incident_create';
    case IncidentUpdate = 'incident_update';
    case ProactiveTicketCreate = 'proactive_ticket_create';
    case HelpArticleSave = 'help_article_save';
    case HelpArticlePromote = 'help_article_promote';
    case SensitiveRequestCreate = 'sensitive_request_create';
    case SuggestionModerate = 'suggestion_moderate';

    public function label(): string
    {
        return match ($this) {
            self::TenantCreate => 'Alta de clínica',
            self::TenantUpdate => 'Edición de clínica',
            self::TenantSubdomainChange => 'Cambio de subdominio',
            self::TenantSuspend => 'Suspensión de clínica',
            self::TenantReactivate => 'Reactivación de clínica',
            self::TenantArchive => 'Archivo de clínica',
            self::TenantDelete => 'Eliminación de clínica vacía',
            self::AdminProvision => 'Alta de Admin IPS',
            self::AdminMembershipToggle => 'Cambio de membresía Admin IPS',
            self::AdminPasswordReset => 'Restablecimiento de clave Admin IPS',
            self::PlanCreate => 'Creación de plan SaaS',
            self::PlanUpdate => 'Edición de plan SaaS',
            self::PlanToggle => 'Activación/inactivación de plan SaaS',
            self::SubscriptionAssign => 'Asignación de plan SaaS',
            self::SubscriptionChange => 'Cambio de plan o cupos',
            self::BillingConnectionSave => 'Configuración Fluvia SaaS',
            self::SaasInvoiceEmit => 'Emisión de factura SaaS',
            self::SaasInvoicePaid => 'Confirmación de pago SaaS',
            self::SaasInvoiceVoided => 'Anulación de factura SaaS',
            self::CatalogImport => 'Importación de catálogo normativo',
            self::CatalogToggle => 'Cambio de estado en catálogo normativo',
            self::SupportTicketReply => 'Respuesta de soporte Landlord',
            self::SupportTicketUpdate => 'Actualización de estado/asignación de ticket',
            self::SupportAttachmentDownload => 'Descarga firmada de adjunto de soporte',
            self::SupportAttachmentPurge => 'Purga automática de adjuntos de soporte',
            self::IncidentCreate => 'Declaración de incidente o mantenimiento',
            self::IncidentUpdate => 'Actualización de incidente o mantenimiento',
            self::ProactiveTicketCreate => 'Creación de ticket proactivo técnico',
            self::HelpArticleSave => 'Creación/edición de guía de ayuda',
            self::HelpArticlePromote => 'Promoción de respuesta a borrador de guía',
            self::SensitiveRequestCreate => 'Solicitud de verificación sensible a AdminIps',
            self::SuggestionModerate => 'Moderación de sugerencia comunitaria',
        };
    }
}
