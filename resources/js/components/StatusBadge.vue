<script setup>
import { computed } from 'vue';

const props = defineProps({
    status: { type: String, required: true },
});

const badgeInfo = computed(() => {
    switch (props.status) {
        case 'tervalidasi':
            return { label: 'Tervalidasi', cls: 'text-bg-success' };
        case 'ditolak':
            return { label: 'Ditolak', cls: 'text-bg-danger' };
        default:
            return { label: 'Menunggu Validasi', cls: 'text-bg-warning' };
    }
});
</script>

<template>
    <span class="badge rounded-pill" :class="badgeInfo.cls">
        {{ badgeInfo.label }}
    </span>
</template>