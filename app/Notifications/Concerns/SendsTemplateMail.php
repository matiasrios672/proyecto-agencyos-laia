<?php

namespace App\Notifications\Concerns;

use App\Models\User;
use App\Support\MailTemplates;
use App\Support\NotificationPrefs;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Permite que una notificación también salga por correo usando una plantilla editable
 * (Administración → Plantillas de correo), respetando si el correo está activado o no.
 */
trait SendsTemplateMail
{
    abstract protected function templateKey(): string;

    /** @return array<string, string|null> */
    abstract protected function templateVars(object $notifiable): array;

    /** @return array<int, string> ['mail'] si la plantilla está activa, la persona tiene email y no apagó el correo para esta categoría. */
    protected function mailChannels(object $notifiable): array
    {
        if (! MailTemplates::enabled($this->templateKey()) || blank($notifiable->email ?? null)) {
            return [];
        }

        // Seguridad (categoría null) siempre sale; el resto respeta lo que la persona eligió para el correo.
        if ($notifiable instanceof User && ! NotificationPrefs::wants($notifiable, NotificationPrefs::categoryFor($this), 'mail')) {
            return [];
        }

        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $rendered = MailTemplates::render($this->templateKey(), $this->templateVars($notifiable));

        return (new MailMessage)
            ->subject($rendered['subject'])
            ->markdown('mail.template', ['bodyMarkdown' => $rendered['body'], 'motive' => $rendered['motive'], 'ctaUrl' => $rendered['cta_url'] ?? null, 'hero' => $rendered['hero']]);
    }
}
