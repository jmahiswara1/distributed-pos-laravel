<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

type BranchRow = { id: number; uuid: string; code: string; name: string; location?: string | null; central_api_url?: string | null; sync_token?: string | null; is_active: boolean; terminals: Array<{ uuid: string; code: string; name: string }> };
type CategoryRow = { id: number; uuid: string; branch_id?: number | null; code: string; name: string; description?: string | null; is_active: boolean };
type ProductRow = { id: number; uuid: string; branch_id?: number | null; branch_name?: string | null; category_id?: number | null; category_name?: string | null; sku: string; name: string; description?: string | null; unit: string; cost_price: number; base_price: number; status: string; track_stock: boolean; barcodes: string[] };
type UserRow = { id: number; uuid: string; name: string; email: string; role: string; branch_id?: number | null; branch_name?: string | null; is_active: boolean };

const props = defineProps<{
    branches: BranchRow[];
    categories: CategoryRow[];
    products: ProductRow[];
    users: UserRow[];
    roleOptions: Array<{ value: string; label: string }>;
}>();

const editingBranch = ref<BranchRow | null>(null);
const editingCategory = ref<CategoryRow | null>(null);
const editingProduct = ref<ProductRow | null>(null);
const editingUser = ref<UserRow | null>(null);

const branchForm = useForm({
    code: '',
    name: '',
    location: '',
    central_api_url: '',
    sync_token: '',
    is_active: true,
});

const categoryForm = useForm({
    branch_id: '',
    code: '',
    name: '',
    description: '',
    is_active: true,
});

const productForm = useForm({
    branch_id: '',
    category_id: '',
    sku: '',
    name: '',
    description: '',
    unit: 'pcs',
    cost_price: 0,
    base_price: 0,
    barcode_values: '',
    status: 'active',
    track_stock: true,
});

const userForm = useForm({
    branch_id: '',
    name: '',
    email: '',
    password: '',
    role: 'kasir',
    is_active: true,
});

function editBranch(branch: BranchRow) {
    editingBranch.value = branch;
    branchForm.code = branch.code;
    branchForm.name = branch.name;
    branchForm.location = branch.location ?? '';
    branchForm.central_api_url = branch.central_api_url ?? '';
    branchForm.sync_token = branch.sync_token ?? '';
    branchForm.is_active = branch.is_active;
}

function editCategory(category: CategoryRow) {
    editingCategory.value = category;
    categoryForm.branch_id = category.branch_id ? String(category.branch_id) : '';
    categoryForm.code = category.code;
    categoryForm.name = category.name;
    categoryForm.description = category.description ?? '';
    categoryForm.is_active = category.is_active;
}

function editProduct(product: ProductRow) {
    editingProduct.value = product;
    productForm.branch_id = product.branch_id ? String(product.branch_id) : '';
    productForm.category_id = product.category_id ? String(product.category_id) : '';
    productForm.sku = product.sku;
    productForm.name = product.name;
    productForm.description = product.description ?? '';
    productForm.unit = product.unit;
    productForm.cost_price = product.cost_price;
    productForm.base_price = product.base_price;
    productForm.barcode_values = product.barcodes.join(', ');
    productForm.status = product.status;
    productForm.track_stock = product.track_stock;
}

function editUser(user: UserRow) {
    editingUser.value = user;
    userForm.branch_id = user.branch_id ? String(user.branch_id) : '';
    userForm.name = user.name;
    userForm.email = user.email;
    userForm.password = '';
    userForm.role = user.role;
    userForm.is_active = user.is_active;
}

function submitBranch() {
    if (editingBranch.value) {
        branchForm.put(route('central.branches.update', editingBranch.value.id));
        return;
    }

    branchForm.post(route('central.branches.store'));
}

function submitCategory() {
    if (editingCategory.value) {
        categoryForm.put(route('central.categories.update', editingCategory.value.id));
        return;
    }

    categoryForm.post(route('central.categories.store'));
}

function submitProduct() {
    if (editingProduct.value) {
        productForm.put(route('central.products.update', editingProduct.value.id));
        return;
    }

    productForm.post(route('central.products.store'));
}

function submitUser() {
    if (editingUser.value) {
        userForm.put(route('central.users.update', editingUser.value.id));
        return;
    }

    userForm.post(route('central.users.store'));
}
</script>

