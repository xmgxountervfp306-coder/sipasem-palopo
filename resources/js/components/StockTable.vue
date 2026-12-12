<script setup>
import StatusBadge from './StatusBadge.vue';

defineProps({
    stocks: { type: Array, required: true },
    user: { type: Object, default: null },
    busy: { type: Boolean, default: false },
});

const emit = defineEmits(['validate-stock', 'report-stock', 'delete-stock']);

function formatRupiah(val) {
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(val);
}
</script>

<template>
    <div class="table-responsive" role="region" aria-label="Tabel harga dan stok sembako" tabindex="0">
        <table class="table table-hover align-middle sipasem-table mb-0">
            <thead class="table-light">
                <tr>
                    <th scope="col">Komoditas</th>
                    <th scope="col">Toko &amp; Kecamatan</th>
                    <th scope="col">Harga Jual</th>
                    <th scope="col">HET Acuan</th>
                    <th scope="col">Stok</th>
                    <th scope="col">Validasi</th>
                    <th scope="col">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="item in stocks" :key="item.id">
                    <td>
                        <div class="fw-semibold">{{ item.commodity?.name }}</div>
                        <small class="text-secondary">{{ item.commodity?.category?.name }}</small>
                    </td>
                    <td>
                        <div>{{ item.store?.name }}</div>
                        <small class="text-secondary">{{ item.store?.district }}</small>
                    </td>
                    <td class="fw-bold" :class="item.price <= item.commodity?.het_price ? 'text-success' : 'text-danger'">
                        {{ formatRupiah(item.price) }} / {{ item.commodity?.unit }}
                    </td>
                    <td class="text-secondary">{{ formatRupiah(item.commodity?.het_price || 0) }}</td>
                    <td>
                        <span class="fw-semibold">{{ item.stock_qty }}</span> {{ item.commodity?.unit }}
                        <span v-if="item.stock_qty <= 20" class="badge text-bg-danger ms-1">Menipis</span>
                    </td>
                    <td>
                        <StatusBadge :status="item.validation_status" />
                    </td>
                    <td>
                        <div class="d-flex flex-wrap gap-1">
                            <button
                                v-if="user?.role === 'admin'"
                                type="button"
                                class="btn btn-sm btn-success"
                                :disabled="busy || item.validation_status === 'tervalidasi'"
                                @click="emit('validate-stock', item.id, 'tervalidasi')"
                            >
                                Validasi
                            </button>
                            <button
                                v-if="user?.role === 'masyarakat'"
                                type="button"
                                class="btn btn-sm btn-outline-primary"
                                :disabled="busy"
                                @click="emit('report-stock', item)"
                            >
                                Lapor Harga
                            </button>
                            <button
                                v-if="user?.role === 'admin' || (user?.role === 'penjual' && user?.store?.id === item.store_id)"
                                type="button"
                                class="btn btn-sm btn-outline-danger"
                                :disabled="busy"
                                @click="emit('delete-stock', item.id)"
                            >
                                Hapus
                            </button>
                        </div>
                    </td>
                </tr>
                <tr v-if="stocks.length === 0">
                    <td colspan="7" class="text-center text-secondary py-4">
                        Data komoditas sembako tidak ditemukan.
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>