<script setup>
import { nextTick, ref, watch } from 'vue';
import api from '../services/api';

const emit = defineEmits(['close', 'authenticated']);

const mode = ref('login');
const loading = ref(false);
const errorText = ref('');

const palopoDistricts = ['Wara', 'Wara Timur', 'Wara Selatan', 'Wara Utara', 'Bara', 'Telluwanua', 'Mungkajang', 'Sendana'];

const form = ref({
    name: '',
    email: '',
    password: '',
    role: 'masyarakat',
    store_name: '',
    district: 'Wara',
    address: '',
    phone: '',
    operating_hours: '07:30 - 21:00 WITA',
    delivery_option: 'Ambil di Toko & Pesan Antar',
    latitude: -2.9925,
    longitude: 120.1969,
});

let registerMap = null;
let registerMarker = null;

function ensureLeafletLoaded() {
    return new Promise((resolve, reject) => {
        if (window.L) {
            resolve(window.L);
            return;
        }
        if (!document.getElementById('leaflet-css')) {
            const link = document.createElement('link');
            link.id = 'leaflet-css';
            link.rel = 'stylesheet';
            link.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
            document.head.appendChild(link);
        }
        const existingScript = document.getElementById('leaflet-js');
        if (existingScript) {
            existingScript.addEventListener('load', () => resolve(window.L));
            existingScript.addEventListener('error', reject);
            return;
        }
        const script = document.createElement('script');
        script.id = 'leaflet-js';
        script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
        script.onload = () => resolve(window.L);
        script.onerror = reject;
        document.body.appendChild(script);
    });
}

async function renderRegisterStoreMap() {
    await nextTick();
    await new Promise((r) => setTimeout(r, 150));

    const container = document.getElementById('register-store-map');
    if (!container) return;

    try {
        const L = await ensureLeafletLoaded();

        if (registerMap) {
            registerMap.remove();
            registerMap = null;
        }

        const lat = Number(form.value.latitude) || -2.9925;
        const lng = Number(form.value.longitude) || 120.1969;

        registerMap = L.map('register-store-map').setView([lat, lng], 15);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap • Klik Peta atau Geser Pin Lokasi Toko',
        }).addTo(registerMap);

        registerMarker = L.marker([lat, lng], { draggable: true })
            .addTo(registerMap)
            .bindPopup('Klik peta atau geser pin ini ke lokasi toko Anda')
            .openPopup();

        registerMarker.on('dragend', (e) => {
            const pos = e.target.getLatLng();
            form.value.latitude = Number(pos.lat.toFixed(6));
            form.value.longitude = Number(pos.lng.toFixed(6));
        });

        registerMap.on('click', (e) => {
            form.value.latitude = Number(e.latlng.lat.toFixed(6));
            form.value.longitude = Number(e.latlng.lng.toFixed(6));
            registerMarker.setLatLng(e.latlng);
        });

        setTimeout(() => {
            if (registerMap) registerMap.invalidateSize();
        }, 250);
    } catch {
        // Fallback ke input manual jika offline
    }
}

function takeCurrentGpsForRegister() {
    if (!navigator.geolocation) {
        errorText.value = 'Browser tidak mendukung GPS.';
        return;
    }
    navigator.geolocation.getCurrentPosition(
        (pos) => {
            const lat = Number(pos.coords.latitude.toFixed(6));
            const lng = Number(pos.coords.longitude.toFixed(6));
            form.value.latitude = lat;
            form.value.longitude = lng;

            if (registerMap && registerMarker) {
                registerMap.setView([lat, lng], 16);
                registerMarker.setLatLng([lat, lng]);
            }
        },
        () => {
            errorText.value = 'Izin GPS ditolak. Silakan klik langsung titik toko di peta.';
        }
    );
}

watch(
    () => [mode.value, form.value.role],
    ([newMode, newRole]) => {
        if (newMode === 'register' && newRole === 'penjual') {
            renderRegisterStoreMap();
        }
    }
);

function fillDemo(email) {
    mode.value = 'login';
    form.value.email = email;
    form.value.password = 'password123';
}

