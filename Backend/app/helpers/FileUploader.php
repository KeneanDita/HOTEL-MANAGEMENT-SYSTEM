<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Core\AppException;
use finfo;

/**
 * Validates and securely stores uploaded hotel images outside executable code paths.
 */
class FileUploader
{
    private string $targetDir;
    private int $maxSizeBytes;
    private array $allowedMimeTypes;

    public function __construct(array $uploadConfig)
    {
        $this->targetDir = rtrim((string) $uploadConfig['hotels_dir'], '/');
        $this->maxSizeBytes = (int) ($uploadConfig['max_size_bytes'] ?? 5 * 1024 * 1024);
        $this->allowedMimeTypes = $uploadConfig['allowed_mime_types'] ?? [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
    }

    /**
     * Validates and moves an uploaded image, returning the generated filename.
     */
    public function uploadHotelImage(array $file): string
    {
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error !== UPLOAD_ERR_OK) {
            throw AppException::badRequest($this->uploadErrorMessage((int) $error));
        }

        $tmpName = $file['tmp_name'] ?? '';
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            throw AppException::badRequest('Invalid uploaded file.');
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > $this->maxSizeBytes) {
            $maxMb = round($this->maxSizeBytes / (1024 * 1024), 1);
            throw AppException::badRequest("Image size must be between 1 byte and {$maxMb} MB.");
        }

        // Verify actual MIME type via fileinfo (do not trust client Content-Type or extension)
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($tmpName);
        if (!is_string($mimeType) || !isset($this->allowedMimeTypes[$mimeType])) {
            throw AppException::badRequest('Only JPEG, PNG, and WebP images are allowed.');
        }

        // Double-check image dimensions/integrity
        if (@getimagesize($tmpName) === false) {
            throw AppException::badRequest('Uploaded file is not a valid image.');
        }

        if (!is_dir($this->targetDir) && !mkdir($this->targetDir, 0755, true) && !is_dir($this->targetDir)) {
            throw new AppException('Failed to prepare upload directory.', 500);
        }

        $extension = $this->allowedMimeTypes[$mimeType];
        $filename = 'hotel_' . bin2hex(random_bytes(16)) . '.' . $extension;
        $destination = $this->targetDir . '/' . $filename;

        if (!move_uploaded_file($tmpName, $destination)) {
            throw new AppException('Failed to save uploaded image.', 500);
        }

        @chmod($destination, 0644);
        return $filename;
    }

    /**
     * Safely deletes a previously stored hotel image.
     */
    public function deleteHotelImage(?string $imagePath): void
    {
        if ($imagePath === null || $imagePath === '') {
            return;
        }

        $filename = basename($imagePath);
        if (!preg_match('/^hotel_[a-f0-9]{32}\.(jpg|png|webp)$/', $filename)) {
            return;
        }

        $fullPath = $this->targetDir . '/' . $filename;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    /**
     * Resolves a validated filename to a readable path for serving via API.
     */
    public function resolveHotelImagePath(string $filename): ?string
    {
        if (!preg_match('/^hotel_[a-f0-9]{32}\.(jpg|png|webp)$/', $filename)) {
            return null;
        }

        $fullPath = $this->targetDir . '/' . $filename;
        return is_file($fullPath) && is_readable($fullPath) ? $fullPath : null;
    }

    private function uploadErrorMessage(int $errorCode): string
    {
        return match ($errorCode) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Uploaded image exceeds the maximum allowed size.',
            UPLOAD_ERR_PARTIAL => 'Image was only partially uploaded.',
            UPLOAD_ERR_NO_FILE => 'No image file was uploaded.',
            default => 'Failed to upload image file.',
        };
    }
}
