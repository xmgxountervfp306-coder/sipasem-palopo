<script setup>
defineProps({
    user: { type: Object, default: null },
});
const emit = defineEmits(['open-auth', 'logout']);
</script>

<template>
    <header class="navbar navbar-dark sipasem-navbar px-3 py-3 shadow-sm">
        <div class="container-fluid d-flex justify-content-between align-items-center">
            <div>
                <a class="navbar-brand fw-bold mb-0" href="#dashboard">SIPASEM Palopo</a>
                <span class="d-none d-sm-inline text-white-50 small ms-2">
                    Pemetaan Harga &amp; Stok Sembako Real-Time
                </span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <template v-if="user">
                    <span class="badge text-bg-light text-uppercase">{{ user.role }}</span>
                    <span class="text-white small d-none d-md-inline">{{ user.name }}</span>
                    <button type="button" class="btn btn-sm btn-outline-light" @click="emit('logout')">
                        Keluar
                    </button>
                </template>
                <button v-else type="button" class="btn btn-sm btn-warning fw-semibold" @click="emit('open-auth')">
                    Masuk / Daftar
                </button>
            </div>
        </div>
    </header>
</template>