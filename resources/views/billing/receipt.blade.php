<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Recibo {{ $receipt['formattedNumber'] }}</title>
    <style>
        body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; color: #1f2937; margin: 24px; }
        .header { width: 100%; border-bottom: 2px solid #312e81; padding-bottom: 12px; margin-bottom: 16px; }
        .header td { vertical-align: top; }
        .logo { max-height: 54px; max-width: 140px; }
        .title { font-size: 16px; font-weight: bold; color: #111827; margin: 0; }
        .subtitle { font-size: 10px; color: #4b5563; margin: 2px 0 0 0; }
        .badge { display: inline-block; background: #eef2ff; color: #312e81; padding: 4px 10px; font-weight: bold; font-size: 13px; border-radius: 4px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .meta td { padding: 4px 6px; border: 1px solid #e5e7eb; }
        .meta .label { font-weight: bold; background: #f9fafb; width: 22%; color: #374151; }
        .items { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .items th { background: #312e81; color: #ffffff; text-align: left; padding: 6px 8px; font-size: 10px; }
        .items td { padding: 6px 8px; border-bottom: 1px solid #e5e7eb; }
        .right { text-align: right; }
        .total-row td { font-weight: bold; background: #f3f4f6; border-top: 2px solid #312e81; }
        .legend { margin-top: 20px; padding: 8px 10px; border: 1px solid #d1d5db; background: #f9fafb; font-size: 9.5px; color: #374151; text-align: center; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td style="width: 65%;">
                @if (!empty($receipt['logoDataUri']))
                    <img src="{{ $receipt['logoDataUri'] }}" alt="Logo del plantel" class="logo"><br>
                @endif
                <p class="title">{{ $receipt['institutionName'] }}</p>
                @if (!empty($receipt['institutionRif']))
                    <p class="subtitle">RIF: {{ $receipt['institutionRif'] }}</p>
                @endif
                @if (!empty($receipt['institutionAddress']))
                    <p class="subtitle">{{ $receipt['institutionAddress'] }}</p>
                @endif
            </td>
            <td class="right" style="width: 35%;">
                <div class="badge">{{ $receipt['formattedNumber'] }}</div>
                <p class="subtitle" style="margin-top: 6px;">Emitido: {{ $receipt['issuedAt'] }}</p>
                <p class="subtitle">Fecha de pago: {{ $receipt['paidOn'] }}</p>
            </td>
        </tr>
    </table>

    <table class="meta">
        <tr>
            <td class="label">Estudiante</td>
            <td>{{ $receipt['studentName'] }}</td>
            <td class="label">Identificación</td>
            <td>{{ $receipt['studentIdentification'] }}</td>
        </tr>
        <tr>
            <td class="label">Sección / Grado</td>
            <td>{{ $receipt['studentSectionLabel'] ?? '—' }}</td>
            <td class="label">Método de pago</td>
            <td>{{ $receipt['methodLabel'] }}</td>
        </tr>
        <tr>
            <td class="label">Monto pagado ({{ $receipt['currency'] }})</td>
            <td>{{ $receipt['originalAmountFormatted'] }}</td>
            <td class="label">Referencia</td>
            <td>{{ $receipt['reference'] ?? 'Efectivo / sin referencia' }}</td>
        </tr>
        @if (!empty($receipt['exchangeRateFormatted']))
        <tr>
            <td class="label">Tasa aplicada</td>
            <td>Bs. {{ $receipt['exchangeRateFormatted'] }} / USD</td>
            <td class="label">Equivalente USD</td>
            <td>{{ $receipt['usdEquivalentFormatted'] }}</td>
        </tr>
        @endif
    </table>

    <table class="items">
        <thead>
            <tr>
                <th>Concepto / Descripción</th>
                <th>Período</th>
                <th class="right">Monto abonado (USD)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($receipt['items'] as $item)
                <tr>
                    <td>{{ $item['description'] }}</td>
                    <td>{{ $item['periodKey'] }}</td>
                    <td class="right">{{ $item['amountUsdFormatted'] }}</td>
                </tr>
            @endforeach
            <tr class="total-row">
                <td colspan="2" class="right">Total abonado (USD)</td>
                <td class="right">{{ $receipt['usdEquivalentFormatted'] }}</td>
            </tr>
        </tbody>
    </table>

    <div class="legend">
        {{ $receipt['legend'] }}
    </div>
</body>
</html>

