<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RipsDeadlineAlertNotification extends Notification
{
    use Queueable;

    /**
     * @param  array<int, array{
     *     invoice_number: string,
     *     cucon_code: string|null,
     *     due_date: string,
     *     tier: string,
     *     label: string,
     * }>  $items
     */
    public function __construct(
        public readonly string $clinicName,
        public readonly string $highestTier,
        public readonly array $items,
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
        $severityLabel = match ($this->highestTier) {
            'red' => 'CRÍTICO (Días 21–22 o vencido)',
            'orange' => 'ALERTA ACTIVA (Días 18–20)',
            default => 'PRIORIDAD MEDIA (Días 13–17)',
        };

        $mail = (new MailMessage)
            ->subject(sprintf('[%s] Semáforo FEV-RIPS 22 días hábiles — %s', $this->clinicName, $severityLabel))
            ->greeting(sprintf('Resumen operativo de radicación MUV — %s', $this->clinicName))
            ->line(sprintf(
                'Se detectaron %d factura(s) o transmisiones FEV-RIPS sin CUV dentro de la ventana de seguimiento de 22 días hábiles (Res. 948/2026):',
                count($this->items),
            ));

        foreach (array_slice($this->items, 0, 15) as $item) {
            $mail->line(sprintf(
                '• %s | CUCON: %s | Vence: %s | %s',
                $item['invoice_number'],
                $item['cucon_code'] ?? 'N/A',
                $item['due_date'],
                $item['label'],
            ));
        }

        if (count($this->items) > 15) {
            $mail->line(sprintf('… y %d factura(s) adicionales pendientes en el tablero FEV-RIPS.', count($this->items) - 15));
        }

        return $mail->line('Este aviso operativo no incluye datos clínicos ni información personal de pacientes (Ley 1581 de 2012).');
    }
}
