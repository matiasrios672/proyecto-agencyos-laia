<?php

namespace App\Support\Messaging;

use App\Models\Conversation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Archivos adjuntos de los mensajes. Se guardan en el disco PRIVADO con nombre aleatorio.
 * El tipo se decide por el CONTENIDO (finfo), nunca por lo que declara el navegador; SVG y HTML no entran.
 * Las fotos JPG/PNG/WebP se vuelven a codificar (se pierde el EXIF, incluida la ubicación) y se achican.
 *
 * Límites: 5 archivos de hasta 10 MB y 25 MB en total (entra en los 30 MB de post_max_size / nginx de producción).
 */
class Attachments
{
    public const DISK = 'local';

    public const MAX_FILES = 5;

    public const MAX_KB = 10240;

    public const MAX_TOTAL_KB = 25600;

    /** Más que esto no se puede decodificar sin agotar la memoria de PHP. */
    private const MAX_PIXELS = 30_000_000;

    private const MAX_SIDE = 2560;

    private const OOXML = 'application/vnd.openxmlformats-officedocument.';

    private const ODF = 'application/vnd.oasis.opendocument.';

    private const OLE = ['application/msword', 'application/vnd.ms-excel', 'application/vnd.ms-powerpoint', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2'];

    /** @return array<string, list<string>> extensión => tipos que puede detectar finfo en un archivo legítimo */
    private static function documents(): array
    {
        $zip = 'application/zip';

        return [
            'pdf' => ['application/pdf'],
            'docx' => [self::OOXML.'wordprocessingml.document', $zip],
            'xlsx' => [self::OOXML.'spreadsheetml.sheet', $zip],
            'pptx' => [self::OOXML.'presentationml.presentation', $zip],
            'odt' => [self::ODF.'text', $zip],
            'ods' => [self::ODF.'spreadsheet', $zip],
            'odp' => [self::ODF.'presentation', $zip],
            'doc' => self::OLE,
            'xls' => self::OLE,
            'ppt' => self::OLE,
            'zip' => [$zip],
            'txt' => ['text/plain'],
            'csv' => ['text/csv', 'text/plain', 'application/csv'],
        ];
    }

    /**
     * Valida todos y recién después guarda (o ninguno).
     *
     * @param  list<UploadedFile>  $files
     * @return list<array<string, mixed>> atributos de MessageAttachment
     */
    public function store(Conversation $conversation, array $files): array
    {
        if (array_sum(array_map(fn (UploadedFile $f) => (int) $f->getSize(), $files)) > self::MAX_TOTAL_KB * 1024) {
            $this->fail('Los archivos suman más de '.(self::MAX_TOTAL_KB / 1024).' MB. Mandalos en varios mensajes.');
        }

        $checked = array_map(fn (UploadedFile $f) => $this->inspect($f), array_values($files));
        $stored = [];

        try {
            foreach ($checked as [$file, $ext, $mime, $name]) {
                $path = "mensajes/{$conversation->id}/".Str::random(40).".{$ext}";
                $image = str_starts_with($mime, 'image/');
                $content = $image ? $this->reencode($file, $mime) : (string) file_get_contents($file->getRealPath());

                if (! Storage::disk(self::DISK)->put($path, $content)) {
                    $this->fail('No se pudo guardar el archivo. Probá de nuevo.');
                }

                $size = $image ? getimagesizefromstring($content) : false;
                $stored[] = ['path' => $path, 'name' => $name, 'mime' => $mime, 'size' => strlen($content), 'is_image' => $image,
                    'width' => $size[0] ?? null, 'height' => $size[1] ?? null];
            }
        } catch (\Throwable $e) {
            $this->delete(array_column($stored, 'path'));
            throw $e;
        }

        return $stored;
    }

    /** @param  list<string>  $paths */
    public function delete(array $paths): void
    {
        if ($paths !== []) {
            Storage::disk(self::DISK)->delete($paths);
        }
    }

    /** @return array{0: UploadedFile, 1: string, 2: string, 3: string} archivo, extensión, tipo y nombre a mostrar */
    private function inspect(UploadedFile $file): array
    {
        $original = $this->safeName($file->getClientOriginalName());

        if (! $file->isValid() || $file->getRealPath() === false) {
            $this->fail("No se pudo subir «{$original}». Probá de nuevo.");
        }
        if ($file->getSize() > self::MAX_KB * 1024) {
            $this->fail("«{$original}» pesa más de ".(self::MAX_KB / 1024).' MB.');
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $images = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

        if (isset($images[$mime])) {
            $size = @getimagesize($file->getRealPath());
            if ($size === false || $size[0] * $size[1] > self::MAX_PIXELS) {
                $this->fail("La imagen «{$original}» está dañada o es demasiado grande (máximo 30 megapíxeles).");
            }
            $base = pathinfo($original, PATHINFO_FILENAME) ?: 'foto';

            return [$file, $images[$mime], $mime, "{$base}.{$images[$mime]}"];
        }

        $allowed = self::documents()[$ext] ?? null;
        $isText = in_array($ext, ['txt', 'csv'], true);

        if ($allowed === null || ! in_array($mime, $allowed, true)
            || ($isText && str_contains((string) file_get_contents($file->getRealPath()), "\0"))) {
            $this->fail("«{$original}» no es un tipo de archivo permitido (fotos, PDF, documentos de Office, texto, CSV o ZIP).");
        }

        // El tipo guardado sale de la extensión ya verificada (no del navegador).
        return [$file, $ext, $isText ? 'text/plain' : $allowed[0], $original];
    }

    private function reencode(UploadedFile $file, string $mime): string
    {
        $path = $file->getRealPath();

        // GIF: se entrega tal cual para no perder la animación (se sirve como image/gif, con nosniff y sandbox).
        if ($mime === 'image/gif') {
            return (string) file_get_contents($path);
        }

        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            default => @imagecreatefromwebp($path),
        };
        if (! $image) {
            $this->fail('No se pudo procesar la imagen. Probá con otra (JPG o PNG).');
        }

        [$w, $h] = [imagesx($image), imagesy($image)];
        if (max($w, $h) > self::MAX_SIDE) {
            $ratio = self::MAX_SIDE / max($w, $h);
            [$nw, $nh] = [max(1, (int) round($w * $ratio)), max(1, (int) round($h * $ratio))];
            $small = imagecreatetruecolor($nw, $nh);
            imagealphablending($small, false);
            imagecopyresampled($small, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);
            $image = $small;   // libera la original antes de seguir
        } elseif (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        imagesavealpha($image, true);

        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            // Al quitar el EXIF hay que aplicar la rotación que indicaba, o las fotos del celular salen acostadas.
            $angle = match ((int) (@exif_read_data($path)['Orientation'] ?? 1)) {
                3 => 180, 6 => -90, 8 => 90, default => 0,
            };
            if ($angle !== 0) {
                $image = imagerotate($image, $angle, 0);
            }
        }

        ob_start();
        match ($mime) {
            'image/jpeg' => imagejpeg($image, null, 85),
            'image/png' => imagepng($image, null, 7),
            default => imagewebp($image, null, 85),
        };

        return (string) ob_get_clean();
    }

    private function safeName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = trim((string) preg_replace('/\p{C}+/u', '', mb_scrub($name)), " .");
        if (mb_strlen($name) > 150) {
            $ext = pathinfo($name, PATHINFO_EXTENSION);
            $name = mb_substr($name, 0, 140).($ext !== '' ? '.'.mb_substr($ext, 0, 8) : '');
        }

        return $name !== '' ? $name : 'archivo';
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['attachments' => $message]);
    }
}
