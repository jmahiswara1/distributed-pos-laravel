<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';

defineProps<{
    report: {
        summary: Record<string, number>;
        payment_breakdown: Array<{ method: string; amount: number; transactions: number }>;
        branch_breakdown: Array<{ branch: string; sales_count: number; net_sales: number; discount_total: number }>;
        cashier_breakdown: Array<{ cashier: string; sales_count: number; net_sales: number }>;
        sync_status: Array<{ branch: string; code: string; last_synced_at?: string | null; pending: number; failed: number }>;
    };
}>();
</script>

<template>
    <Head title="Laporan Pusat" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h1 class="text-3xl font-semibold text-white">Laporan Pusat</h1>
                    <p class="mt-2 text-sm text-slate-400">Ekspor ringkasan konsolidasi penjualan, metode bayar, dan status sinkronisasi.</p>
                </div>
                <div class="flex gap-3">
                    <a :href="route('central.reports.export', 'excel')" class="action-secondary">Export Excel</a>
                    <a :href="route('central.reports.export', 'pdf')" target="_blank" class="action-primary">Export PDF</a>
                </div>
            </div>
        </template>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div class="metric-card"><p class="metric-label">Cabang</p><p class="metric-value">{{ report.summary.branches }}</p></div>
            <div class="metric-card"><p class="metric-label">Net Sales</p><p class="metric-value">Rp {{ report.summary.net_sales.toLocaleString('id-ID') }}</p></div>
            <div class="metric-card"><p class="metric-label">Diskon</p><p class="metric-value">Rp {{ report.summary.discount_total.toLocaleString('id-ID') }}</p></div>
            <div class="metric-card"><p class="metric-label">Void</p><p class="metric-value">Rp {{ report.summary.void_total.toLocaleString('id-ID') }}</p></div>
        </div>

        <div class="mt-4 grid gap-4 xl:grid-cols-2">
            <section class="panel">
                <p class="metric-label">Cabang</p>
                <div class="mt-4 overflow-x-auto">
                    <table class="table-shell">
                        <thead><tr><th>Cabang</th><th>Trx</th><th>Net Sales</th><th>Diskon</th></tr></thead>
                        <tbody>
                            <tr v-for="item in report.branch_breakdown" :key="item.branch" class="border-t border-white/5">
                                <td class="font-semibold text-white">{{ item.branch }}</td>
                                <td>{{ item.sales_count }}</td>
                                <td>Rp {{ item.net_sales.toLocaleString('id-ID') }}</td>
                                <td>Rp {{ item.discount_total.toLocaleString('id-ID') }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="panel">
                <p class="metric-label">Cashier</p>
                <div class="mt-4 overflow-x-auto">
                    <table class="table-shell">
                        <thead><tr><th>Cashier</th><th>Trx</th><th>Net Sales</th></tr></thead>
                        <tbody>
                            <tr v-for="item in report.cashier_breakdown" :key="item.cashier" class="border-t border-white/5">
                                <td class="font-semibold text-white">{{ item.cashier }}</td>
                                <td>{{ item.sales_count }}</td>
                                <td>Rp {{ item.net_sales.toLocaleString('id-ID') }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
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
                <p class="metric-label">Sync Status</p>
                <div class="mt-4 space-y-3">
                    <div v-for="item in report.sync_status" :key="item.code" class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="font-semibold text-white">{{ item.branch }}</p>
                                <p class="text-xs text-slate-400">{{ item.last_synced_at ?? 'Belum pernah sync' }}</p>
                            </div>
                            <div class="text-right text-xs">
                                <p class="text-cyan-100">Pending: {{ item.pending }}</p>
                                <p class="text-rose-200">Failed: {{ item.failed }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
