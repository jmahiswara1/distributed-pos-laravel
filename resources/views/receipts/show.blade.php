<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Receipt {{ $sale->receipt_number }}</title>
    <style>
        body {
            font-family: "Courier New", monospace;
            width: 80mm;
            margin: 0 auto;
            padding: 12px;
            color: #111827;
            background: #ffffff;
        }
        .line {
            border-top: 1px dashed #9ca3af;
            margin: 12px 0;
        }
        .row {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            font-size: 12px;
            margin: 4px 0;
        }
        .title {
            text-align: center;
            margin-bottom: 12px;
        }
        .title h1 {
            font-size: 16px;
            margin: 0;
        }
        .muted {
            color: #4b5563;
            font-size: 11px;
        }
        .total {
            font-size: 14px;
            font-weight: 700;
        }
        @media print {
            .print-action { display: none; }
            body { padding: 0; }
        }
    </style>
</head>
<body>
    <button class="print-action" onclick="window.print()" style="width:100%;margin-bottom:12px;padding:10px;border:none;background:#111827;color:#fff;border-radius:10px;">Print / Save PDF</button>
    <div class="title">
        <h1>{{ $sale->branch?->name ?? 'POS Branch' }}</h1>
        <div class="muted">{{ $sale->branch?->location }}</div>
        <div class="muted">{{ $sale->receipt_number }}</div>
    </div>

    <div class="row"><span>Tanggal</span><span>{{ optional($sale->sold_at)->format('d/m/Y H:i') }}</span></div>
    <div class="row"><span>Kasir</span><span>{{ $sale->cashier?->name }}</span></div>
    <div class="row"><span>Terminal</span><span>{{ $sale->terminal?->name ?? 'Main POS' }}</span></div>

    <div class="line"></div>

    @foreach ($sale->items as $item)
        <div class="row"><strong>{{ data_get($item->product_snapshot, 'name', 'Item') }}</strong><strong>{{ number_format($item->total, 0, ',', '.') }}</strong></div>
        <div class="row muted"><span>{{ $item->quantity }} x {{ number_format($item->unit_price, 0, ',', '.') }}</span><span>{{ data_get($item->product_snapshot, 'sku') }}</span></div>
    @endforeach

    <div class="line"></div>

    <div class="row"><span>Subtotal</span><span>Rp {{ number_format($sale->subtotal, 0, ',', '.') }}</span></div>
    <div class="row"><span>Diskon</span><span>Rp {{ number_format($sale->discount_total, 0, ',', '.') }}</span></div>
    <div class="row total"><span>Total</span><span>Rp {{ number_format($sale->grand_total, 0, ',', '.') }}</span></div>

    <div class="line"></div>

    @foreach ($sale->payments as $payment)
        <div class="row"><span>{{ strtoupper($payment->method) }}</span><span>Rp {{ number_format($payment->amount, 0, ',', '.') }}</span></div>
    @endforeach

    <div class="row"><span>Kembali</span><span>Rp {{ number_format($sale->change_total, 0, ',', '.') }}</span></div>

    <div class="line"></div>
    <p class="muted" style="text-align:center;">Terima kasih. Sistem POS terdistribusi aktif.</p>
</body>
</html>
