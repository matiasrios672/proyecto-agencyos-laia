<?php

namespace App\Mail;

use App\Models\Lead;
use App\Support\EmailHtml;
use App\Support\LeadMessage;
use App\Support\MailTemplates;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/** Correo comercial a un lead. Siempre lleva cómo darse de baja. */
class LeadMail extends TemplateMail
{
    /** @param  array<string, mixed>  $campaign */
    public function __construct(public ?int $leadId, public array $campaign, public bool $test = false) {}

    protected function templateKey(): string
    {
        return 'lead.outreach';
    }

    protected function templateVars(): array
    {
        return LeadMessage::vars($this->campaign, $this->lead());
    }

    /** Si pidió la baja o se eliminó mientras el correo esperaba en la cola, no se manda. */
    public function send($mailer)
    {
        if ($this->leadId === null) {
            return parent::send($mailer); // prueba al propio equipo
        }

        $lead = Lead::find($this->leadId);
        if ($lead === null || $lead->unsubscribed_at !== null) {
            return null;
        }

        return parent::send($mailer);
    }

    public function envelope(): Envelope
    {
        $envelope = parent::envelope();

        return $this->test ? $envelope->subject('[Prueba] '.$envelope->subject) : $envelope;
    }

    public function content(): Content
    {
        if (($this->campaign['mode'] ?? 'design') === 'html') {
            $html = EmailHtml::render((string) $this->campaign['html'], $this->lead(), $this->unsubscribeUrl());

            return new Content(htmlString: $html, text: 'mail.plain', with: ['text' => EmailHtml::toText($html)]);
        }

        $rendered = MailTemplates::render($this->templateKey(), $this->templateVars());

        return new Content(markdown: 'mail.template', with: [
            'bodyMarkdown' => $rendered['body'],
            'motive' => $rendered['motive'],
            'ctaUrl' => $rendered['cta_url'] ?? null,
            'hero' => $rendered['hero'],
            'unsubscribeUrl' => $this->unsubscribeUrl(),
        ]);
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->unsubscribeUrl().'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    private function lead(): ?Lead
    {
        return $this->leadId === null ? null : Lead::withTrashed()->findOrFail($this->leadId);
    }

    /** En una prueba no hay lead: el enlace de baja es de muestra. */
    private function unsubscribeUrl(): string
    {
        return $this->lead()?->unsubscribeUrl() ?? url('/');
    }
}
