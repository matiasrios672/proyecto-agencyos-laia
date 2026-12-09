<?php

namespace App\Mail;

use App\Models\Quote;
use App\Services\QuotePdf;
use App\Support\MailTemplates;
use App\Support\Money;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Support\Facades\URL;

class QuoteMail extends TemplateMail
{
    public function __construct(public Quote $quote) {}

    protected function templateKey(): string
    {
        return 'quote.sent';
    }

    protected function templateVars(): array
    {
        $validUntil = $this->quote->valid_until?->locale('es')->translatedFormat('j \d\e F \d\e Y');

        $items = $this->quote->items()->orderBy('position')->get();
        $currency = $this->quote->currency;
        $services = $items->map(fn ($i) => str_replace('|', '/', e($i->description)).' | '
            .((int) $i->quantity > 1 ? $i->quantity.' × '.Money::format($i->unit_price, $currency).' · ' : '')
            .Money::format($i->lineTotal(), $currency).' · '.mb_strtolower($i->frequency->label()))->implode("\n");

        $rows = [
            'Presupuesto' => $this->quote->number,
            'Servicios incluidos' => (string) $items->count(),
            'Subtotal' => Money::format($this->quote->subtotal, $currency),
        ];
        if ((int) $this->quote->discount > 0) {
            $rows['Descuento ('.rtrim(rtrim(number_format((float) $this->quote->discount_percent, 2, ',', ''), '0'), ',').' %)'] = '− '.Money::format($this->quote->discount, $currency);
        }
        if ($validUntil) {
            $rows['Válido hasta'] = $validUntil;
        }

        return [
            'servicios' => $services === '' ? '' : "<x-servicios>\n{$services}\n</x-servicios>",
            'desglose' => MailTemplates::detail($rows),
            'contacto' => $this->quote->creator ? 'Su contacto: '.e($this->quote->creator->name).($this->quote->creator->job_title ? ' · '.e($this->quote->creator->job_title) : '').'.' : '',
            'nombre' => $this->quote->recipientName(),
            'numero' => $this->quote->number,
            'total' => Money::format($this->quote->total, $this->quote->currency),
            'vigencia_texto' => $validUntil ? "Propuesta válida hasta el {$validUntil}." : '',
            'url' => URL::temporarySignedRoute('quotes.public_pdf', now()->addDays(30), ['quote' => $this->quote->id]),
        ];
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => QuotePdf::render($this->quote), "Presupuesto-{$this->quote->number}.pdf")
                ->withMime('application/pdf'),
        ];
    }
}
