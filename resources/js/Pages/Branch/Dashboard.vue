<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

defineProps<{
    branch: { uuid: string; code: string; name: string; location?: string | null };
    syncStatus: { pending: number; failed: number; sent: number; last_synced_at?: string | null };
    activeShift?: { uuid: string; status: string; opened_at: string; opening_cash: number; terminal?: string | null } | null;
    overview: {
        summary: Record<string, number>;
        payment_breakdown: Array<{ method: string; amount: number; transactions: number }>;
        cash_breakdown: Record<string, number>;
        recent_sales: Array<{ uuid: string; receipt_number: string; cashier?: string | null; status: string; sold_at: string; grand_total: number }>;
        shifts: Array<{ uuid: string; cashier?: string | null; status: string; opened_at: string; closed_at?: string | null; opening_cash: number; closing_cash_expected?: number | null; closing_cash_actual?: number | null; variance?: number | null }>;
    };
}>();
</script>

<template>
    <Head title="Dashboard Cabang" />

    <AuthenticatedLayout>
        <template #header>
            <div>
                <h1 class="text-3xl font-semibold text-white">{{ branch.name }}</h1>
                <p class="mt-2 text-sm text-slate-400">Pantau transaksi harian, shift aktif, dan antrian sinkronisasi untuk cabang ini.</p>
            </div>
        </template>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div class="metric-card">
                <p class="metric-label">Net Sales</p>
                <p class="metric-value">Rp {{ overview.summary.net_sales.toLocaleString('id-ID') }}</p>
            </div>
            <div class="metric-card">
                <p class="metric-label">Diskon</p>
                <p class="metric-value">Rp {{ overview.summary.discount_total.toLocaleString('id-ID') }}</p>
            </div>
            <div class="metric-card">
                <p class="metric-label">Void</p>
                <p class="metric-value">{{ overview.summary.void_count }}</p>
            </div>
            <div class="metric-card">
                <p class="metric-label">Pending Sync</p>
                <p class="metric-value">{{ syncStatus.pending }}</p>
            </div>
        </div>

        <div class="mt-4 grid gap-4 xl:grid-cols-[1.1fr,0.9fr]">
            <section class="panel">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="metric-label">Shift Aktif</p>
                        <h2 class="mt-2 text-xl font-semibold text-white">{{ activeShift ? 'Shift sedang berjalan' : 'Belum ada shift aktif' }}</h2>
                    </div>
                    <Link :href="route('branch.pos')" class="action-primary">Buka Halaman POS</Link>
                </div>

                <div v-if="activeShift" class="mt-5 rounded-[24px] border border-emerald-300/20 bg-emerald-300/10 p-5">
                    <p class="text-sm font-semibold text-emerald-50">Terminal {{ activeShift.terminal ?? 'Utama' }}</p>
                    <p class="mt-2 text-2xl font-semibold text-white">Rp {{ activeShift.opening_cash.toLocaleString('id-ID') }}</p>
                    <p class="mt-2 text-sm text-emerald-100/80">Dibuka pada {{ activeShift.opened_at }}</p>
                </div>
                <div v-else class="mt-5 rounded-[24px] border border-dashed border-white/10 bg-slate-950/40 p-5 text-sm text-slate-400">
                    Shift belum dibuka. Buka shift dari halaman POS agar transaksi bisa dimulai.
                </div>

                <div class="mt-6 overflow-x-auto">
                    <table class="table-shell">
                        <thead>
                            <tr>
                                <th>Cashier</th>
                                <th>Status</th>
                                <th>Open</th>
                                <th>Variance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="shift in overview.shifts" :key="shift.uuid" class="border-t border-white/5">
                                <td class="font-semibold text-white">{{ shift.cashier }}</td>
                                <td>{{ shift.status }}</td>
                                <td>{{ shift.opened_at }}</td>
                                <td>{{ shift.variance ?? '-' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="panel">
                <p class="metric-label">Metode Pembayaran</p>
                <div class="mt-4 space-y-3">
                    <div v-for="item in overview.payment_breakdown" :key="item.method" class="rounded-2xl border border-white/10 bg-white/5 p-4">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-semibold uppercase tracking-[0.24em] text-white">{{ item.method }}</span>
                            <span class="text-xs text-slate-400">{{ item.transactions }} trx</span>
                        </div>
                        <p class="mt-3 text-2xl font-semibold text-cyan-100">Rp {{ item.amount.toLocaleString('id-ID') }}</p>
                    </div>
                </div>

                <div class="mt-5 rounded-2xl border border-white/10 bg-slate-950/50 p-4">
                    <p class="metric-label">Status Sinkronisasi</p>
                    <div class="mt-3 grid gap-3 sm:grid-cols-3">
                        <div>
                            <p class="text-xs uppercase tracking-[0.24em] text-slate-500">Pending</p>
                            <p class="mt-2 text-xl font-semibold text-white">{{ syncStatus.pending }}</p>
                        </div>
                        <div>
                            <p class="text-xs uppercase tracking-[0.24em] text-slate-500">Failed</p>
                            <p class="mt-2 text-xl font-semibold text-white">{{ syncStatus.failed }}</p>
                        </div>
                        <div>
                            <p class="text-xs uppercase tracking-[0.24em] text-slate-500">Sent</p>
                            <p class="mt-2 text-xl font-semibold text-white">{{ syncStatus.sent }}</p>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <section class="panel mt-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="metric-label">Transaksi Terbaru</p>
                    <h2 class="mt-2 text-xl font-semibold text-white">Monitor struk dan nilai penjualan</h2>
                </div>
                <span class="badge-soft">{{ branch.code }}</span>
            </div>

            <div class="mt-5 overflow-x-auto">
                <table class="table-shell">
                    <thead>
                        <tr>
                            <th>Receipt</th>
                            <th>Kasir</th>
                            <th>Status</th>
                            <th>Waktu</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="sale in overview.recent_sales" :key="sale.uuid" class="border-t border-white/5">
                            <td class="font-semibold text-white">{{ sale.receipt_number }}</td>
                            <td>{{ sale.cashier }}</td>
                            <td>{{ sale.status }}</td>
                            <td>{{ sale.sold_at }}</td>
                            <td>Rp {{ sale.grand_total.toLocaleString('id-ID') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </AuthenticatedLayout>
</template>
