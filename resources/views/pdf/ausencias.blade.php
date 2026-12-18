<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Ausencias y bajas</title>
    <style>
        @page { margin: 30px 35px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1e293b; }
        h1 { font-size: 22px; color: #0f172a; margin-bottom: 5px; }
        p { color: #475569; margin-bottom: 18px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th { background: #334155; color: white; text-align: left; padding: 8px 5px; }
        td { border-bottom: 1px solid #e2e8f0; padding: 8px 5px; vertical-align: top; overflow-wrap: break-word; white-space: pre-line; }
    </style>
</head>
<body>
    <h1>Ausencias, vacaciones y bajas</h1>
    <p>MiTa · Recursos Humanos · {{ now('Europe/Madrid')->format('d/m/Y') }} · {{ count($filas) }} registros</p>
    <table>
        <colgroup>
            <col style="width: 10%">
            <col style="width: 9%">
            <col style="width: 7%">
            <col style="width: 9%">
            <col style="width: 9%">
            <col style="width: 12%">
            <col style="width: 20%">
            <col style="width: 7%">
            <col style="width: 8%">
            <col style="width: 9%">
        </colgroup>
        <thead>
            <tr>
                @foreach($cabeceras as $cabecera)
                    <th>{{ $cabecera }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($filas as $fila)
                <tr>
                    @foreach($fila as $valor)
                        <td>{{ $valor }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($cabeceras) }}">No se encontraron registros de ausencia.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
