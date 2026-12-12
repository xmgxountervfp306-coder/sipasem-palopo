<script setup>
import { ref, watch } from 'vue';
import api from '../services/api';

const props = defineProps({
    commodities: { type: Array, required: true },
    initialBasket: { type: Array, default: () => [] },
});

const emit = defineEmits(['update-basket', 'clear-basket', 'contact-store']);

const basket = ref([]);
const results = ref([]);
const loading = ref(false);
const errorMsg = ref('');

// Opsi Belanja Keluarga
const deliveryMethod = ref('Ambil Sendiri di Toko');
const paymentMethod = ref('Tunai di Toko / COD');

watch(
    () => props.initialBasket,
    (newVal) => {
        basket.value = (newVal || []).map((item) => ({ ...item }));
        if (basket.value.length > 0) {
            calculateComparison();
        } else {
            results.value = [];
        }
    },
    { immediate: true, deep: true }
);

function syncBasket() {
    const valid = basket.value.filter((i) => i.commodity_id && i.qty > 0);
    emit('update-basket', valid);
}

function applyFamilyPreset(type) {
    if (props.commodities.length === 0) return;
    const picked = [];
    props.commodities.forEach((c) => {
        const name = c.name.toLowerCase();
        if (type === 'hemat' && (name.includes('beras') || name.includes('minyak'))) {
            picked.push({ commodity_id: c.id, qty: 2 });
        } else if (type === 'lengkap') {
            picked.push({ commodity_id: c.id, qty: 2 });
        }
    });
    basket.value = picked.length > 0 ? picked : [{ commodity_id: props.commodities[0].id, qty: 2 }];
    syncBasket();
    calculateComparison();
}

function addEmptyRow() {
    basket.value.push({ commodity_id: '', qty: 1 });
}

function updateQty(index, delta) {
    const nextQty = (basket.value[index].qty || 1) + delta;
    if (nextQty <= 0) {
        cancelItem(index);
    } else {
        basket.value[index].qty = nextQty;
        syncBasket();
    }
}

function cancelItem(index) {
    basket.value.splice(index, 1);
    syncBasket();
    if (basket.value.length === 0) {
        results.value = [];
    }
}

function cancelAllBasket() {
    basket.value = [];
    results.value = [];
    errorMsg.value = '';
    emit('clear-basket');
}

function formatRupiah(val) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(val || 0);
}

async function calculateComparison() {
    errorMsg.value = '';
    const validItems = basket.value.filter((i) => i.commodity_id && i.qty > 0);
    if (validItems.length === 0) {
        errorMsg.value = 'Daftar belanja masih kosong. Silakan pilih bahan pokok terlebih dahulu.';
        results.value = [];
        return;
    }

    loading.value = true;
    try {
        const res = await api.post('/calculator/compare', { items: validItems });
        results.value = res.data.data;
    } catch (err) {
        errorMsg.value = err.response?.data?.message || 'Gagal menghitung perbandingan harga toko.';
    } finally {
        loading.value = false;
    }
}

function chooseStoreToBuy(store) {
    const summary = store.breakdown
        .filter((b) => b.available)
        .map((b) => `${b.commodity_name} (${b.qty} ${b.unit})`)
        .join(', ');

    emit('contact-store', {
        store_id: store.store_id,
        store_name: store.store_name,
        district: store.district,
        items_summary: summary,
        total_estimate: store.total_price,
        delivery_method: deliveryMethod.value,
        payment_method: paymentMethod.value,
    });
}
</script>

