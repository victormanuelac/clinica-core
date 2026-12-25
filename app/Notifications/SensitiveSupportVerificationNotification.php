<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SensitiveSupportVerificationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $ticketNumber,
        public readonly string $actionLabel,
        public readonly string $summary,
        public readonly string $verifyUrl,
    ) {}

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
            ->subject(sprintf('[%s] Confirmación de solicitud sensible — Clinica Core', $this->ticketNumber))
            ->greeting('Confirmación requerida de Administrador IPS')
            ->line(sprintf('Se registró una solicitud sensible asociada al ticket %s: %s.', $this->ticketNumber, $this->actionLabel))
            ->line(sprintf('Resumen: %s', $this->summary))
            ->line('Este enlace expira en 30 minutos y solo debe confirmarse si reconoces esta solicitud.')
            ->action('Confirmar solicitud sensible', $this->verifyUrl)
            ->line('Aviso contra suplantación: Clinica Core nunca te pedirá contraseñas, códigos 2FA ni datos de pacientes por correo o WhatsApp.');
    }
}
