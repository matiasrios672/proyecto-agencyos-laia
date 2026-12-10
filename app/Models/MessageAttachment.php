<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Archivo de un mensaje. Vive en el disco privado: solo se entrega por la ruta autorizada de mensajería. */
class MessageAttachment extends Model
{
    protected $fillable = ['message_id', 'name', 'path', 'mime', 'size', 'is_image', 'width', 'height'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'is_image' => 'boolean', 'width' => 'integer', 'height' => 'integer'];
    }

    /** Si el mensaje fue eliminado (borrado lógico) la relación da null: el archivo deja de ser accesible. */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
