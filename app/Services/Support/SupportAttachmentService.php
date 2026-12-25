<?php

declare(strict_types=1);

namespace App\Services\Support;

use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Models\SupportTicketMessage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

readonly class SupportAttachmentService
{
    /** @var array<int, string> */
    private const array ALLOWED_MIMES = [
        'image/png',
        'image/jpeg',
        'image/webp',
        'application/pdf',
    ];

    private const int MAX_BYTES = 5 * 1024 * 1024; // 5 MB

    public function store(
        SupportTicket $ticket,
        ?SupportTicketMessage $message,
        User $uploader,
        UploadedFile $file,
        bool $noPhiConfirmed,
    ): SupportTicketAttachment {
        if (! $noPhiConfirmed) {
            throw ValidationException::withMessages([
                'noPhiConfirmed' => 'Debes confirmar que el archivo no expone cédulas, nombres ni historias clínicas de pacientes.',
            ]);
        }

        $mime = (string) ($file->getMimeType() ?? $file->getClientMimeType());

        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw ValidationException::withMessages([
                'attachment' => 'Solo se permiten archivos PNG, JPG, WEBP o PDF.',
            ]);
        }

        $size = (int) ($file->getSize() ?: 0);

        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw ValidationException::withMessages([
                'attachment' => 'El adjunto debe pesar máximo 5 MB.',
            ]);
        }

        $extension = match ($mime) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            default => 'pdf',
        };

        $safeName = Str::limit(
            preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $file->getClientOriginalName()) ?: 'adjunto.'.$extension,
            160,
            '',
        );

        $disk = 'local';
        $relativePath = sprintf(
            'support/%d/%s/%s.%s',
            $ticket->tenant_id,
            $ticket->ticket_number,
            Str::uuid()->toString(),
            $extension,
        );

        $contents = $this->stripExifIfImage($file, $mime);
        Storage::disk($disk)->put($relativePath, $contents);

        return SupportTicketAttachment::query()->create([
            'support_ticket_id' => $ticket->id,
            'support_ticket_message_id' => $message?->id,
            'uploaded_by_user_id' => $uploader->id,
            'disk' => $disk,
            'storage_path' => $relativePath,
            'original_name' => $safeName,
            'mime_type' => $mime,
            'size_bytes' => strlen($contents),
            'no_phi_confirmed' => true,
            'purge_after_at' => now()->utc()->addDays(60),
        ]);
    }

    public function signedTenantDownloadUrl(SupportTicketAttachment $attachment): string
    {
        return URL::temporarySignedRoute(
            'support.attachments.download',
            now()->addMinutes(5),
            ['attachment' => $attachment->id],
        );
    }

    public function signedLandlordDownloadUrl(SupportTicketAttachment $attachment): string
    {
        return URL::temporarySignedRoute(
            'landlord.support.attachments.download',
            now()->addMinutes(5),
            ['attachment' => $attachment->id],
        );
    }

    public function purgeAttachment(SupportTicketAttachment $attachment): bool
    {
        if ($attachment->isPurged()) {
            return false;
        }

        if (Storage::disk($attachment->disk)->exists($attachment->storage_path)) {
            Storage::disk($attachment->disk)->delete($attachment->storage_path);
        }

        $attachment->forceFill([
            'purged_at' => now()->utc(),
        ])->save();

        return true;
    }

    private function stripExifIfImage(UploadedFile $file, string $mime): string
    {
        $raw = (string) file_get_contents($file->getRealPath() ?: $file->path());

        if ($mime === 'application/pdf' || ! function_exists('imagecreatefromstring')) {
            return $raw;
        }

        $image = @imagecreatefromstring($raw);

        if ($image === false) {
            return $raw;
        }

        ob_start();

        $encoded = match ($mime) {
            'image/png' => imagepng($image, null, 6),
            'image/jpeg' => imagejpeg($image, null, 88),
            'image/webp' => function_exists('imagewebp') ? imagewebp($image, null, 85) : false,
            default => false,
        };

        $output = ob_get_clean();
        imagedestroy($image);

        if ($encoded && is_string($output) && $output !== '') {
            return $output;
        }

        return $raw;
    }
}
