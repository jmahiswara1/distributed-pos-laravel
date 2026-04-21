<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <style>
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            margin: 28px;
            color: #0f172a;
            font-size: 12px;
        }
        h1, h2, h3, p {
            margin: 0;
        }
        h1 {
            font-size: 24px;
            margin-bottom: 8px;
        }
        h2 {
            font-size: 15px;
            margin: 24px 0 10px;
        }
        .meta {
            color: #475569;
            margin-bottom: 18px;
        }
        .summary-table,
        .data-table {
            width: 100%;
            border-collapse: collapse;
        }
        .summary-table td {
            width: 50%;
            vertical-align: top;
            padding: 0 8px 8px 0;
        }
        .summary-card {
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 12px 14px;
        }
        .summary-label {
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #64748b;
        }
        .summary-value {
            margin-top: 6px;
            font-size: 18px;
            font-weight: 700;
        }
        .data-table {
            margin-top: 8px;
        }
        .data-table th,
        .data-table td {
            border: 1px solid #cbd5e1;
            padding: 8px 10px;
            text-align: left;
        }
        .data-table th {
            background: #e2e8f0;
        }
        .key-value-label {
            width: 35%;
            font-weight: 700;
            background: #f8fafc;
        }
        .section-note {
            color: #64748b;
            margin-top: 2px;
        }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <p class="meta">Dibuat pada {{ $generatedAt }}</p>
    @if ($periodLabel)
        <p class="meta">Periode {{ $periodLabel }}</p>
    @endif

    @if (! empty($summaryRows))
        <table class="summary-table">
            <tbody>
            @foreach (array_chunk($summaryRows, 2) as $chunk)
                <tr>
                    @foreach ($chunk as [$label, $value])
                        <td>
                            <div class="summary-card">
                                <p class="summary-label">{{ $label }}</p>
                                <p class="summary-value">{{ $value }}</p>
                            </div>
                        </td>
                    @endforeach
                    @if (count($chunk) === 1)
                        <td></td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif

    @foreach ($sections as $section)
        <h2>{{ $section['label'] }}</h2>

        @if ($section['type'] === 'key_value')
            <table class="data-table">
                <tbody>
                @foreach ($section['rows'] as [$label, $value])
                    <tr>
                        <td class="key-value-label">{{ $label }}</td>
                        <td>{{ $value }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @else
            <table class="data-table">
                <thead>
                <tr>
                    @foreach ($section['columns'] as $column)
                        <th>{{ $column }}</th>
                    @endforeach
                </tr>
                </thead>
                <tbody>
                @foreach ($section['rows'] as $row)
                    <tr>
                        @foreach ($row as $value)
                            <td>{{ $value }}</td>
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    @endforeach
</body>
</html>
