<script setup>
defineProps({
    title: { type: String, required: true },
    value: { type: Number, required: true },
    variant: { type: String, default: 'primary' },
});
</script>

<template>
    <article class="card sipasem-card shadow-sm h-100 border-start border-4" :class="`border-${variant}`">
        <div class="card-body">
            <p class="small text-secondary mb-1">{{ title }}</p>
            <p class="fs-2 fw-bold mb-0" :class="`text-${variant}`">{{ value }}</p>
        </div>
    </article>
</template>