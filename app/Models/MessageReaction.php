<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MessageReaction extends Model
{
    /** Conjunto fijo de reacciones (la interfaz las dibuja como emoji; en la base va la clave). */
    public const TYPES = ['like', 'love', 'laugh', 'wow', 'sad', 'party'];

    protected $fillable = ['message_id', 'user_id', 'reaction'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
