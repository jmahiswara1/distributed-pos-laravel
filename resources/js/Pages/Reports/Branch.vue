<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';

defineProps<{
    report: {
        summary: Record<string, number>;
        payment_breakdown: Array<{ method: string; amount: number; transactions: number }>;
        cash_breakdown: Record<string, number>;
        shifts: Array<{ uuid: string; cashier?: string | null; status: string; opened_at: string; variance?: number | null }>;
        recent_sales: Array<{ uuid: string; receipt_number: string; cashier?: string | null; status: string; sold_at: string; grand_total: number }>;
    };
}>();
</script>

<template>
    <Head title="Laporan Cabang" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h1 class="text-3xl font-semibold text-white">Laporan Cabang</h1>
                    <p class="mt-2 text-sm text-slate-400">Ringkasan shift, cashflow, metode bayar, dan transaksi terbaru di cabang aktif.</p>
                </div>
                <div class="flex gap-3">
                    <a :href="route('branch.reports.export', 'excel')" class="action-secondary">Export Excel</a>
                    <a :href="route('branch.reports.export', 'pdf')" target="_blank" class="action-primary">Export PDF</a>
                </div>
            </div>
        </template>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div class="metric-card"><p class="metric-label">Sales Count</p><p class="metric-value">{{ report.summary.sales_count }}</p></div>
            <div class="metric-card"><p class="metric-label">Gross Sales</p><p class="metric-value">Rp {{ report.summary.gross_sales.toLocaleString('id-ID') }}</p></div>
            <div class="metric-card"><p class="metric-label">Net Sales</p><p class="metric-value">Rp {{ report.summary.net_sales.toLocaleString('id-ID') }}</p></div>
            <div class="metric-card"><p class="metric-label">Void Total</p><p class="metric-value">Rp {{ report.summary.void_total.toLocaleString('id-ID') }}</p></div>
        </div>

        <div class="mt-4 grid gap-4 xl:grid-cols-2">
            <section class="panel">
                <p class="metric-label">Metode Bayar</p>
                <div class="mt-4 grid gap-3 md:grid-cols-2">
                    <div v-for="item in report.payment_breakdown" :key="item.method" class="rounded-2xl border border-white/10 bg-white/5 p-4">
                        <p class="text-xs uppercase tracking-[0.24em] text-slate-400">{{ item.method }}</p>
                        <p class="mt-3 text-2xl font-semibold text-white">Rp {{ item.amount.toLocaleString('id-ID') }}</p>
                        <p class="mt-1 text-sm text-slate-400">{{ item.transactions }} transaksi</p>
                    </div>
                </div>
            </section>

            <section class="panel">
                <p class="metric-label">Cash Flow</p>
                <div class="mt-4 grid gap-3 md:grid-cols-2">
                    <div v-for="(amount, type) in report.cash_breakdown" :key="type" class="rounded-2xl border border-white/10 bg-slate-950/50 p-4">
                        <p class="text-xs uppercase tracking-[0.24em] text-slate-400">{{ type }}</p>
                        <p class="mt-3 text-2xl font-semibold text-cyan-100">Rp {{ amount.toLocaleString('id-ID') }}</p>
                    </div>
                </div>
            </section>
        </div>

        <div class="mt-4 grid gap-4 xl:grid-cols-2">
            <section class="panel">
                <p class="metric-label">Shift</p>
                <div class="mt-4 overflow-x-auto">
                    <table class="table-shell">
                        <thead><tr><th>Cashier</th><th>Status</th><th>Open</th><th>Variance</th></tr></thead>
                        <tbody>
                            <tr v-for="shift in report.shifts" :key="shift.uuid" class="border-t border-white/5">
                                <td>{{ shift.cashier }}</td>
                                <td>{{ shift.status }}</td>
                                <td>{{ shift.opened_at }}</td>
                                <td>{{ shift.variance ?? '-' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="panel">
                <p class="metric-label">Transaksi Terbaru</p>
                <div class="mt-4 overflow-x-auto">
                    <table class="table-shell">
                        <thead><tr><th>Receipt</th><th>Kasir</th><th>Status</th><th>Total</th></tr></thead>
                        <tbody>
                            <tr v-for="sale in report.recent_sales" :key="sale.uuid" class="border-t border-white/5">
                                <td class="font-semibold text-white">{{ sale.receipt_number }}</td>
                                <td>{{ sale.cashier }}</td>
                                <td>{{ sale.status }}</td>
                                <td>Rp {{ sale.grand_total.toLocaleString('id-ID') }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
