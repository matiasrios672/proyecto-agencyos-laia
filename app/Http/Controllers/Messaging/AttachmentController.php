<?php

namespace App\Http\Controllers\Messaging;

use App\Http\Controllers\Controller;
use App\Models\MessageAttachment;
use App\Support\Messaging\Attachments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Única forma de bajar un adjunto: se vuelve a comprobar el acceso a la conversación en cada pedido. */
class AttachmentController extends Controller
{
    public function __invoke(Request $request, MessageAttachment $attachment)
    {
        $message = $attachment->message;   // null si el mensaje fue eliminado
        abort_unless($message !== null, 404);
        abort_unless($message->conversation->isAccessibleBy($request->user()), 403);
        abort_unless(Storage::disk(Attachments::DISK)->exists($attachment->path), 404);

        // Solo las imágenes se muestran en el navegador; todo lo demás se descarga.
        $inline = $attachment->is_image && ! $request->boolean('descargar');

        return Storage::disk(Attachments::DISK)->response($attachment->path, $attachment->name, [
            'Content-Type' => $attachment->is_image ? $attachment->mime : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; sandbox",
            'Cache-Control' => 'private, no-store',
        ], $inline ? 'inline' : 'attachment');
    }
}
