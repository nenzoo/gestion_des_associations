<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CoverImageStorageService
{
    public const DISK = 'public';

    public const DIRECTORY_EVENEMENTS = 'evenements';

    public const DIRECTORY_ANNONCES = 'annonces';

    public const MAX_SIZE_KB = 2048;

    /**
     * @var array<string, string>
     */
    public const ALLOWED_MIME_TO_EXTENSION = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * Règles Laravel de validation stricte (format, MIME réel via fileinfo + getimagesize, et taille max 2 Mo).
     *
     * @return list<mixed>
     */
    public static function validationRules(): array
    {
        return [
            'nullable',
            'file',
            'mimes:jpg,jpeg,png,webp',
            'mimetypes:image/jpeg,image/png,image/webp',
            'max:'.self::MAX_SIZE_KB,
            function (string $attribute, mixed $value, \Closure $fail): void {
                if (! $value instanceof UploadedFile) {
                    return;
                }

                if (self::detectRealMimeType($value) === null) {
                    $fail('Le type MIME réel du fichier doit être une image JPEG, PNG ou WebP valide.');
                }
            },
        ];
    }

    /**
     * Inspecte les octets réels du fichier via fileinfo et getimagesize
     * afin de bloquer les extensions falsifiées (MIME spoofing).
     */
    public static function detectRealMimeType(UploadedFile $file): ?string
    {
        $realPath = $file->getRealPath();
        if (! is_string($realPath) || $realPath === '' || ! is_file($realPath)) {
            return null;
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($realPath);
        if (! is_string($detectedMime) || ! array_key_exists($detectedMime, self::ALLOWED_MIME_TO_EXTENSION)) {
            return null;
        }

        $imageInfo = @getimagesize($realPath);
        if (
            $imageInfo === false
            || ($imageInfo[0] ?? 0) < 1
            || ($imageInfo[1] ?? 0) < 1
            || ($imageInfo['mime'] ?? null) !== $detectedMime
        ) {
            return null;
        }

        return $detectedMime;
    }

    /**
     * @return array<string, string>
     */
    public static function validationMessages(): array
    {
        return [
            'image.uploaded' => 'L’image de couverture n’a pas pu être téléversée (taille maximale autorisée : 2 Mo).',
            'image.file' => 'Le fichier sélectionné pour l’image de couverture est invalide.',
            'image.mimes' => 'Formats d’image autorisés : JPEG, JPG, PNG ou WebP uniquement.',
            'image.mimetypes' => 'Le type MIME réel du fichier doit être une image JPEG, PNG ou WebP valide.',
            'image.max' => 'L’image de couverture ne doit pas dépasser 2 Mo.',
            'image_path.prohibited' => 'Le chemin de l’image est géré exclusivement côté serveur.',
        ];
    }

    /**
     * Enregistre une image validée dans le répertoire dédié du disque public
     * avec un nom généré aléatoirement (UUID) et retourne son chemin relatif.
     */
    public function store(UploadedFile $file, string $directory): string
    {
        if (! in_array($directory, [self::DIRECTORY_EVENEMENTS, self::DIRECTORY_ANNONCES], true)) {
            throw new \InvalidArgumentException("Répertoire de stockage d'image non autorisé : {$directory}");
        }

        $detectedMime = self::detectRealMimeType($file);
        if ($detectedMime === null || ! array_key_exists($detectedMime, self::ALLOWED_MIME_TO_EXTENSION)) {
            throw new BusinessRuleException(
                message: 'Le type MIME réel du fichier doit être une image JPEG, PNG ou WebP valide.',
                errorCode: 'INVALID_IMAGE_MIME',
                statusCode: 422,
                field: 'image',
            );
        }

        $extension = self::ALLOWED_MIME_TO_EXTENSION[$detectedMime];
        $filename = Str::uuid()->toString().'.'.$extension;

        $storedPath = Storage::disk(self::DISK)->putFileAs($directory, $file, $filename);
        if (! is_string($storedPath) || $storedPath === '') {
            throw new BusinessRuleException(
                message: 'Impossible d’enregistrer l’image sur le serveur.',
                errorCode: 'IMAGE_STORAGE_FAILED',
                statusCode: 500,
                field: 'image',
            );
        }

        return $storedPath;
    }

    /**
     * Supprime proprement un fichier existant du disque public en vérifiant son périmètre.
     */
    public function delete(?string $path): void
    {
        if ($path === null) {
            return;
        }

        $clean = ltrim(trim($path), '/');
        if ($clean === '' || str_contains($clean, '..')) {
            return;
        }

        $allowedPrefix = str_starts_with($clean, self::DIRECTORY_EVENEMENTS.'/')
            || str_starts_with($clean, self::DIRECTORY_ANNONCES.'/');
        if (! $allowedPrefix) {
            return;
        }

        $disk = Storage::disk(self::DISK);
        if ($disk->exists($clean)) {
            $disk->delete($clean);
        }
    }

    /**
     * Retourne l'URL publique exploitable par React ou null si aucune image.
     */
    public function publicUrl(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }

        return Storage::disk(self::DISK)->url(ltrim(trim($path), '/'));
    }
}