<template>
    <Head title="Master Data" />

    <AuthenticatedLayout>
        <template #header>
            <div>
                <h1 class="text-3xl font-semibold text-white">Master Data Pusat</h1>
                <p class="mt-2 text-sm text-slate-400">Kelola cabang, produk, kategori, dan user yang akan disinkronkan ke seluruh cabang.</p>
            </div>
        </template>

        <div class="grid gap-4 xl:grid-cols-2">
            <section class="panel">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="metric-label">Cabang</p>
                        <h2 class="mt-2 text-xl font-semibold text-white">{{ editingBranch ? 'Edit cabang' : 'Tambah cabang' }}</h2>
                    </div>
                    <button class="action-secondary" @click="editingBranch = null">Reset</button>
                </div>
                <div class="mt-5 grid gap-3 md:grid-cols-2">
                    <input v-model="branchForm.code" class="input-shell" placeholder="Kode cabang" />
                    <input v-model="branchForm.name" class="input-shell" placeholder="Nama cabang" />
                    <input v-model="branchForm.location" class="input-shell md:col-span-2" placeholder="Lokasi" />
                    <input v-model="branchForm.central_api_url" class="input-shell md:col-span-2" placeholder="Central API URL" />
                    <input v-model="branchForm.sync_token" class="input-shell md:col-span-2" placeholder="Sync token (opsional saat edit)" />
                    <label class="flex items-center gap-3 rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-200">
                        <input v-model="branchForm.is_active" type="checkbox" />
                        Cabang aktif
                    </label>
                    <button class="action-primary" @click="submitBranch">Simpan cabang</button>
                </div>
                <div class="mt-5 overflow-x-auto">
                    <table class="table-shell">
                        <thead><tr><th>Kode</th><th>Nama</th><th>Terminal</th><th></th></tr></thead>
                        <tbody>
                            <tr v-for="branch in branches" :key="branch.uuid" class="border-t border-white/5">
                                <td>{{ branch.code }}</td>
                                <td>
                                    <p class="font-semibold text-white">{{ branch.name }}</p>
                                    <p class="text-xs text-slate-400">{{ branch.location }}</p>
                                </td>
                                <td>{{ branch.terminals.map((item) => item.name).join(', ') }}</td>
                                <td><button class="action-secondary !px-3 !py-2" @click="editBranch(branch)">Edit</button></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="panel">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="metric-label">Kategori</p>
                        <h2 class="mt-2 text-xl font-semibold text-white">{{ editingCategory ? 'Edit kategori' : 'Tambah kategori' }}</h2>
                    </div>
                    <button class="action-secondary" @click="editingCategory = null">Reset</button>
                </div>
                <div class="mt-5 grid gap-3 md:grid-cols-2">
                    <select v-model="categoryForm.branch_id" class="input-shell">
                        <option value="">Global</option>
                        <option v-for="branch in branches" :key="branch.uuid" :value="String(branch.id)">{{ branch.name }}</option>
                    </select>
                    <input v-model="categoryForm.code" class="input-shell" placeholder="Kode kategori" />
                    <input v-model="categoryForm.name" class="input-shell md:col-span-2" placeholder="Nama kategori" />
                    <textarea v-model="categoryForm.description" class="input-shell md:col-span-2" rows="3" placeholder="Deskripsi"></textarea>
                    <label class="flex items-center gap-3 rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-200">
                        <input v-model="categoryForm.is_active" type="checkbox" />
                        Aktif
                    </label>
                    <button class="action-primary" @click="submitCategory">Simpan kategori</button>
                </div>
                <div class="mt-5 overflow-x-auto">
                    <table class="table-shell">
                        <thead><tr><th>Kode</th><th>Nama</th><th>Scope</th><th></th></tr></thead>
                        <tbody>
                            <tr v-for="category in categories" :key="category.uuid" class="border-t border-white/5">
                                <td>{{ category.code }}</td>
                                <td class="font-semibold text-white">{{ category.name }}</td>
                                <td>{{ category.branch_id ? 'Cabang' : 'Global' }}</td>
                                <td><button class="action-secondary !px-3 !py-2" @click="editCategory(category)">Edit</button></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <div class="mt-4 grid gap-4 xl:grid-cols-2">
            <section class="panel">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="metric-label">Produk</p>
                        <h2 class="mt-2 text-xl font-semibold text-white">{{ editingProduct ? 'Edit produk' : 'Tambah produk' }}</h2>
                    </div>
                    <button class="action-secondary" @click="editingProduct = null">Reset</button>
                </div>
                <div class="mt-5 grid gap-3 md:grid-cols-2">
                    <select v-model="productForm.branch_id" class="input-shell">
                        <option value="">Global</option>
                        <option v-for="branch in branches" :key="branch.uuid" :value="String(branch.id)">{{ branch.name }}</option>
                    </select>
                    <select v-model="productForm.category_id" class="input-shell">
                        <option value="">Pilih kategori</option>
                        <option v-for="category in categories" :key="category.uuid" :value="String(category.id)">{{ category.name }}</option>
                    </select>
                    <input v-model="productForm.sku" class="input-shell" placeholder="SKU" />
                    <input v-model="productForm.name" class="input-shell" placeholder="Nama produk" />
                    <input v-model="productForm.unit" class="input-shell" placeholder="Unit" />
                    <input v-model="productForm.status" class="input-shell" placeholder="Status" />
                    <input v-model="productForm.cost_price" type="number" class="input-shell" placeholder="Cost price" />
                    <input v-model="productForm.base_price" type="number" class="input-shell" placeholder="Selling price" />
                    <input v-model="productForm.barcode_values" class="input-shell md:col-span-2" placeholder="Barcode, pisahkan dengan koma" />
                    <textarea v-model="productForm.description" class="input-shell md:col-span-2" rows="3" placeholder="Deskripsi produk"></textarea>
                    <label class="flex items-center gap-3 rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-200">
                        <input v-model="productForm.track_stock" type="checkbox" />
                        Track stok
                    </label>
                    <button class="action-primary" @click="submitProduct">Simpan produk</button>
                </div>
                <div class="mt-5 overflow-x-auto">
                    <table class="table-shell">
                        <thead><tr><th>SKU</th><th>Produk</th><th>Harga</th><th></th></tr></thead>
                        <tbody>
                            <tr v-for="product in products" :key="product.uuid" class="border-t border-white/5">
                                <td>{{ product.sku }}</td>
                                <td>
                                    <p class="font-semibold text-white">{{ product.name }}</p>
                                    <p class="text-xs text-slate-400">{{ product.barcodes.join(', ') }}</p>
                                </td>
                                <td>Rp {{ product.base_price.toLocaleString('id-ID') }}</td>
                                <td><button class="action-secondary !px-3 !py-2" @click="editProduct(product)">Edit</button></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="panel">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="metric-label">User</p>
                        <h2 class="mt-2 text-xl font-semibold text-white">{{ editingUser ? 'Edit user' : 'Tambah user' }}</h2>
                    </div>
                    <button class="action-secondary" @click="editingUser = null">Reset</button>
                </div>
                <div class="mt-5 grid gap-3 md:grid-cols-2">
                    <select v-model="userForm.branch_id" class="input-shell">
                        <option value="">Pusat / semua cabang</option>
                        <option v-for="branch in branches" :key="branch.uuid" :value="String(branch.id)">{{ branch.name }}</option>
                    </select>
                    <select v-model="userForm.role" class="input-shell">
                        <option v-for="role in roleOptions" :key="role.value" :value="role.value">{{ role.label }}</option>
                    </select>
                    <input v-model="userForm.name" class="input-shell" placeholder="Nama user" />
                    <input v-model="userForm.email" class="input-shell" placeholder="Email" />
                    <input v-model="userForm.password" type="password" class="input-shell md:col-span-2" placeholder="Password" />
                    <label class="flex items-center gap-3 rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-200">
                        <input v-model="userForm.is_active" type="checkbox" />
                        User aktif
                    </label>
                    <button class="action-primary" @click="submitUser">Simpan user</button>
                </div>
                <div class="mt-5 overflow-x-auto">
                    <table class="table-shell">
                        <thead><tr><th>Nama</th><th>Role</th><th>Cabang</th><th></th></tr></thead>
                        <tbody>
                            <tr v-for="user in users" :key="user.uuid" class="border-t border-white/5">
                                <td>
                                    <p class="font-semibold text-white">{{ user.name }}</p>
                                    <p class="text-xs text-slate-400">{{ user.email }}</p>
                                </td>
                                <td>{{ user.role }}</td>
                                <td>{{ user.branch_name ?? 'Pusat' }}</td>
                                <td><button class="action-secondary !px-3 !py-2" @click="editUser(user)">Edit</button></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
