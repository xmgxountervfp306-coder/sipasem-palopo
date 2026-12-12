<script setup>
defineProps({
    activeTab: { type: String, required: true },
    user: { type: Object, default: null },
});
const emit = defineEmits(['change-tab']);

const menus = [
    { id: 'stocks', label: 'Stok & Harga Real-Time' },
    { id: 'stores', label: 'Toko & Rute Terdekat' },
    { id: 'calculator', label: 'Kalkulator Perbandingan' },
    { id: 'markets', label: 'Info Pasar Murah' },
];
</script>

<template>
    <aside class="sipasem-sidebar h-100 p-3 rounded-3 shadow-sm">
        <p class="text-secondary small fw-semibold mb-2">MENU UTAMA</p>
        <nav class="nav flex-row flex-lg-column gap-1" aria-label="Navigasi utama">
            <button
                v-for="m in menus"
                :key="m.id"
                type="button"
                class="nav-link text-start rounded border-0"
                :class="{ active: activeTab === m.id }"
                @click="emit('change-tab', m.id)"
            >
                {{ m.label }}
            </button>
            <button
                v-if="user && (user.role === 'penjual' || user.role === 'admin')"
                type="button"
                class="nav-link text-start rounded border-0 fw-semibold text-success"
                :class="{ active: activeTab === 'manage' }"
                @click="emit('change-tab', 'manage')"
            >
                {{ user.role === 'admin' ? 'Panel Validasi Admin' : 'Kelola Stok Toko' }}
            </button>
        </nav>
    </aside>
</template>