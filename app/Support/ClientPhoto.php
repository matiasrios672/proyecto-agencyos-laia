<?php

namespace App\Support;

use App\Models\Client;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Foto o logo del negocio. Nunca se guarda el archivo que llega: se decodifica con GD, se recorta al centro en un cuadrado
 * y se vuelve a codificar en WebP (así se pierden los metadatos y cualquier cosa escondida). Queda en el disco privado.
 */
class ClientPhoto
{
    public const MAX_KB = 4096;

    public const SIZE = 512;

    /** Tope de píxeles antes de decodificar: un archivo chico puede declarar dimensiones enormes y agotar la memoria. */
    private const MAX_SIDE = 10_000;

    private const MAX_PIXELS = 24_000_000;

    public function store(Client $client, UploadedFile $file): void
    {
        $bytes = $this->toSquareWebp((string) $file->getRealPath());
        $path = "client-photos/{$client->id}/".Str::random(40).'.webp';

        if (! Storage::disk('local')->put($path, $bytes)) {
            throw ValidationException::withMessages(['photo' => 'No se pudo guardar la imagen. Probá de nuevo.']);
        }

        $old = $client->photo_path;
        $client->forceFill(['photo_path' => $path])->save();
        $this->delete($old);
    }

    public function remove(Client $client): void
    {
        $old = $client->photo_path;
        $client->forceFill(['photo_path' => null])->save();
        $this->delete($old);
    }

    private function delete(?string $path): void
    {
        if ($path !== null) {
            Storage::disk('local')->delete($path);
        }
    }

    private function toSquareWebp(string $file): string
    {
        $info = @getimagesize($file);
        if ($info === false) {
            $this->fail('El archivo no es una imagen válida.');
        }

        [$width, $height, $type] = $info;
        if ($width < 1 || $height < 1 || $width > self::MAX_SIDE || $height > self::MAX_SIDE || $width * $height > self::MAX_PIXELS) {
            $this->fail('La imagen es demasiado grande (máximo 24 megapíxeles). Achicala y volvé a subirla.');
        }

        $source = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
            IMAGETYPE_PNG => @imagecreatefrompng($file),
            IMAGETYPE_WEBP => @imagecreatefromwebp($file),
            default => false,
        };
        if (! $source instanceof GdImage) {
            $this->fail('No se pudo leer la imagen. Usá un JPG, PNG o WebP (sin animación).');
        }

        $side = min($width, $height);
        $size = min(self::SIZE, $side);
        $square = imagecreatetruecolor($size, $size);
        // Se conserva la transparencia (logos en PNG o WebP).
        imagealphablending($square, false);
        imagesavealpha($square, true);
        imagefill($square, 0, 0, imagecolorallocatealpha($square, 255, 255, 255, 127));
        imagecopyresampled($square, $source, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), $size, $size, $side, $side);
        unset($source);

        // La orientación se aplica sobre el cuadrado ya achicado: da lo mismo y gasta mucha menos memoria.
        if ($type === IMAGETYPE_JPEG) {
            $square = $this->orient($square, $file);
        }

        ob_start();
        imagewebp($square, null, 88);

        return (string) ob_get_clean();
    }

    /** Las fotos de celular vienen "acostadas" y con la rotación anotada en el EXIF, que acá se descarta. */
    private function orient(GdImage $image, string $file): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $orientation = (int) ((@exif_read_data($file) ?: [])['Orientation'] ?? 1);

        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        // imagerotate gira en sentido antihorario.
        $angle = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => -90,
            default => 0,
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['photo' => $message]);
    }
}
