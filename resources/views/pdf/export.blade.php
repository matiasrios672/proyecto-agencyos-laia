<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 28px 26px 40px; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5px; color: #232845; margin: 0; }
        .band { background: #162660; color: #fff; padding: 14px 18px; }
        .band table { width: 100%; border-collapse: collapse; }
        .band .co { font-size: 8px; letter-spacing: 2px; text-transform: uppercase; color: #f5a773; font-weight: bold; }
        .band .ttl { font-size: 17px; font-weight: bold; margin-top: 3px; }
        .band .meta { text-align: right; font-size: 8px; color: #c9d1ec; line-height: 1.5; }
        .summary { margin: 8px 0 6px; font-size: 8.5px; color: #5b6489; }
        table.data { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.data th { background: #eef0f8; color: #162660; text-align: left; font-size: 7.5px; text-transform: uppercase; letter-spacing: .6px; padding: 6px 5px; border-bottom: 2px solid #162660; }
        table.data td { padding: 5px; border-bottom: 1px solid #e6e9f3; vertical-align: top; word-wrap: break-word; }
        table.data tr { page-break-inside: avoid; }
        .num { text-align: right; white-space: nowrap; }
        .warn { margin-top: 8px; padding: 6px 9px; background: #fdf3ea; border-left: 3px solid #f5a773; font-size: 8.5px; }
        .footer { position: fixed; bottom: -28px; left: 0; right: 0; font-size: 7.5px; color: #6f7894; border-top: 1px solid #e6e9f3; padding-top: 5px; }
    </style>
</head>
<body>
    <div class="band">
        <table><tr>
            <td><div class="co">{{ $company }}</div><div class="ttl">{{ $title }}</div></td>
            <td class="meta">{{ $at }}<br>Exportado por {{ $by }}<br>{{ $total }} {{ $total === 1 ? 'registro' : 'registros' }}</td>
        </tr></table>
    </div>

    @if (count($summary))
        <div class="summary">Filtros: {{ implode(' · ', $summary) }}</div>
    @endif

    <table class="data">
        <thead>
            <tr>
                @foreach ($columns as $c)
                    <th @class(['num' => $c['money']])>{{ $c['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($row as $i => $value)
                        <td @class(['num' => $columns[$i]['money']])>{{ $value }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) }}" style="text-align:center;padding:18px;color:#6f7894">No hay registros para exportar.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($truncated)
        <div class="warn">El PDF muestra los primeros {{ number_format($limit, 0, ',', '.') }} registros. Para exportar todo, usá Excel.</div>
    @endif

    <div class="footer">{{ $company }} · Documento interno y confidencial</div>
</body>
</html>