async function submitForm() {
    loading.value = true;
    errorText.value = '';
    try {
        const endpoint = mode.value === 'login' ? '/login' : '/register';
        const res = await api.post(endpoint, form.value);

        if (mode.value === 'register' && form.value.role === 'penjual') {
            localStorage.setItem(
                'sipasem_last_store_coords',
                JSON.stringify({
                    latitude: form.value.latitude,
                    longitude: form.value.longitude,
                })
            );
        }

        localStorage.setItem('sipasem_token', res.data.access_token || res.data.token);
        emit('authenticated', res.data.user);
        emit('close');
    } catch (err) {
        errorText.value = err.response?.data?.message || 'Gagal memproses akun. Periksa kembali isian Anda.';
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <div class="modal d-block" tabindex="-1" style="background: rgba(15, 23, 42, 0.65); overflow-y: auto;">
        <div class="modal-dialog modal-dialog-centered" :class="mode === 'register' && form.role === 'penjual' ? 'modal-lg' : ''">
            <div class="modal-content rounded-4">
                <div class="modal-header">
                    <div>
                        <h2 class="modal-title h5 fw-bold mb-0">
                            {{ mode === 'login' ? 'Masuk ke Akun SIPASEM' : 'Daftar Akun & Buat Profil' }}
                        </h2>
                        <small class="text-secondary">Kota Palopo • Pelanggan, Mitra Penjual &amp; Admin</small>
                    </div>
                    <button type="button" class="btn-close" @click="emit('close')"></button>
                </div>

                <div class="modal-body">
                    <div class="btn-group w-100 mb-3">
                        <button
                            type="button"
                            class="btn btn-sm fw-semibold"
                            :class="mode === 'login' ? 'btn-primary' : 'btn-outline-primary'"
                            @click="mode = 'login'"
                        >
                            Masuk (Login)
                        </button>
                        <button
                            type="button"
                            class="btn btn-sm fw-semibold"
                            :class="mode === 'register' ? 'btn-primary' : 'btn-outline-primary'"
                            @click="mode = 'register'"
                        >
                            Daftar Baru / Buat Profil Toko
                        </button>
                    </div>

                    <div v-if="errorText" class="alert alert-danger py-2 small">{{ errorText }}</div>

                    <form class="d-grid gap-2" @submit.prevent="submitForm">
                        <div v-if="mode === 'register'">
                            <label class="form-label small fw-semibold mb-1">Nama Lengkap Anda</label>
                            <input v-model="form.name" type="text" class="form-control" placeholder="Contoh: Ibu Rahmawati / H. Sulaiman" required />
                        </div>

                        <div class="row g-2">
                            <div :class="mode === 'register' ? 'col-12 col-md-6' : 'col-12'">
                                <label class="form-label small fw-semibold mb-1">Email</label>
                                <input v-model="form.email" type="email" class="form-control" placeholder="nama@email.com" required />
                            </div>
                            <div :class="mode === 'register' ? 'col-12 col-md-6' : 'col-12'">
                                <label class="form-label small fw-semibold mb-1">Kata Sandi</label>
                                <input v-model="form.password" type="password" class="form-control" placeholder="Minimal 6 karakter" required />
                            </div>
                        </div>

                        <div v-if="mode === 'register'">
                            <label class="form-label small fw-semibold mb-1">Daftar Sebagai</label>
                            <select v-model="form.role" class="form-select">
                                <option value="masyarakat">Pelanggan / Warga Pembeli</option>
                                <option value="penjual">Mitra Penjual (Sekaligus Buat Profil &amp; Pin Peta Toko)</option>
                            </select>
                        </div>

                        <!-- FORM BUAT PROFIL TOKO + PEMILIH TITIK LOKASI DI REAL MAPS -->
                        <div v-if="mode === 'register' && form.role === 'penjual'" class="p-3 rounded-3 subtle-box mt-2">
                            <h3 class="h6 fw-bold mb-2 text-success">Profil Toko Baru &amp; Lokasi di Peta Real-Time</h3>

                            <div class="row g-2 mb-2">
                                <div class="col-12 col-md-6">
                                    <label class="form-label small fw-semibold mb-1">Nama Toko Sembako</label>
                                    <input v-model="form.store_name" type="text" class="form-control form-control-sm" placeholder="Contoh: Toko Berkah Palopo" required />
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label small fw-semibold mb-1">No. WhatsApp Toko</label>
                                    <input v-model="form.phone" type="text" class="form-control form-control-sm" placeholder="0812xxxxxxxx" required />
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label small fw-semibold mb-1">Kecamatan</label>
                                    <select v-model="form.district" class="form-select form-select-sm">
                                        <option v-for="d in palopoDistricts" :key="d" :value="d">{{ d }}</option>
                                    </select>
                                </div>
                                <div class="col-12 col-md-8">
                                    <label class="form-label small fw-semibold mb-1">Alamat Lengkap Toko</label>
                                    <input v-model="form.address" type="text" class="form-control form-control-sm" placeholder="Jl. Andi Djemma No. 12..." required />
                                </div>
                            </div>

                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2 mt-2">
                                <label class="form-label small fw-bold mb-0">
                                    Tandai Titik Lokasi Toko di Peta (Klik Peta / Geser Pin)
                                </label>
                                <button type="button" class="btn btn-sm btn-success fw-semibold" @click="takeCurrentGpsForRegister">
                                    Ambil Titik GPS Toko Sekarang
                                </button>
                            </div>

                            <div
                                id="register-store-map"
                                style="height: 230px; width: 100%; border-radius: 10px; border: 1px solid #cbd5e1;"
                            ></div>

                            <div class="row g-2 mt-2">
                                <div class="col-6">
                                    <label class="form-label small text-secondary mb-0">Latitude</label>
                                    <input v-model.number="form.latitude" type="number" step="any" class="form-control form-control-sm" required />
                                </div>
                                <div class="col-6">
                                    <label class="form-label small text-secondary mb-0">Longitude</label>
                                    <input v-model.number="form.longitude" type="number" step="any" class="form-control form-control-sm" required />
                                </div>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary fw-bold mt-2" :disabled="loading">
                            {{ loading ? 'Memproses...' : mode === 'login' ? 'Masuk Sekarang' : 'Simpan & Daftar Sekarang' }}
                        </button>
                    </form>

                    <!-- Akun Demo Cepat -->
                    <div v-if="mode === 'login'" class="mt-3 pt-3 border-top">
                        <small class="text-secondary d-block mb-2">Login Cepat Akun Uji Coba:</small>
                        <div class="d-flex flex-wrap gap-1">
                            <button type="button" class="btn btn-sm btn-outline-primary" @click="fillDemo('admin@sipasem.palopo.go.id')">
                                Admin Palopo
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-success" @click="fillDemo('penjual@sipasem.palopo.go.id')">
                                Mitra Penjual
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-warning text-dark" @click="fillDemo('warga@sipasem.palopo.go.id')">
                                Pelanggan Warga
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>