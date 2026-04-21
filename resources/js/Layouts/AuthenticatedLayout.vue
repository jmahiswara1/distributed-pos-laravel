<script setup lang="ts">
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import { PageProps } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const page = usePage<PageProps>();
const open = ref(false);

const navigation = computed(() => {
    const shared = [
        { label: 'Dashboard', href: route('dashboard'), active: route().current('dashboard') },
        { label: 'Profil', href: route('profile.edit'), active: route().current('profile.*') },
    ];

    if (page.props.pos.instance_mode === 'central') {
        return [
            shared[0],
            { label: 'Master Data', href: route('central.master-data'), active: route().current('central.master-data') || route().current('central.*.store') || route().current('central.*.update') },
            { label: 'Laporan', href: route('central.reports'), active: route().current('central.reports') || route().current('central.reports.export') },
            shared[1],
        ];
    }

    return [
        shared[0],
        { label: 'Kasir POS', href: route('branch.pos'), active: route().current('branch.pos') || route().current('branch.sales.*') || route().current('branch.shifts.*') },
        { label: 'Laporan', href: route('branch.reports'), active: route().current('branch.reports') || route().current('branch.reports.export') },
        shared[1],
    ];
});

const roleLabel = computed(() => {
    const role = page.props.auth.user.role;

    return {
        superadmin_pusat: 'Superadmin Pusat',
        manager_cabang: 'Manager Cabang',
        kasir: 'Kasir',
    }[role];
});
</script>

<template>
    <div class="min-h-screen bg-slate-950 text-slate-100">
        <div class="absolute inset-0 overflow-hidden">
            <div class="pointer-events-none absolute -left-28 top-0 h-80 w-80 rounded-full bg-cyan-400/20 blur-3xl"></div>
            <div class="pointer-events-none absolute right-0 top-24 h-96 w-96 rounded-full bg-amber-300/10 blur-3xl"></div>
            <div class="pointer-events-none absolute bottom-0 left-1/3 h-72 w-72 rounded-full bg-teal-400/10 blur-3xl"></div>
        </div>

        <div class="relative mx-auto flex min-h-screen max-w-[1600px] flex-col gap-6 px-4 py-4 lg:flex-row lg:px-6">
            <aside class="glass-panel flex flex-col gap-6 rounded-[28px] p-5 lg:min-h-[calc(100vh-2rem)] lg:w-72 lg:sticky lg:top-4">
                <div class="space-y-3">
                    <Link :href="route('dashboard')" class="flex items-center justify-between rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                        <div>
                            <p class="font-mono text-xs uppercase tracking-[0.3em] text-cyan-200/80">POS Orbit</p>
                            <p class="mt-1 text-lg font-semibold text-white">{{ $page.props.pos.instance_label }}</p>
                        </div>
                        <div class="rounded-xl bg-cyan-300/10 px-3 py-2 text-right">
                            <p class="text-xs uppercase tracking-[0.28em] text-cyan-100/70">Mode</p>
                            <p class="text-sm font-semibold text-cyan-100">{{ $page.props.pos.instance_mode }}</p>
                        </div>
                    </Link>

                    <div class="rounded-2xl border border-white/10 bg-slate-900/70 p-4">
                        <p class="text-sm font-semibold text-white">{{ $page.props.auth.user.name }}</p>
                        <p class="mt-1 text-sm text-slate-400">{{ $page.props.auth.user.email }}</p>
                        <p class="mt-3 inline-flex rounded-full border border-emerald-300/20 bg-emerald-300/10 px-3 py-1 text-xs font-semibold uppercase tracking-[0.25em] text-emerald-100">
                            {{ roleLabel }}
                        </p>
                    </div>
                </div>

                <nav class="flex flex-1 flex-col gap-2">
                    <Link
                        v-for="item in navigation"
                        :key="item.href"
                        :href="item.href"
                        class="rounded-2xl px-4 py-3 text-sm font-medium transition"
                        :class="item.active ? 'bg-white text-slate-950 shadow-lg shadow-cyan-500/10' : 'bg-white/5 text-slate-200 hover:bg-white/10'"
                    >
                        {{ item.label }}
                    </Link>
                </nav>

                <div class="rounded-2xl border border-dashed border-white/10 bg-slate-900/60 p-4">
                    <p class="text-xs uppercase tracking-[0.28em] text-slate-500">Instance ID</p>
                    <p class="mt-2 break-all font-mono text-xs text-slate-300">{{ $page.props.pos.instance_id }}</p>
                    <p class="mt-3 text-xs text-slate-400">Branch code: {{ $page.props.pos.branch_code }}</p>
                </div>
            </aside>

            <div class="flex-1 space-y-4">
                <header class="glass-panel rounded-[28px] border border-white/10 px-4 py-4 sm:px-6">
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="space-y-1">
                            <p class="font-mono text-xs uppercase tracking-[0.3em] text-amber-200/80">Sistem POS Terdistribusi</p>
                            <slot name="header">
                                <h1 class="text-2xl font-semibold tracking-tight text-white">Control Center</h1>
                            </slot>
                        </div>

                        <div class="flex items-center gap-3 self-start sm:self-center">
                            <button
                                type="button"
                                class="rounded-2xl border border-white/10 bg-white/5 px-4 py-2 text-sm text-slate-200 hover:bg-white/10 lg:hidden"
                                @click="open = !open"
                            >
                                Menu
                            </button>
                            <Dropdown align="right" width="48">
                                <template #trigger>
                                    <button type="button" class="rounded-2xl border border-white/10 bg-white/5 px-4 py-2 text-sm font-medium text-white">
                                        Akun
                                    </button>
                                </template>
                                <template #content>
                                    <DropdownLink :href="route('profile.edit')">Profil</DropdownLink>
                                    <DropdownLink :href="route('logout')" method="post" as="button">Keluar</DropdownLink>
                                </template>
                            </Dropdown>
                        </div>
                    </div>

                    <div v-if="$page.props.flash.success || $page.props.flash.error" class="mt-4 rounded-2xl px-4 py-3 text-sm"
                        :class="$page.props.flash.success ? 'border border-emerald-300/20 bg-emerald-300/10 text-emerald-100' : 'border border-rose-300/20 bg-rose-300/10 text-rose-100'">
                        {{ $page.props.flash.success || $page.props.flash.error }}
                    </div>
                </header>

                <div v-if="open" class="glass-panel rounded-[28px] border border-white/10 p-4 lg:hidden">
                    <div class="grid gap-2">
                        <Link
                            v-for="item in navigation"
                            :key="`${item.href}-mobile`"
                            :href="item.href"
                            class="rounded-2xl px-4 py-3 text-sm font-medium transition"
                            :class="item.active ? 'bg-white text-slate-950' : 'bg-white/5 text-slate-200'"
                            @click="open = false"
                        >
                            {{ item.label }}
                        </Link>
                    </div>
                </div>

                <main class="pb-6">
                    <slot />
                </main>
            </div>
        </div>
    </div>
</template>
