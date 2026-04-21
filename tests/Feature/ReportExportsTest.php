<?php

use App\Enums\SaleStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\Terminal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('exports a branch report as pdf', function () {
    config()->set('pos.instance_mode', 'branch');
    config()->set('pos.branch_code', 'BR-001');

    $branch = Branch::query()->create([
        'code' => 'BR-001',
        'name' => 'Cabang Laporan',
        'sync_token' => 'token-branch',
        'origin_instance_id' => 'test',
        'version' => 1,
    ]);

    $cashier = User::factory()->create([
        'branch_id' => $branch->id,
        'role' => UserRole::Kasir,
    ]);

    $response = $this->actingAs($cashier)->get(route('branch.reports.export', 'pdf'));

    $response->assertOk();

    expect($response->headers->get('content-type'))->toContain('application/pdf')
        ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');
});

it('exports a central report as xlsx workbook', function () {
    config()->set('pos.instance_mode', 'central');

    $branch = Branch::query()->create([
        'code' => 'BR-001',
        'name' => 'Cabang Pusat',
        'sync_token' => 'token-central',
        'origin_instance_id' => 'central',
        'version' => 1,
    ]);

    $terminal = Terminal::query()->create([
        'branch_id' => $branch->id,
        'code' => 'BR-001-T1',
        'name' => 'Terminal Utama',
        'origin_instance_id' => 'central',
        'version' => 1,
    ]);

    $admin = User::factory()->create([
        'role' => UserRole::SuperadminPusat,
        'branch_id' => null,
    ]);

    $cashier = User::factory()->create([
        'branch_id' => $branch->id,
        'role' => UserRole::Kasir,
    ]);

    $sale = Sale::query()->create([
        'branch_id' => $branch->id,
        'terminal_id' => $terminal->id,
        'cashier_id' => $cashier->id,
        'receipt_number' => 'INV-001',
        'subtotal' => 45000,
        'discount_total' => 5000,
        'tax_total' => 0,
        'grand_total' => 40000,
        'payment_total' => 40000,
        'change_total' => 0,
        'item_count' => 2,
        'sold_at' => now(),
        'status' => SaleStatus::Completed,
        'origin_instance_id' => 'central',
        'version' => 1,
    ]);

    Payment::query()->create([
        'sale_id' => $sale->id,
        'method' => 'cash',
        'amount' => 40000,
        'paid_at' => now(),
    ]);

    $response = $this->actingAs($admin)->get(route('central.reports.export', 'excel'));

    $response->assertOk()->assertDownload('laporan-pusat.xlsx');

    $stream = $response->streamedContent();

    expect($response->headers->get('content-type'))
        ->toContain('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->and(substr($stream, 0, 2))
        ->toBe('PK');

    $path = tempnam(sys_get_temp_dir(), 'xlsx-test-');
    file_put_contents($path, $stream);

    $zip = new ZipArchive();
    $opened = $zip->open($path);

    expect($opened)->toBeTrue();
    expect($zip->getFromName('xl/workbook.xml'))->toContain('Ringkasan')->toContain('Per Cabang');

    $zip->close();
    @unlink($path);
});
