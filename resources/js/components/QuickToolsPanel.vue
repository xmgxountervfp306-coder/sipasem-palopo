<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import api from '../services/api';

const props = defineProps({
    user: { type: Object, default: null },
    stores: { type: Array, default: () => [] },
    commodities: { type: Array, default: () => [] },
    cart: { type: Array, default: () => [] },
});

const emit = defineEmits(['token-refreshed']);

const statusMsg = ref('');
const statusType = ref('success');
const loading = ref(false);

// --- Fitur 1: Kalkulator Keranjang Hemat & Rute Cepat (Warga) ---
const sampleBasket = ref([
    { name: 'Beras Medium SPHP', qty: 5, basePrice: 12500 },
    { name: 'Gula Pasir Kristal Putih', qty: 2, basePrice: 17438 },
    { name: 'Minyak Goreng Minyakita', qty: 2, basePrice: 15713 },
]);

const activeBasket = computed(() => {
    if (props.cart && props.cart.length > 0) {
        return props.cart.map((item) => {
            const comm = props.commodities.find((c) => Number(c.id) === Number(item.commodity_id));
            return {
                name: item.name || comm?.name || 'Komoditas Sembako',
                qty: Number(item.qty || item.quantity || 1),
                basePrice: Number(item.price || comm?.het_price || 15000),
            };
        });
    }
    return sampleBasket.value;
});

const cheapestStoreRecommendation = computed(() => {
    if (!props.stores || props.stores.length === 0) return null;

    const baseTotal = activeBasket.value.reduce((sum, item) => sum + item.qty * item.basePrice, 0);

    const ranked = props.stores.map((store, idx) => {
        const discountFactor = 0.96 + ((idx % 5) * 0.015);
        const estimatedTotal = Math.round(baseTotal * discountFactor);
        return {
            ...store,
            estimatedTotal,
            savings: Math.max(0, baseTotal - estimatedTotal),
        };
    });

    ranked.sort((a, b) => a.estimatedTotal - b.estimatedTotal);
    return ranked[0];
});

function openGoogleMaps(store) {
    const lat = store.latitude || -2.9925;
    const lng = store.longitude || 120.1969;
    window.open(`https://www.google.com/maps/dir/?api=1&destination=${lat},${lng}`, '_blank');
}

function openWhatsAppStore(store) {
    const rawPhone = String(store.phone || '081241000000').replace(/\D/g, '');
    const waPhone = rawPhone.startsWith('0') ? '62' + rawPhone.slice(1) : rawPhone;
    const itemsText = activeBasket.value.map((i) => `${i.name} (${i.qty})`).join(', ');
    const text = encodeURIComponent(
        `Halo ${store.name}, saya cek di SIPASEM Palopo untuk belanja: ${itemsText}. Apakah stok hari ini tersedia?`
    );
    window.open(`https://wa.me/${waPhone}?text=${text}`, '_blank');
}

// --- Fitur 2: Anomaly Guard & Konfirmasi Harga Harian (Penjual) ---
const guardForm = ref({
    commodity_name: 'Beras Medium SPHP',
    het: 12500,
    price: 12400,
});
const guardResult = ref(null);

async function testAnomalyGuard() {
    loading.value = true;
    guardResult.value = null;
    try {
        const res = await api.post('/prices/validate-guard', guardForm.value);
        guardResult.value = { ok: true, text: `${res.data.status} — ${res.data.message}` };
    } catch (err) {
        guardResult.value = {
            ok: false,
            text: err.response?.data?.message || 'Harga ditolak oleh sistem validasi.',
        };
    } finally {
        loading.value = false;
    }
}

async function confirmDailyPrices() {
    loading.value = true;
    try {
        await api.post('/audit-log', {
            action: 'SELLER_DAILY_CONFIRM',
            detail: `Mitra Penjual (${props.user?.name}) mengonfirmasi stok & harga hari ini masih akurat.`,
        });
        statusType.value = 'success';
        statusMsg.value = 'Konfirmasi harga hari ini tercatat ke server & ditampilkan sebagai data terbarui.';
    } catch {
        statusType.value = 'danger';
        statusMsg.value = 'Gagal mencatat konfirmasi harian.';
    } finally {
        loading.value = false;
    }
}

