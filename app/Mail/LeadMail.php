<?php

namespace App\Mail;

use App\Models\Lead;
use App\Support\LeadMessage;
use App\Support\MailTemplates;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Headers;

/** Correo comercial a un lead. Siempre lleva cómo darse de baja. */
class LeadMail extends TemplateMail
{
    /** @param  array<string, mixed>  $campaign */
    public function __construct(public int $leadId, public array $campaign) {}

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
        $lead = Lead::find($this->leadId);
        if ($lead === null || $lead->unsubscribed_at !== null) {
            return null;
        }

        return parent::send($mailer);
    }

    public function content(): Content
    {
        $rendered = MailTemplates::render($this->templateKey(), $this->templateVars());

        return new Content(markdown: 'mail.template', with: [
            'bodyMarkdown' => $rendered['body'],
            'motive' => $rendered['motive'],
            'hero' => $rendered['hero'],
            'unsubscribeUrl' => $this->lead()->unsubscribeUrl(),
        ]);
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->lead()->unsubscribeUrl().'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    private function lead(): Lead
    {
        return Lead::withTrashed()->findOrFail($this->leadId);
    }
}
