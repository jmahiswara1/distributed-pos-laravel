<script setup lang="ts">
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Product = { id: number; uuid: string; sku: string; name: string; unit: string; barcode?: string | null; price: number; stock?: number | null };
type CartItem = Product & { quantity: number; discount_amount: number; note: string };

const props = defineProps<{
    branch: { uuid: string; code: string; name: string };
    terminal?: { uuid: string; code: string; name: string } | null;
    activeShift?: { uuid: string; status: string; opened_at: string; opening_cash: number; terminal?: string | null } | null;
    featuredProducts: Product[];
}>();

const products = ref<Product[]>(props.featuredProducts);
const cart = ref<CartItem[]>([]);
const search = ref('');
const openingCash = ref(0);
const closingCash = ref(0);
const cashNote = ref('');
const cashAmount = ref(0);
const cashType = ref<'cash_in' | 'cash_out'>('cash_in');
const loading = ref(false);
const saleMessage = ref('');
const lastReceiptUrl = ref<string | null>(null);
const payments = ref([{ method: 'cash', amount: 0, reference: '' }]);

const cartSubtotal = computed(() => cart.value.reduce((total, item) => total + item.price * item.quantity, 0));
const cartDiscount = computed(() => cart.value.reduce((total, item) => total + item.discount_amount, 0));
const cartGrandTotal = computed(() => cartSubtotal.value - cartDiscount.value);

async function searchCatalog() {
    const response = await axios.get(route('branch.pos.catalog'), { params: { q: search.value } });
    products.value = response.data.data;
}

function addToCart(product: Product) {
    const existing = cart.value.find((item) => item.id === product.id);
    if (existing) {
        existing.quantity += 1;
        return;
    }

    cart.value.push({ ...product, quantity: 1, discount_amount: 0, note: '' });
}

function removeFromCart(productId: number) {
    cart.value = cart.value.filter((item) => item.id !== productId);
}

function addPaymentLine() {
    payments.value.push({ method: 'cash', amount: 0, reference: '' });
}

async function openShift() {
    loading.value = true;
    try {
        await axios.post(route('branch.shifts.store'), { opening_cash: openingCash.value });
        window.location.reload();
    } finally {
        loading.value = false;
    }
}

async function closeShift() {
    loading.value = true;
    try {
        await axios.post(route('branch.shifts.close'), { closing_cash_actual: closingCash.value, drop_note: cashNote.value });
        window.location.reload();
    } finally {
        loading.value = false;
    }
}

async function recordCashMovement() {
    loading.value = true;
    try {
        await axios.post(route('branch.cash-movements.store'), {
            type: cashType.value,
            amount: cashAmount.value,
            note: cashNote.value,
        });
        cashAmount.value = 0;
        cashNote.value = '';
        saleMessage.value = 'Pergerakan kas berhasil dicatat.';
    } finally {
        loading.value = false;
    }
}

async function checkout() {
    loading.value = true;
    saleMessage.value = '';
    try {
        const response = await axios.post(route('branch.sales.store'), {
            items: cart.value.map((item) => ({
                product_id: item.id,
                quantity: item.quantity,
                unit_price: item.price,
                discount_amount: item.discount_amount,
                note: item.note,
            })),
            payments: payments.value,
        });

        saleMessage.value = response.data.message;
        lastReceiptUrl.value = response.data.data.receipt_url;
        cart.value = [];
        payments.value = [{ method: 'cash', amount: 0, reference: '' }];
        window.open(response.data.data.receipt_url, '_blank');
    } finally {
        loading.value = false;
    }
}

