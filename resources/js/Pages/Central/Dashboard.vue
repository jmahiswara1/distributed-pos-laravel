<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';

defineProps<{
    overview: {
        summary: Record<string, number>;
        payment_breakdown: Array<{ method: string; amount: number; transactions: number }>;
        branch_breakdown: Array<{ branch: string; sales_count: number; net_sales: number; discount_total: number }>;
        cashier_breakdown: Array<{ cashier: string; sales_count: number; net_sales: number }>;
        daily_trend: Array<{ date: string; sales_count: number; net_sales: number }>;
        sync_status: Array<{ branch: string; code: string; last_synced_at?: string | null; pending: number; failed: number }>;
    };
}>();
</script>

<template>
    <Head title="Dashboard Pusat" />

    <AuthenticatedLayout>
        <template #header>
            <div>
                <h1 class="text-3xl font-semibold text-white">Dashboard Pusat</h1>
                <p class="mt-2 text-sm text-slate-400">Pantau performa cabang, kasir, dan status sinkronisasi dari satu layar.</p>
            </div>
        </template>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div class="metric-card">
                <p class="metric-label">Cabang Aktif</p>
                <p class="metric-value">{{ overview.summary.branches }}</p>
            </div>
            <div class="metric-card">
                <p class="metric-label">Total Penjualan</p>
                <p class="metric-value">Rp {{ overview.summary.net_sales.toLocaleString('id-ID') }}</p>
            </div>
            <div class="metric-card">
                <p class="metric-label">Diskon</p>
                <p class="metric-value">Rp {{ overview.summary.discount_total.toLocaleString('id-ID') }}</p>
            </div>
            <div class="metric-card">
                <p class="metric-label">Void</p>
                <p class="metric-value">Rp {{ overview.summary.void_total.toLocaleString('id-ID') }}</p>
            </div>
        </div>

        <div class="mt-4 grid gap-4 xl:grid-cols-[1.4fr,1fr]">
            <section class="panel">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="metric-label">Kinerja Cabang</p>
                        <h2 class="mt-2 text-xl font-semibold text-white">Net sales per cabang</h2>
                    </div>
                    <span class="badge-soft">Konsolidasi</span>
                </div>

                <div class="mt-5 overflow-x-auto">
                    <table class="table-shell">
                        <thead>
                            <tr>
                                <th>Cabang</th>
                                <th>Transaksi</th>
                                <th>Net Sales</th>
                                <th>Diskon</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="branch in overview.branch_breakdown" :key="branch.branch" class="border-t border-white/5">
                                <td class="font-semibold text-white">{{ branch.branch }}</td>
                                <td>{{ branch.sales_count }}</td>
                                <td>Rp {{ branch.net_sales.toLocaleString('id-ID') }}</td>
                                <td>Rp {{ branch.discount_total.toLocaleString('id-ID') }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="panel">
                <p class="metric-label">Metode Bayar</p>
                <div class="mt-4 space-y-3">
                    <div v-for="item in overview.payment_breakdown" :key="item.method" class="rounded-2xl border border-white/10 bg-slate-950/40 p-4">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-semibold uppercase tracking-[0.2em] text-white">{{ item.method }}</span>
                            <span class="text-sm text-slate-400">{{ item.transactions }} trx</span>
                        </div>
                        <p class="mt-3 text-2xl font-semibold text-cyan-100">Rp {{ item.amount.toLocaleString('id-ID') }}</p>
                    </div>
                </div>
            </section>
        </div>

        <div class="mt-4 grid gap-4 xl:grid-cols-2">
            <section class="panel">
                <p class="metric-label">Kasir Teratas</p>
                <div class="mt-4 space-y-3">
                    <div v-for="cashier in overview.cashier_breakdown" :key="cashier.cashier" class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-semibold text-white">{{ cashier.cashier }}</p>
                                <p class="text-xs text-slate-400">{{ cashier.sales_count }} transaksi</p>
                            </div>
                            <p class="text-sm font-semibold text-amber-100">Rp {{ cashier.net_sales.toLocaleString('id-ID') }}</p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="panel">
                <p class="metric-label">Status Sinkronisasi</p>
                <div class="mt-4 space-y-3">
                    <div v-for="item in overview.sync_status" :key="item.code" class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-semibold text-white">{{ item.branch }}</p>
                                <p class="text-xs text-slate-400">Last sync: {{ item.last_synced_at ?? 'Belum pernah' }}</p>
                            </div>
                            <div class="text-right">
                                <p class="text-xs text-rose-200">Failed {{ item.failed }}</p>
                                <p class="text-xs text-cyan-100">Pending {{ item.pending }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <section class="panel mt-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="metric-label">Tren Harian</p>
                    <h2 class="mt-2 text-xl font-semibold text-white">Volume transaksi harian</h2>
                </div>
                <span class="badge-soft">{{ overview.daily_trend.length }} hari</span>
            </div>

            <div class="mt-5 grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                <div v-for="day in overview.daily_trend" :key="day.date" class="rounded-2xl border border-white/10 bg-slate-950/50 p-4">
                    <p class="font-mono text-xs uppercase tracking-[0.24em] text-slate-400">{{ day.date }}</p>
                    <p class="mt-3 text-2xl font-semibold text-white">Rp {{ day.net_sales.toLocaleString('id-ID') }}</p>
                    <p class="mt-1 text-sm text-slate-400">{{ day.sales_count }} transaksi</p>
                </div>
            </div>
        </section>
    </AuthenticatedLayout>
</template>
