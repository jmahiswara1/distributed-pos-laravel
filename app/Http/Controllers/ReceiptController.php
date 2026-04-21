<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use Illuminate\Contracts\View\View;

class ReceiptController extends Controller
{
    public function show(Sale $sale): View
    {
        $sale->load(['branch', 'terminal', 'cashier', 'items', 'payments']);

        return view('receipts.show', [
            'sale' => $sale,
        ]);
    }
}