async function runSync() {
    loading.value = true;
    try {
        const response = await axios.post(route('branch.sync.run'));
        saleMessage.value = `Sync selesai. Push: ${response.data.data.push.sent}, Pull: ${response.data.data.pull.pulled}`;
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <Head title="POS Kasir" />

    <AuthenticatedLayout>
        <template #header>
            <div>
                <h1 class="text-3xl font-semibold text-white">Kasir POS</h1>
                <p class="mt-2 text-sm text-slate-400">{{ branch.name }} · {{ terminal?.name ?? 'Terminal utama' }}</p>
            </div>
        </template>

        <div class="grid gap-4 xl:grid-cols-[1.15fr,0.85fr]">
            <section class="panel">
                <div class="flex flex-col gap-3 md:flex-row">
                    <input v-model="search" class="input-shell !mt-0 flex-1" placeholder="Scan barcode atau cari nama produk / SKU" @keyup.enter="searchCatalog" />
                    <button class="action-primary" @click="searchCatalog">Cari Produk</button>
                    <button class="action-secondary" @click="runSync">Sync</button>
                </div>

                <div class="mt-5 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                    <button
                        v-for="product in products"
                        :key="product.uuid"
                        type="button"
                        class="rounded-[24px] border border-white/10 bg-white/5 p-4 text-left transition hover:bg-white/10"
                        @click="addToCart(product)"
                    >
                        <p class="font-mono text-xs uppercase tracking-[0.24em] text-cyan-100/70">{{ product.sku }}</p>
                        <h2 class="mt-2 text-lg font-semibold text-white">{{ product.name }}</h2>
                        <p class="mt-1 text-sm text-slate-400">{{ product.barcode }}</p>
                        <div class="mt-4 flex items-center justify-between">
                            <span class="text-sm text-slate-400">{{ product.unit }}</span>
                            <span class="text-sm font-semibold text-amber-100">Rp {{ product.price.toLocaleString('id-ID') }}</span>
                        </div>
                    </button>
                </div>
            </section>

            <section class="panel space-y-4">
                <div class="rounded-[24px] border border-white/10 bg-slate-950/50 p-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="metric-label">Shift</p>
                            <p class="mt-2 text-lg font-semibold text-white">{{ activeShift ? 'Aktif' : 'Belum dibuka' }}</p>
                        </div>
                        <span class="badge-soft">{{ terminal?.code ?? 'T1' }}</span>
                    </div>

                    <div v-if="!activeShift" class="mt-4 flex gap-3">
                        <input v-model="openingCash" type="number" class="input-shell !mt-0" placeholder="Saldo awal" />
                        <button class="action-primary" :disabled="loading" @click="openShift">Buka Shift</button>
                    </div>

                    <div v-else class="mt-4 grid gap-3 md:grid-cols-2">
                        <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                            <p class="text-xs uppercase tracking-[0.24em] text-slate-500">Opened at</p>
                            <p class="mt-2 text-sm text-white">{{ activeShift.opened_at }}</p>
                        </div>
                        <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                            <p class="text-xs uppercase tracking-[0.24em] text-slate-500">Saldo awal</p>
                            <p class="mt-2 text-sm text-white">Rp {{ activeShift.opening_cash.toLocaleString('id-ID') }}</p>
                        </div>
                        <input v-model="closingCash" type="number" class="input-shell md:col-span-2" placeholder="Saldo aktual saat tutup kas" />
                        <button class="action-secondary md:col-span-2" :disabled="loading" @click="closeShift">Tutup Shift</button>
                    </div>
                </div>

                <div class="rounded-[24px] border border-white/10 bg-white/5 p-4">
                    <div class="flex items-center justify-between">
                        <p class="metric-label">Keranjang</p>
                        <span class="badge-soft">{{ cart.length }} item</span>
                    </div>

                    <div class="mt-4 space-y-3">
                        <div v-for="item in cart" :key="item.uuid" class="rounded-2xl border border-white/10 bg-slate-950/50 p-4">
                            <div class="flex items-start justify-between gap-4">
                                <div>
                                    <p class="font-semibold text-white">{{ item.name }}</p>
                                    <p class="text-xs text-slate-400">{{ item.sku }}</p>
                                </div>
                                <button class="text-xs uppercase tracking-[0.24em] text-rose-200" @click="removeFromCart(item.id)">Hapus</button>
                            </div>
                            <div class="mt-3 grid gap-3 md:grid-cols-3">
                                <input v-model="item.quantity" type="number" min="1" class="input-shell" placeholder="Qty" />
                                <input v-model="item.discount_amount" type="number" min="0" class="input-shell" placeholder="Diskon" />
                                <input v-model="item.note" class="input-shell" placeholder="Catatan" />
                            </div>
                        </div>
                    </div>

                    <div class="mt-5 grid gap-3 rounded-2xl border border-white/10 bg-slate-950/40 p-4">
                        <div class="flex items-center justify-between text-sm text-slate-300">
                            <span>Subtotal</span>
                            <span>Rp {{ cartSubtotal.toLocaleString('id-ID') }}</span>
                        </div>
                        <div class="flex items-center justify-between text-sm text-slate-300">
                            <span>Diskon</span>
                            <span>Rp {{ cartDiscount.toLocaleString('id-ID') }}</span>
                        </div>
                        <div class="flex items-center justify-between text-lg font-semibold text-white">
                            <span>Grand Total</span>
                            <span>Rp {{ cartGrandTotal.toLocaleString('id-ID') }}</span>
                        </div>
                    </div>

                    <div class="mt-5 space-y-3">
                        <div v-for="(payment, index) in payments" :key="index" class="grid gap-3 md:grid-cols-3">
                            <select v-model="payment.method" class="input-shell">
                                <option value="cash">Cash</option>
                                <option value="card">Card / Debit</option>
                                <option value="transfer">Transfer</option>
                                <option value="qris">QRIS / E-Wallet</option>
                            </select>
                            <input v-model="payment.amount" type="number" min="0" class="input-shell" placeholder="Jumlah bayar" />
                            <input v-model="payment.reference" class="input-shell" placeholder="Referensi" />
                        </div>
                        <div class="flex gap-3">
                            <button class="action-secondary" @click="addPaymentLine">Tambah Metode</button>
                            <button class="action-primary" :disabled="loading || !activeShift || cart.length === 0" @click="checkout">Simpan Transaksi</button>
                        </div>
                    </div>
                </div>

                <div class="rounded-[24px] border border-white/10 bg-white/5 p-4">
                    <p class="metric-label">Cash In / Out</p>
                    <div class="mt-4 grid gap-3 md:grid-cols-2">
                        <select v-model="cashType" class="input-shell">
                            <option value="cash_in">Cash In</option>
                            <option value="cash_out">Cash Out</option>
                        </select>
                        <input v-model="cashAmount" type="number" min="0" class="input-shell" placeholder="Nominal" />
                        <input v-model="cashNote" class="input-shell md:col-span-2" placeholder="Catatan kas" />
                        <button class="action-secondary md:col-span-2" :disabled="loading || !activeShift" @click="recordCashMovement">Catat Pergerakan Kas</button>
                    </div>
                </div>

                <div v-if="saleMessage" class="rounded-[24px] border border-emerald-300/20 bg-emerald-300/10 p-4 text-sm text-emerald-100">
                    <p>{{ saleMessage }}</p>
                    <a v-if="lastReceiptUrl" :href="lastReceiptUrl" target="_blank" class="mt-2 inline-block font-semibold underline">Buka receipt terakhir</a>
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