<template>
    <div class="sp2kp-card p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 pb-3 mb-3 border-bottom">
            <div>
                <h2 class="h5 fw-bold mb-1">Daftar Belanja Keluarga &amp; Perbandingan Toko</h2>
                <p class="small text-secondary mb-0">
                    Pilih kebutuhan keluarga, atur cara ambil &amp; bayar, lalu hubungi toko pilihan Anda.
                </p>
            </div>
            <button
                v-if="basket.length > 0"
                type="button"
                class="btn btn-sm btn-outline-danger fw-semibold"
                @click="cancelAllBasket"
            >
                Batalkan Semua Daftar
            </button>
        </div>

        <!-- Paket Cepat Belanja Keluarga -->
        <div class="p-3 rounded-3 bg-light border mb-3">
            <span class="small fw-bold text-dark d-block mb-2">Pilihan Paket Cepat Belanja Keluarga:</span>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-sm btn-outline-primary" @click="applyFamilyPreset('hemat')">
                    + Paket Hemat (Beras &amp; Minyak)
                </button>
                <button type="button" class="btn btn-sm btn-outline-success" @click="applyFamilyPreset('lengkap')">
                    + Paket Dapur Mingguan Lengkap
                </button>
            </div>
        </div>

        <!-- Opsi Cara Pengambilan & Pembayaran -->
        <div class="row g-2 mb-3">
            <div class="col-12 col-md-6">
                <label class="form-label small fw-semibold mb-1">Opsi Pengambilan Barang</label>
                <select v-model="deliveryMethod" class="form-select">
                    <option value="Ambil Sendiri di Toko">Ambil Sendiri di Toko</option>
                    <option value="Pesan Antar Kurir Toko">Pesan Antar ke Rumah (Kurir Toko)</option>
                    <option value="Booking Stok Dulu">Booking Stok Dulu (Ambil Sore/Besok)</option>
                </select>
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label small fw-semibold mb-1">Opsi Pembayaran</label>
                <select v-model="paymentMethod" class="form-select">
                    <option value="Tunai di Toko / COD">Bayar Tunai di Toko / COD</option>
                    <option value="Transfer Bank / QRIS">Transfer Bank / QRIS Toko</option>
                </select>
            </div>
        </div>

        <div v-if="basket.length === 0" class="text-center py-4 px-3 bg-light rounded-3 border mb-3">
            <p class="fw-semibold mb-1">Daftar belanja Anda masih kosong.</p>
            <p class="small text-secondary mb-3">
                Klik tombol paket cepat di atas atau tambahkan komoditas satu per satu.
            </p>
            <button type="button" class="btn btn-sp2kp px-4" @click="addEmptyRow">
                + Tambah Bahan Pokok
            </button>
        </div>

        <div v-else>
            <div
                v-for="(row, idx) in basket"
                :key="idx"
                class="row g-2 align-items-center p-2 mb-2 rounded-3 bg-light border"
            >
                <div class="col-12 col-md-6">
                    <label class="form-label small text-secondary mb-1">Komoditas #{{ idx + 1 }}</label>
                    <select v-model="row.commodity_id" class="form-select" @change="syncBasket">
                        <option value="">-- Pilih Bahan Pokok --</option>
                        <option v-for="c in commodities" :key="c.id" :value="c.id">
                            {{ c.name }} ({{ c.unit }} • HET {{ formatRupiah(c.het_price) }})
                        </option>
                    </select>
                </div>

                <div class="col-7 col-md-3">
                    <label class="form-label small text-secondary mb-1">Jumlah</label>
                    <div class="input-group">
                        <button type="button" class="btn btn-outline-secondary" @click="updateQty(idx, -1)">-</button>
                        <input
                            v-model.number="row.qty"
                            type="number"
                            min="1"
                            class="form-control text-center fw-bold"
                            @change="syncBasket"
                        />
                        <button type="button" class="btn btn-outline-secondary" @click="updateQty(idx, 1)">+</button>
                    </div>
                </div>

                <div class="col-5 col-md-3">
                    <label class="form-label small text-secondary d-block mb-1">&nbsp;</label>
                    <button type="button" class="btn btn-outline-danger w-100" @click="cancelItem(idx)">
                        Batalkan
                    </button>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2 mt-3">
                <button type="button" class="btn btn-outline-secondary" @click="addEmptyRow">
                    + Tambah Item Lain
                </button>
                <button type="button" class="btn btn-sp2kp px-4" :disabled="loading" @click="calculateComparison">
                    {{ loading ? 'Menghitung...' : 'Bandingkan Total Harga Toko' }}
                </button>
            </div>
        </div>

        <div v-if="errorMsg" class="alert alert-danger mt-3 mb-0 py-2 small">{{ errorMsg }}</div>

        <!-- Hasil Perbandingan Toko + Tombol Beli / Hubungi Penjual -->
        <div v-if="results.length > 0" class="mt-4 pt-3 border-top">
            <h3 class="h6 fw-bold text-uppercase text-secondary mb-3">Hasil Perbandingan &amp; Pilihan Toko</h3>
            <div class="row g-3">
                <div v-for="(store, sIdx) in results" :key="store.store_id" class="col-12 col-md-6">
                    <div
                        class="sp2kp-card p-3 h-100 d-flex flex-column"
                        :class="sIdx === 0 && store.is_complete ? 'border-success border-2' : ''"
                    >
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <h4 class="h6 fw-bold mb-0">{{ store.store_name }}</h4>
                                <small class="text-secondary">Kec. {{ store.district }} • {{ store.address }}</small>
                            </div>
                            <span v-if="sIdx === 0 && store.is_complete" class="badge text-bg-success">
                                Paling Hemat
                            </span>
                            <span v-else-if="!store.is_complete" class="badge text-bg-secondary">
                                Stok Sebagian
                            </span>
                        </div>

                        <div class="p-2 px-3 rounded-3 bg-light border my-2 d-flex justify-content-between align-items-center">
                            <span class="small text-secondary">Total Estimasi:</span>
                            <span class="fs-5 fw-bold text-success">{{ formatRupiah(store.total_price) }}</span>
                        </div>

                        <ul class="list-group list-group-flush small mb-3">
                            <li
                                v-for="(b, bIdx) in store.breakdown"
                                :key="bIdx"
                                class="list-group-item px-0 d-flex justify-content-between"
                            >
                                <span>{{ b.commodity_name }} ({{ b.qty }} {{ b.unit }})</span>
                                <span v-if="b.available" class="fw-semibold">{{ formatRupiah(b.subtotal) }}</span>
                                <span v-else class="text-danger fw-semibold">Stok Kosong</span>
                            </li>
                        </ul>

                        <button
                            type="button"
                            class="btn btn-success fw-semibold mt-auto"
                            @click="chooseStoreToBuy(store)"
                        >
                            Beli / Hubungi Toko Ini (Web &amp; WA)
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>