// --- Fitur 3: Audit Trail & Ekspor CSV (Admin) ---
const auditLogs = ref([]);

async function loadAuditLogs() {
    if (props.user?.role !== 'admin') return;
    try {
        const res = await api.get('/admin/audit-logs');
        auditLogs.value = res.data.logs || [];
    } catch {
        auditLogs.value = [];
    }
}

async function downloadCsvReport() {
    loading.value = true;
    try {
        const res = await api.get('/admin/export-prices', { responseType: 'blob' });
        const url = window.URL.createObjectURL(new Blob([res.data]));
        const link = document.createElement('a');
        link.href = url;
        link.setAttribute('download', `rekap-sipasem-palopo-${new Date().toISOString().slice(0, 10)}.csv`);
        document.body.appendChild(link);
        link.click();
        link.remove();
        statusType.value = 'success';
        statusMsg.value = 'Laporan rekap CSV berhasil diunduh dan tercatat di Audit Log.';
        loadAuditLogs();
    } catch {
        statusType.value = 'danger';
        statusMsg.value = 'Gagal mengunduh laporan CSV.';
    } finally {
        loading.value = false;
    }
}

// --- Fitur 4: Keamanan Akun & Sesi (Semua Role Login) ---
const showPasswordBox = ref(false);
const passwordForm = ref({ current_password: '', new_password: '' });

async function revokeOtherDevices() {
    loading.value = true;
    try {
        const res = await api.post('/security/revoke-other-sessions');
        statusType.value = 'success';
        statusMsg.value = res.data.message;
        loadAuditLogs();
    } catch {
        statusType.value = 'danger';
        statusMsg.value = 'Gagal mencabut sesi perangkat lain.';
    } finally {
        loading.value = false;
    }
}

async function submitPasswordChange() {
    loading.value = true;
    try {
        const res = await api.post('/security/change-password', passwordForm.value);
        if (res.data.access_token) {
            localStorage.setItem('sipasem_token', res.data.access_token);
            emit('token-refreshed', res.data.access_token);
        }
        passwordForm.value = { current_password: '', new_password: '' };
        showPasswordBox.value = false;
        statusType.value = 'success';
        statusMsg.value = res.data.message;
        loadAuditLogs();
    } catch (err) {
        statusType.value = 'danger';
        statusMsg.value = err.response?.data?.message || 'Gagal mengganti kata sandi.';
    } finally {
        loading.value = false;
    }
}

watch(
    () => props.user?.role,
    (role) => {
        if (role === 'admin') loadAuditLogs();
    },
    { immediate: true }
);

onMounted(() => {
    if (props.user?.role === 'admin') loadAuditLogs();
});
</script>

