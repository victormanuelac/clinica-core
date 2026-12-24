<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\SupportTicket;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SupportTicketUpdatedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Notificación estrictamente SIN cuerpo del mensaje ni adjuntos (regla Cero PHI).
     */
    public function __construct(
        public readonly string $ticketNumber,
        public readonly string $eventLabel,
        public readonly string $statusLabel,
        public readonly string $portalUrl,
    ) {}

    public static function forTicket(SupportTicket $ticket, string $eventLabel): self
    {
        $tenant = $ticket->tenant()->first();
        $baseDomain = (string) config('tenancy.base_domain', 'localhost');
        $scheme = str_starts_with((string) config('app.url', 'http://localhost'), 'https://') ? 'https' : 'http';
        $url = $tenant !== null
            ? sprintf('%s://%s.%s/soporte?ticket=%s', $scheme, $tenant->subdomain, $baseDomain, $ticket->ticket_number)
            : rtrim((string) config('app.url', 'http://localhost'), '/').'/soporte';

        return new self(
            ticketNumber: $ticket->ticket_number,
            eventLabel: $eventLabel,
            statusLabel: $ticket->status->label(),
            portalUrl: $url,
        );
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(sprintf('[%s] %s — Clinica Core', $this->ticketNumber, $this->eventLabel))
            ->greeting('Actualización de solicitud de soporte')
            ->line(sprintf('Tu ticket %s registró un movimiento: %s.', $this->ticketNumber, $this->eventLabel))
            ->line(sprintf('Estado actual: %s.', $this->statusLabel))
            ->line('Por seguridad y cumplimiento de Ley 1581, este correo no incluye el detalle del hilo ni adjuntos.')
            ->action('Ver ticket en el portal', $this->portalUrl)
            ->line('Aviso contra suplantación: Clinica Core nunca te pedirá contraseñas, códigos 2FA ni datos de pacientes por correo o WhatsApp.');
    }
}
