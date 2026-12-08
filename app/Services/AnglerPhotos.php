<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pliki zdjęć wędkarzy (zadanie 072, R92–R94) — zdjęcie w koncie i jego kopia przy pozwoleniu.
 *
 * ⚠️ **Dysk jawnie prywatny — ten sam co oryginały zdjęć łowisk** (`media-library.disk_name`: lokalnie `local`,
 * w chmurze `gcs-private`). Nie dysk domyślny (lokalnie `public`), bez nowej zmiennej środowiskowej; ochronę przed
 * dyskiem instancji daje `AppServiceProvider::assertUploadDiskIsSafe()`, który już sprawdza ten dysk.
 *
 * ⚠️ **Plik nie ma publicznego adresu.** Odczyt wyłącznie przez trasę z autoryzacją (`AnglerPhotoController`),
 * która woła `response()`. Nazwa pliku losowa, bez danych wędkarza.
 *
 * Przekodowanie (R93): JPG, PNG, WebP do 5 MB → ten sam oczyszczacz co zdjęcia łowisk
 * (`FisheryImages::sanitizeOriginal()`: obrót według EXIF, zmniejszenie, bez metadanych, w tym GPS).
 */
final class AnglerPhotos
{
    /** @var list<string> */
    public const ACCEPTED_MIME_TYPES = FisheryImages::ACCEPTED_MIME_TYPES;

    /** Najwyższy rozmiar pliku w KB (reguła `max` walidacji). */
    public const MAX_KILOBYTES = 5120;

    private const ACCOUNT_DIRECTORY = 'angler-photos';

    private const PERMIT_DIRECTORY = 'permit-photos';

    public static function disk(): string
    {
        return FisheryImages::originalsDisk();
    }

    /**
     * Reguły walidacji pola zdjęcia — jedno miejsce dla formularza konta (i zakupu w etapie 7).
     *
     * @return list<string>
     */
    public static function rules(): array
    {
        return ['file', 'mimetypes:'.implode(',', self::ACCEPTED_MIME_TYPES), 'max:'.self::MAX_KILOBYTES];
    }

    /** Oczyszcza przesłany plik i zapisuje go pod losową nazwą; zwraca ścieżkę na dysku prywatnym. */
    public static function store(UploadedFile $file): string
    {
        $mimeType = (string) mime_content_type((string) $file->getRealPath());

        if (! in_array($mimeType, self::ACCEPTED_MIME_TYPES, true)) {
            throw new \InvalidArgumentException("Unsupported photo type [{$mimeType}].");
        }

        $temporary = (string) tempnam(sys_get_temp_dir(), 'angler-photo');

        try {
            copy((string) $file->getRealPath(), $temporary);
            FisheryImages::sanitizeOriginal($temporary, $mimeType);
            $path = self::ACCOUNT_DIRECTORY.'/'.Str::uuid()->toString().self::extension($mimeType);
            $stream = fopen($temporary, 'rb');
            Storage::disk(self::disk())->writeStream($path, $stream);

            if (is_resource($stream)) {
                fclose($stream);
            }

            return $path;
        } finally {
            if (file_exists($temporary)) {
                unlink($temporary);
            }
        }
    }

    /**
     * Osobna kopia pliku dla pozwolenia (R91) — zmiana albo usunięcie zdjęcia w koncie kopii nie rusza.
     */
    public static function copyForPermit(string $path): ?string
    {
        $disk = Storage::disk(self::disk());

        if (! $disk->exists($path)) {
            return null;
        }

        $copy = self::PERMIT_DIRECTORY.'/'.Str::uuid()->toString().'.'.pathinfo($path, PATHINFO_EXTENSION);
        $disk->copy($path, $copy);

        return $copy;
    }

    public static function delete(?string $path): void
    {
        if (filled($path)) {
            Storage::disk(self::disk())->delete((string) $path);
        }
    }

    /** Odpowiedź z plikiem — prywatna, bez zapisu w pamięci podręcznej; brak pliku → 404. */
    public static function response(?string $path): StreamedResponse
    {
        $disk = Storage::disk(self::disk());

        abort_if(blank($path) || ! $disk->exists((string) $path), 404);

        return $disk->response((string) $path, null, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }

    private static function extension(string $mimeType): string
    {
        return match ($mimeType) {
            'image/png' => '.png',
            'image/webp' => '.webp',
            default => '.jpg',
        };
    }
}
