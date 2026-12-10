<?php

namespace App\Http\Requests;

use App\Models\Message;
use App\Support\Messaging\Attachments;
use Illuminate\Foundation\Http\FormRequest;

class MessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // El acceso a la conversación / autoría se resuelve en el controlador.
    }

    public function rules(): array
    {
        return [
            // Puede ir vacío si el mensaje lleva archivos: lo exige SendMessage::clean cuando no los hay.
            'body' => ['nullable', 'string', 'max:'.Message::MAX_LENGTH],
            'mentions' => ['nullable', 'array', 'max:20'],
            'mentions.*' => ['integer'],
            'reply_to_id' => ['nullable', 'integer'],
            'attachments' => ['nullable', 'array', 'max:'.Attachments::MAX_FILES],
            'attachments.*' => ['file', 'max:'.Attachments::MAX_KB],
        ];
    }

    public function messages(): array
    {
        return [
            'attachments.max' => 'Podés adjuntar hasta '.Attachments::MAX_FILES.' archivos por mensaje.',
            'attachments.*.max' => 'Cada archivo puede pesar hasta '.(Attachments::MAX_KB / 1024).' MB.',
            'attachments.*.file' => 'No se pudo subir el archivo.',
            'attachments.*.uploaded' => 'No se pudo subir el archivo (puede que sea demasiado grande).',
            'body.max' => 'El mensaje es demasiado largo (máximo '.Message::MAX_LENGTH.' caracteres).',
        ];
    }
}