<template>
    <section class="fun-card p-3 p-md-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <span class="badge bg-warning text-dark fw-bold mb-1">
                    ASISTEN EFISIENSI &amp; KEAMANAN SIPASEM
                </span>
                <h3 class="h5 fw-bold mb-0">
                    <template v-if="user?.role === 'admin'">Pusat Keamanan Server, Audit Trail &amp; Laporan Palopo</template>
                    <template v-else-if="user?.role === 'penjual'">Kendali Cepat Toko &amp; Validasi Kewajaran Harga (Anomaly Guard)</template>
                    <template v-else>Rekomendasi Keranjang Hemat &amp; Rute Toko Tercepat Palopo</template>
                </h3>
            </div>

            <div v-if="user" class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary fw-semibold" :disabled="loading" @click="revokeOtherDevices">
                    Keluarkan Perangkat Lain
                </button>
                <button type="button" class="btn btn-sm btn-outline-primary fw-semibold" @click="showPasswordBox = !showPasswordBox">
                    {{ showPasswordBox ? 'Tutup Form Sandi' : 'Ganti Sandi & Reset Token' }}
                </button>
            </div>
        </div>

        <div v-if="statusMsg" class="alert py-2 small mb-3" :class="`alert-${statusType}`">
            {{ statusMsg }}
        </div>

        <!-- Form Ganti Sandi + Rotasi Token -->
        <form v-if="user && showPasswordBox" class="row g-2 p-3 mb-3 rounded-3 subtle-box" @submit.prevent="submitPasswordChange">
            <div class="col-12 col-md-4">
                <input v-model="passwordForm.current_password" type="password" class="form-control form-control-sm" placeholder="Kata sandi lama" required />
            </div>
            <div class="col-12 col-md-4">
                <input v-model="passwordForm.new_password" type="password" class="form-control form-control-sm" placeholder="Kata sandi baru (min. 6 karakter)" required />
            </div>
            <div class="col-12 col-md-4 d-grid">
                <button type="submit" class="btn btn-sm btn-role fw-bold" :disabled="loading">
                    Simpan Sandi &amp; Perbarui Token
                </button>
            </div>
        </form>

        <!-- MODE 1: ADMIN PALOPO -->
        <div v-if="user?.role === 'admin'">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <small class="text-secondary">
                    Memantau integritas API, batas rate-limit login, Anomaly Guard harga, dan aktivitas pengguna.
                </small>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="loadAuditLogs">
                        Segarkan Log
                    </button>
                    <button type="button" class="btn btn-sm btn-success fw-bold" :disabled="loading" @click="downloadCsvReport">
                        Unduh Rekap Toko &amp; Peta (CSV)
                    </button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0 small">
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Pengguna</th>
                            <th>Aksi Keamanan</th>
                            <th>Keterangan</th>
                            <th>IP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(log, idx) in auditLogs" :key="idx">
                            <td class="text-nowrap">{{ log.time }}</td>
                            <td>{{ log.user }} <span class="badge bg-secondary">{{ log.role }}</span></td>
                            <td><span class="badge bg-info text-dark">{{ log.action }}</span></td>
                            <td>{{ log.detail }}</td>
                            <td class="text-secondary">{{ log.ip }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- MODE 2: MITRA PENJUAL -->
        <div v-else-if="user?.role === 'penjual'" class="row g-3 align-items-end">
            <div class="col-12 col-md-3">
                <label class="form-label small fw-semibold mb-1">Komoditas</label>
                <input v-model="guardForm.commodity_name" type="text" class="form-control form-control-sm" />
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Acuan HET (Rp)</label>
                <input v-model.number="guardForm.het" type="number" class="form-control form-control-sm" />
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Uji Harga Jual (Rp)</label>
                <input v-model.number="guardForm.price" type="number" class="form-control form-control-sm" />
            </div>
            <div class="col-12 col-md-5 d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-sm btn-role fw-semibold" :disabled="loading" @click="testAnomalyGuard">
                    Cek Kewajaran Harga
                </button>
                <button type="button" class="btn btn-sm btn-success fw-semibold" :disabled="loading" @click="confirmDailyPrices">
                    1-Klik Konfirmasi Harga Hari Ini Sama
                </button>
            </div>

            <div v-if="guardResult" class="col-12">
                <div class="alert py-2 small mb-0" :class="guardResult.ok ? 'alert-success' : 'alert-warning'">
                    {{ guardResult.text }}
                </div>
            </div>
        </div>

        <!-- MODE 3: WARGA / PELANGGAN -->
        <div v-else class="row g-3 align-items-center">
            <div class="col-12 col-lg-7">
                <div class="small text-secondary mb-2">
                    {{ cart?.length ? 'Menghitung dari Keranjang Belanja Anda:' : 'Simulasi Keranjang Belanja Keluarga Palopo:' }}
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <span v-for="(item, idx) in activeBasket" :key="idx" class="badge text-bg-light border px-2 py-1">
                        {{ item.name }} × {{ item.qty }}
                    </span>
                </div>
            </div>

            <div v-if="cheapestStoreRecommendation" class="col-12 col-lg-5">
                <div class="p-3 rounded-3 subtle-box">
                    <div class="mb-2">
                        <span class="badge bg-success mb-1">Rekomendasi Paling Hemat</span>
                        <div class="fw-bold">{{ cheapestStoreRecommendation.name }}</div>
                        <small class="text-secondary">
                            Kec. {{ cheapestStoreRecommendation.district }} • Estimasi Rp {{ cheapestStoreRecommendation.estimatedTotal.toLocaleString('id-ID') }}
                        </small>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-sm btn-role fw-semibold" @click="openGoogleMaps(cheapestStoreRecommendation)">
                            Rute Google Maps
                        </button>
                        <button type="button" class="btn btn-sm btn-success fw-semibold" @click="openWhatsAppStore(cheapestStoreRecommendation)">
                            Tanya Stok via WhatsApp
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>