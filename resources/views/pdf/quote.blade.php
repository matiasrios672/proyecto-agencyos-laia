@php
    $company = \App\Support\Brand::company();
    $contact = \App\Support\Brand::contact();
    $wa = \App\Support\Brand::whatsapp('sales');
    $validUntil = $quote->valid_until?->locale('es')->translatedFormat('j \d\e F \d\e Y');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Presupuesto {{ $quote->number }}</title>
    <style>
        /* Márgenes arriba y abajo para que, si hay muchos ítems, las páginas siguientes respiren. */
        @page { margin: 34px 0 64px; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5px; line-height: 1.35; color: #232845; margin: 0; }
        table { border-collapse: collapse; }
        .band { background: #162660; color: #fff; margin-top: -34px; padding: 26px 44px 24px; }
        .band table { width: 100%; }
        .band td { vertical-align: top; }
        .logo-img { height: 62px; }
        .right { text-align: right; }
        .eyebrow { font-size: 8px; font-weight: bold; letter-spacing: 2.5px; text-transform: uppercase; color: #f5a773; }
        .num { font-size: 13px; font-weight: bold; margin-top: 3px; }
        .date { font-size: 9px; color: #c9d1ec; margin-top: 3px; }
        .title { font-size: 26px; font-weight: bold; line-height: 1.15; margin-top: 18px; }
        .subtitle { font-size: 11px; color: #c9d1ec; margin-top: 6px; }
        .stripe { width: 100%; }
        .stripe td { height: 6px; padding: 0; font-size: 1px; line-height: 1px; }
        .content { padding: 20px 44px 0; }
        .label { font-size: 8px; font-weight: bold; text-transform: uppercase; letter-spacing: 1.5px; color: #6f7894; margin-bottom: 5px; }
        .muted { color: #5b6489; }
        .meta { width: 100%; margin-bottom: 18px; }
        .meta td { vertical-align: top; }
        .name { font-size: 14px; font-weight: bold; color: #162660; margin-bottom: 3px; }
        .highlight { background: #fdf3ea; padding: 14px 18px; text-align: right; }
        .highlight .big { font-size: 22px; font-weight: bold; color: #162660; margin: 2px 0; }
        table.items { width: 100%; }
        table.items th { text-align: left; font-size: 8px; text-transform: uppercase; letter-spacing: 1px; color: #6f7894; padding: 0 8px 8px; border-bottom: 2px solid #162660; }
        table.items td { padding: 8px 8px; border-bottom: 1px solid #e6e9f3; vertical-align: top; }
        table.items tr { page-break-inside: avoid; }
        .service { font-weight: bold; color: #162660; }
        .freq { font-size: 8.5px; color: #6f7894; margin-top: 3px; }
        .num-col { text-align: right; white-space: nowrap; }
        .totals { width: 50%; margin-left: 50%; margin-top: 12px; page-break-inside: avoid; }
        .totals td { padding: 5px 8px; }
        .totals .grand td { background: #162660; color: #fff; font-size: 13px; font-weight: bold; padding: 11px 8px; }
        .notes { margin-top: 14px; padding: 10px 16px; background: #f5f6fb; border-left: 3px solid #6ab9cf; }
        .block { margin-top: 16px; page-break-inside: avoid; }
        .steps { width: 100%; }
        .steps td { width: 33.33%; vertical-align: top; padding: 0 14px 0 0; font-size: 9.5px; }
        .step-num { font-size: 18px; font-weight: bold; color: #f5a773; }
        .bank { font-size: 9.5px; }
        .cta { margin-top: 16px; background: #162660; color: #fff; padding: 12px 20px; page-break-inside: avoid; }
        .cta-title { font-size: 13px; font-weight: bold; margin-bottom: 4px; }
        .cta a { color: #f5a773; font-weight: bold; text-decoration: none; }
        .footer { position: fixed; bottom: -64px; left: 0; right: 0; height: 44px; padding: 14px 44px 0; border-top: 1px solid #e6e9f3; font-size: 8.5px; color: #6f7894; }
        .footer strong { color: #162660; }
    </style>
</head>
<body>
    <div class="footer">
        <strong>{{ $company }}</strong> · Presupuesto {{ $quote->number }}
        @if($contact['website']) · {{ preg_replace('#^https?://#', '', rtrim($contact['website'], '/')) }}@endif
    </div>

    <div class="band">
        <table>
            <tr>
                <td>@if($logo)<img class="logo-img" src="{{ $logo }}" alt="{{ $company }}">@else<strong style="font-size:24px">{{ $company }}</strong>@endif</td>
                <td class="right">
                    <div class="eyebrow">Presupuesto</div>
                    <div class="num">{{ $quote->number }}</div>
                    <div class="date">{{ $quote->created_at->locale('es')->translatedFormat('j \d\e F \d\e Y') }}</div>
                </td>
            </tr>
        </table>
        <div class="title">Propuesta para {{ $recipient['name'] }}</div>
        <div class="subtitle">Detalle de los servicios propuestos, sus valores y los pasos a seguir.</div>
    </div>
    <table class="stripe"><tr><td style="width:45%;background:#f5a773">&nbsp;</td><td style="background:#6ab9cf">&nbsp;</td></tr></table>

    <div class="content">
        <table class="meta">
            <tr>
                <td style="width:52%">
                    <div class="label">Preparado para</div>
                    <div class="name">{{ $recipient['name'] }}</div>
                    @if($recipient['tax_id'])<div class="muted">CUIT {{ $recipient['tax_id'] }}</div>@endif
                    @if($recipient['email'])<div class="muted">{{ $recipient['email'] }}</div>@endif
                    @if($recipient['phone'])<div class="muted">{{ $recipient['phone'] }}</div>@endif
                </td>
                <td style="width:48%">
                    <div class="highlight">
                        <div class="label" style="margin:0">Total de la propuesta</div>
                        <div class="big">{{ $money['total'] }}</div>
                        <div class="muted">{{ $quote->currency->label() }}</div>
                        @if($validUntil)<div class="muted">Válido hasta el {{ $validUntil }}</div>@endif
                    </div>
                </td>
            </tr>
        </table>

        <table class="items">
            <thead>
                <tr>
                    <th>Servicio</th>
                    <th class="num-col">Cant.</th>
                    <th class="num-col">Precio unit.</th>
                    <th class="num-col">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items as $item)
                    <tr>
                        <td><div class="service">{{ $item['description'] }}</div><div class="freq">{{ $item['frequency'] }}</div></td>
                        <td class="num-col">{{ $item['quantity'] }}</td>
                        <td class="num-col">{{ $item['unit_price'] }}</td>
                        <td class="num-col"><strong>{{ $item['total'] }}</strong></td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table class="totals">
            <tr><td class="muted">Servicios mensuales</td><td class="num-col">{{ $money['monthly'] }}</td></tr>
            <tr><td class="muted">Pagos únicos</td><td class="num-col">{{ $money['once'] }}</td></tr>
            @if($quote->discount > 0)
                <tr><td class="muted">Descuento ({{ rtrim(rtrim(number_format((float) $quote->discount_percent, 2, ',', '.'), '0'), ',') }} %)</td><td class="num-col">− {{ $money['discount'] }}</td></tr>
            @endif
            <tr class="grand"><td>Total</td><td class="num-col">{{ $money['total'] }}</td></tr>
        </table>

        @if($quote->notes)
            <div class="notes">
                <div class="label">Condiciones y notas</div>
                {!! nl2br(e($quote->notes)) !!}
            </div>
        @endif

        <div class="block">
            <div class="label">Próximos pasos</div>
            <table class="steps">
                <tr>
                    <td><div class="step-num">1</div>Revise la propuesta y tome nota de sus consultas.</td>
                    <td><div class="step-num">2</div>Indíquenos si desea ajustar algún punto y lo revisamos juntos.</td>
                    <td><div class="step-num">3</div>Con su confirmación, coordinamos el inicio del trabajo.</td>
                </tr>
            </table>
        </div>

        @if(count($bank))
            <div class="block bank">
                <div class="label">Datos para el pago</div>
                @if(isset($bank['holder']))Titular: {{ $bank['holder'] }}@endif
                @if(isset($bank['cuit'])) · CUIT {{ $bank['cuit'] }}@endif<br>
                @if(isset($bank['name']))Banco: {{ $bank['name'] }}@endif
                @if(isset($bank['cbu'])) · CBU/CVU: {{ $bank['cbu'] }}@endif
                @if(isset($bank['alias'])) · Alias: {{ $bank['alias'] }}@endif
            </div>
        @endif

        @if($wa || $contact['email'])
            <div class="cta">
                <div class="cta-title">Quedamos a su disposición</div>
                @if($wa)<a href="{{ $wa['url'] }}">Escríbanos por WhatsApp</a>@endif
                @if($wa && $contact['email']) &nbsp;·&nbsp; @endif
                @if($contact['email'])<a href="mailto:{{ $contact['email'] }}">{{ $contact['email'] }}</a>@endif
            </div>
        @endif
    </div>
</body>
</html>
