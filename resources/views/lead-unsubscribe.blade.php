<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Baja de correos · {{ $company }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #eef0f7; font-family: system-ui, 'Segoe UI', sans-serif; color: #3b4460; }
        main { background: #fff; border-radius: 20px; max-width: 420px; margin: 20px; padding: 36px; text-align: center; border-top: 6px solid #f5a773; }
        h1 { color: #162660; font-size: 22px; margin: 0 0 12px; }
        button { margin-top: 12px; border: 0; border-radius: 999px; background: #162660; color: #fff; font: inherit; font-weight: 700; padding: 12px 28px; cursor: pointer; }
    </style>
</head>
<body>
    <main>
        @if ($done)
            <h1>Su baja fue registrada</h1>
            <p>No recibirá más correos comerciales de {{ $company }}.</p>
        @else
            <h1>¿Desea dejar de recibir nuestros correos?</h1>
            <p>Confirme y no volveremos a escribirle.</p>
            <form method="post" action="{{ request()->fullUrl() }}">
                <button type="submit">Confirmar la baja</button>
            </form>
        @endif
    </main>
</body>
</html>
