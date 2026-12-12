<script setup>
import QuickToolsPanel from './components/QuickToolsPanel.vue';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import api from './services/api';
import PriceCalculator from './components/PriceCalculator.vue';
import AuthModal from './components/AuthModal.vue';
import AppFooter from './components/AppFooter.vue';

const user = ref(null);
const showAuthModal = ref(false);
const activeTab = ref('home');
const historySubTab = ref('all');

// Drawer Navigasi Kiri ke Kanan (Ala Gemini)
const isSidebarOpen = ref(false);

function selectMenuTab(tab) {
    activeTab.value = tab;
    isSidebarOpen.value = false;
}

// Status Gambar AI (Otomatis fallback jika file gambar belum ditaruh di public/images/)
const hasMarketBg = ref(true);
const hasFamilyArt = ref(true);
const hasSipasemLogo = ref(true);
const mapLoadError = ref(false);

// PENGATURAN (SETTINGS) TERSIMPAN OTOMATIS
const settings = ref({
    darkMode: localStorage.getItem('sipasem_dark') === 'true',
    largeText: localStorage.getItem('sipasem_large_text') === 'true',
    defaultDistrict: localStorage.getItem('sipasem_district') || '',
    preferredView: localStorage.getItem('sipasem_view') || 'cards',
});

function applyThemeAttributes() {
    document.documentElement.setAttribute('data-theme', settings.value.darkMode ? 'dark' : 'light');
    localStorage.setItem('sipasem_dark', String(settings.value.darkMode));
    localStorage.setItem('sipasem_large_text', String(settings.value.largeText));
    localStorage.setItem('sipasem_district', settings.value.defaultDistrict);
    localStorage.setItem('sipasem_view', settings.value.preferredView);
}

watch(settings, applyThemeAttributes, { deep: true });

// TEMA BERBEDA BERDASARKAN PERAN (ADMIN / PENJUAL / PELANGGAN)
const roleThemeClass = computed(() => {
    if (user.value?.role === 'admin') return 'theme-role-admin';
    if (user.value?.role === 'penjual') return 'theme-role-penjual';
    return 'theme-role-customer';
});

const roleBadgeInfo = computed(() => {
    if (user.value?.role === 'admin') {
        return {
            title: 'Panel Komando Admin',
            subtitle: 'Pengawas Harga, ACC Toko & Layanan Warga Palopo',
            badge: 'ADMIN PALOPO',
        };
    }
    if (user.value?.role === 'penjual') {
        return {
            title: 'Beranda Mitra Penjual',
            subtitle: 'Kelola Profil Toko, Titik Peta, Stok Harian & Pesanan Pelanggan',
            badge: 'MITRA PENJUAL',
        };
    }
    return {
        title: 'Sahabat Belanja Keluarga Palopo',
        subtitle: 'Buat waktu seefisien mungkin karena waktu adalah uang, uangnya? Buat belanja!',
        badge: user.value ? 'PELANGGAN TERDAFTAR' : 'PORTAL KELUARGA PALOPO',
    };
});

const stocks = ref([]);
const stores = ref([]);
const cheapMarkets = ref([]);
const categories = ref([]);
const commodities = ref([]);
const announcements = ref([]);

// Data khusus Penjual & Admin
const sellerInquiries = ref([]);
const pendingStores = ref([]);
const adminContacts = ref([]);
const pendingAdminRequests = ref([]);

// DATA PENDAFTARAN ADMIN & HAPUS AKUN DI PROFIL
const adminRequestStatus = ref(null);
const adminRequestForm = ref({
    unit_kerja: '',
    phone: '',
    reason: '',
});
const deleteAccountForm = ref({
    password: '',
    confirm_text: '',
});

// DATA PERBANDINGAN HARGA BULAN KE BULAN
const monthlyCommodityId = ref('');
const monthlyDistrict = ref('');
const monthlyPrices = ref([]);
const monthlyMeta = ref({ commodity: null, district: 'Semua Kecamatan' });
const loadingMonthly = ref(false);

// DATA RIWAYAT (HISTORY) LENGKAP — TERSIMPAN OTOMATIS DI BROWSER & SERVER
const orderHistory = ref(JSON.parse(localStorage.getItem('sipasem_order_history') || '[]'));
const reportHistory = ref(JSON.parse(localStorage.getItem('sipasem_report_history') || '[]'));
const activityHistory = ref(JSON.parse(localStorage.getItem('sipasem_activity_history') || '[]'));

function saveHistoryStorage() {
    localStorage.setItem('sipasem_order_history', JSON.stringify(orderHistory.value));
    localStorage.setItem('sipasem_report_history', JSON.stringify(reportHistory.value));
    localStorage.setItem('sipasem_activity_history', JSON.stringify(activityHistory.value));
}

function recordActivity(type, title, detail) {
    activityHistory.value.unshift({
        id: Date.now(),
        type,
        title,
        detail,
        time: new Date().toLocaleString('id-ID'),
    });
    saveHistoryStorage();
}

const keyword = ref('');
const selectedCategory = ref('');
const selectedDistrict = ref(settings.value.defaultDistrict);
const sortBy = ref('cheapest');
const onlyValidated = ref(false);
const selectedStatCommodity = ref('');

// Filter khusus halaman Peta & Profil Toko
const mapSearchKeyword = ref('');
const mapDistrictFilter = ref('');

const busy = ref(false);
const statusMsg = ref('');
const errorMsg = ref('');

// Daftar Belanja Keluarga
const familyBasket = ref([]);

// Koordinat Real-Time Pembeli (Default: Pusat Kota Palopo)
const userCoords = ref({ lat: -2.9925, lng: 120.1969, label: 'Pusat Kota Palopo (Lapangan Pancasila)' });
let leafletMap = null;
const storeMarkersMap = {};

// Peta Pemilih Lokasi Toko (Untuk Penjual / Tambah Lokasi di Map)
let storePickerMap = null;
let storePickerMarker = null;
const showMapLocationModal = ref(false);

// Modal Hubungi Penjual (Via Web & WhatsApp)
const contactModal = ref(null);
const inquiryForm = ref({
    buyer_name: '',
    buyer_phone: '',
    delivery_method: 'Ambil Sendiri di Toko',
    payment_method: 'Tunai di Toko / COD',
    items_summary: '',
    total_estimate: 0,
    notes: '',
});

// Modal Lapor Harga Warga
const reportTarget = ref(null);
const reportForm = ref({ reported_price: 0, is_stock_available: true, notes: '' });

// Form Input Stok & Edit Profil Toko + Koordinat Peta (Penjual)
const stockForm = ref({ commodity_id: '', price: 15000, stock_qty: 50 });
const storeProfileForm = ref({
    name: '',
    district: 'Wara',
    address: '',
    phone: '',
    operating_hours: '07:30 - 21:00 WITA',
    delivery_option: 'Ambil di Toko & Pesan Antar',
    description: '',
    latitude: -2.9925,
    longitude: 120.1969,
});

// Form Admin (Pasar Murah & Kirim Notifikasi)
const announceForm = ref({
    title: '',
    message: '',
    target_role: 'all',
    priority: 'info',
});

const palopoDistricts = ['Wara', 'Wara Timur', 'Wara Selatan', 'Wara Utara', 'Bara', 'Telluwanua', 'Mungkajang', 'Sendana'];

function formatRupiah(val) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(val || 0);
}

function toWhatsappUrl(phone, text = '') {
    const clean = String(phone || '081241112201').replace(/[^0-9]/g, '');
    const intl = clean.startsWith('0') ? '62' + clean.slice(1) : clean;
    return `https://wa.me/${intl}?text=${encodeURIComponent(text)}`;
}

// Ringkasan Indikator Komoditas
const commoditySummaries = computed(() => {
    return commodities.value.map((c) => {
        const items = stocks.value.filter((s) => s.commodity_id === c.id);
        const prices = items.map((s) => Number(s.price));
        const avgPrice = prices.length ? Math.round(prices.reduce((a, b) => a + b, 0) / prices.length) : Number(c.het_price);
        const minPrice = prices.length ? Math.min(...prices) : avgPrice;
        const maxPrice = prices.length ? Math.max(...prices) : avgPrice;
        const het = Number(c.het_price) || avgPrice;
        const diffPercent = het > 0 ? (((avgPrice - het) / het) * 100).toFixed(1) : '0.0';

        return {
            ...c,
            avgPrice,
            minPrice,
            maxPrice,
            storeCount: items.length,
            diffPercent: Number(diffPercent),
        };
    });
});

// Statistik Disparitas Harga Antar Kecamatan Palopo
const districtComparison = computed(() => {
    const targetId = selectedStatCommodity.value || (commodities.value[0]?.id ?? null);
    const filtered = stocks.value.filter((s) => !targetId || s.commodity_id === Number(targetId));

    const map = {};
    filtered.forEach((s) => {
        const dist = s.store?.district || 'Lainnya';
        if (!map[dist]) map[dist] = [];
        map[dist].push(Number(s.price));
    });

    const rows = Object.entries(map).map(([district, prices]) => {
        const avg = Math.round(prices.reduce((a, b) => a + b, 0) / prices.length);
        return { district, avg, count: prices.length };
    });

    rows.sort((a, b) => a.avg - b.avg);
    const highest = rows.length ? Math.max(...rows.map((r) => r.avg)) : 1;

    return rows.map((r) => ({
        ...r,
        barPercent: Math.round((r.avg / highest) * 100),
    }));
});

const cheapestMonthlyPoint = computed(() => {
    if (!monthlyPrices.value.length) return null;
    return [...monthlyPrices.value].sort((a, b) => a.avg_price - b.avg_price)[0];
});

const latestMonthlyPoint = computed(() => {
    if (!monthlyPrices.value.length) return null;
    return monthlyPrices.value[monthlyPrices.value.length - 1];
});

const filteredStocks = computed(() => {
    const q = keyword.value.trim().toLowerCase();
    const list = stocks.value.filter((item) => {
        const matchCat = !selectedCategory.value || item.commodity?.category_id === Number(selectedCategory.value);
        const matchDist = !selectedDistrict.value || item.store?.district === selectedDistrict.value;
        const matchVal = !onlyValidated.value || item.validation_status === 'tervalidasi';
        const matchKey =
            !q ||
            item.commodity?.name.toLowerCase().includes(q) ||
            item.store?.name.toLowerCase().includes(q) ||
            item.store?.district.toLowerCase().includes(q);
        return matchCat && matchDist && matchVal && matchKey;
    });

    if (sortBy.value === 'cheapest') {
        return [...list].sort((a, b) => Number(a.price) - Number(b.price));
    }
    if (sortBy.value === 'stock') {
        return [...list].sort((a, b) => Number(b.stock_qty) - Number(a.stock_qty));
    }
    return list;
});

const filteredStores = computed(() => {
    const q = mapSearchKeyword.value.trim().toLowerCase();
    return stores.value.filter((st) => {
        const matchDist = !mapDistrictFilter.value || st.district === mapDistrictFilter.value;
        const matchKey =
            !q ||
            st.name?.toLowerCase().includes(q) ||
            st.address?.toLowerCase().includes(q) ||
            st.district?.toLowerCase().includes(q);
        return matchDist && matchKey;
    });
});

const totalBasketQty = computed(() => familyBasket.value.reduce((acc, i) => acc + i.qty, 0));
const totalHistoryCount = computed(
    () => orderHistory.value.length + reportHistory.value.length + activityHistory.value.length
);

function getBasketQty(commodityId) {
    const found = familyBasket.value.find((b) => b.commodity_id === commodityId);
    return found ? found.qty : 0;
}

function addToBasket(item) {
    const existing = familyBasket.value.find((b) => b.commodity_id === item.commodity_id);
    if (existing) {
        existing.qty += 1;
    } else {
        familyBasket.value.push({ commodity_id: item.commodity_id, qty: 1 });
    }
    statusMsg.value = `${item.commodity?.name} ditambahkan ke Keranjang Belanja.`;
}

function removeFromBasket(commodityId, name = 'Item') {
    const idx = familyBasket.value.findIndex((b) => b.commodity_id === commodityId);
    if (idx !== -1) {
        familyBasket.value.splice(idx, 1);
        statusMsg.value = `${name} dibatalkan dari Keranjang Belanja.`;
    }
}

function clearBasket() {
    familyBasket.value = [];
    statusMsg.value = 'Seluruh daftar belanja berhasil dibatalkan.';
}

function getHetBadge(price, het) {
    const p = Number(price);
    const h = Number(het);
    if (!h) return { label: 'Normal', cls: 'text-bg-secondary' };
    const pct = (((p - h) / h) * 100).toFixed(1);
    if (p < h) return { label: `${pct}% (Hemat)`, cls: 'text-bg-success' };
    if (p === h) return { label: 'Sesuai HET', cls: 'text-bg-primary' };
    return { label: `+${pct}% (Atas HET)`, cls: 'text-bg-danger' };
}

function openContactSeller(payload) {
    const fullStore = stores.value.find((s) => s.id === payload.store_id) || {};
    contactModal.value = {
        store_id: payload.store_id,
        store_name: payload.store_name || fullStore.name || 'Toko Sembako Palopo',
        district: payload.district || fullStore.district || 'Palopo',
        phone: fullStore.phone || '081241112201',
        operating_hours: fullStore.operating_hours || '07:30 - 21:00 WITA',
    };

    inquiryForm.value = {
        buyer_name: user.value?.name || '',
        buyer_phone: '',
        delivery_method: payload.delivery_method || 'Ambil Sendiri di Toko',
        payment_method: payload.payment_method || 'Tunai di Toko / COD',
        items_summary: payload.items_summary || '',
        total_estimate: payload.total_estimate || 0,
        notes: '',
    };
}

const whatsappOrderPreviewUrl = computed(() => {
    if (!contactModal.value) return '#';
    const text =
        `Halo *${contactModal.value.store_name}* (SIPASEM Kota Palopo),\n` +
        `Saya *${inquiryForm.value.buyer_name || 'Warga Palopo'}* ingin memesan:\n` +
        `• Barang: ${inquiryForm.value.items_summary || 'Tanya stok sembako'}\n` +
        `• Pengambilan: ${inquiryForm.value.delivery_method}\n` +
        `• Pembayaran: ${inquiryForm.value.payment_method}\n` +
        (inquiryForm.value.total_estimate > 0 ? `• Estimasi Total: ${formatRupiah(inquiryForm.value.total_estimate)}\n` : '') +
        (inquiryForm.value.notes ? `• Catatan: ${inquiryForm.value.notes}\n` : '') +
        `Terima kasih.`;
    return toWhatsappUrl(contactModal.value.phone, text);
});

function logWhatsappOrder() {
    if (!contactModal.value) return;
    orderHistory.value.unshift({
        id: Date.now(),
        store_id: contactModal.value.store_id,
        store_name: contactModal.value.store_name,
        district: contactModal.value.district,
        phone: contactModal.value.phone,
        items_summary: inquiryForm.value.items_summary || 'Tanya ketersediaan stok sembako',
        delivery_method: inquiryForm.value.delivery_method,
        payment_method: inquiryForm.value.payment_method,
        total_estimate: inquiryForm.value.total_estimate,
        channel: 'WhatsApp',
        status: 'Terkirim ke WA Toko',
        created_at: new Date().toLocaleString('id-ID'),
    });
    saveHistoryStorage();
}

async function submitWebInquiry() {
    if (!contactModal.value) return;
    busy.value = true;
    try {
        const res = await api.post('/inquiries', {
            store_id: contactModal.value.store_id,
            ...inquiryForm.value,
        });
        orderHistory.value.unshift({
            id: Date.now(),
            store_id: contactModal.value.store_id,
            store_name: contactModal.value.store_name,
            district: contactModal.value.district,
            phone: contactModal.value.phone,
            items_summary: inquiryForm.value.items_summary,
            delivery_method: inquiryForm.value.delivery_method,
            payment_method: inquiryForm.value.payment_method,
            total_estimate: inquiryForm.value.total_estimate,
            channel: 'Web SIPASEM',
            status: 'Menunggu Konfirmasi Toko',
            created_at: new Date().toLocaleString('id-ID'),
        });
        saveHistoryStorage();
        statusMsg.value = res.data.message || 'Pesanan berhasil dikirim & tercatat di Riwayat!';
        contactModal.value = null;
    } catch (err) {
        errorMsg.value = err.response?.data?.message || 'Gagal mengirim pesan pembelian ke toko.';
    } finally {
        busy.value = false;
    }
}

// PEMUAT LEAFLET OTOMATIS UNTUK PETA REAL-TIME & PEMILIH LOKASI TOKO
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

// 1. PETA UTAMA SEBARAN TOKO PALOPO
async function renderRealtimeMap() {
    await nextTick();
    await new Promise((r) => setTimeout(r, 120));

    const container = document.getElementById('palopo-realtime-map');
    if (!container) return;

    try {
        mapLoadError.value = false;
        const L = await ensureLeafletLoaded();

        if (leafletMap) {
            leafletMap.remove();
            leafletMap = null;
        }

        leafletMap = L.map('palopo-realtime-map').setView([userCoords.value.lat, userCoords.value.lng], 13);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap • Peta Real-Time SIPASEM Palopo',
        }).addTo(leafletMap);

        L.circleMarker([userCoords.value.lat, userCoords.value.lng], {
            radius: 10,
            fillColor: '#dc2626',
            color: '#ffffff',
            weight: 3,
            fillOpacity: 0.95,
        })
            .addTo(leafletMap)
            .bindPopup(`<strong>Posisi Anda Saat Ini</strong><br/>${userCoords.value.label}`)
            .openPopup();

        stores.value.forEach((st) => {
            if (st.latitude && st.longitude) {
                const marker = L.marker([Number(st.latitude), Number(st.longitude)])
                    .addTo(leafletMap)
                    .bindPopup(
                        `<strong>${st.name}</strong><br/>` +
                            `Kec. ${st.district} (${st.distance_km} km)<br/>` +
                            `<small>${st.address}</small><br/>` +
                            `<a href="${st.google_maps_route_url}" target="_blank">Buka Rute Google Maps</a>`
                    );
                storeMarkersMap[st.id] = marker;
            }
        });

        setTimeout(() => {
            if (leafletMap) leafletMap.invalidateSize();
        }, 250);
    } catch {
        mapLoadError.value = true;
    }
}

function focusStoreOnMap(st) {
    if (!st.latitude || !st.longitude) return;
    if (leafletMap) {
        leafletMap.setView([Number(st.latitude), Number(st.longitude)], 16);
        if (storeMarkersMap[st.id]) {
            storeMarkersMap[st.id].openPopup();
        }
        document.getElementById('palopo-realtime-map')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
}

// 2. PETA PEMILIH TITIK LOKASI TOKO
async function renderStorePickerMap(containerId = 'store-picker-map') {
    await nextTick();
    await new Promise((r) => setTimeout(r, 150));

    const container = document.getElementById(containerId);
    if (!container) return;

    try {
        const L = await ensureLeafletLoaded();

        if (storePickerMap) {
            storePickerMap.remove();
            storePickerMap = null;
        }

        const lat = Number(storeProfileForm.value.latitude) || -2.9925;
        const lng = Number(storeProfileForm.value.longitude) || 120.1969;

        storePickerMap = L.map(containerId).setView([lat, lng], 15);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap • Klik Peta atau Geser Pin Lokasi Toko',
        }).addTo(storePickerMap);

        storePickerMarker = L.marker([lat, lng], { draggable: true })
            .addTo(storePickerMap)
            .bindPopup('Geser pin ini atau klik peta untuk menandai lokasi toko Anda')
            .openPopup();

        storePickerMarker.on('dragend', (e) => {
            const pos = e.target.getLatLng();
            storeProfileForm.value.latitude = Number(pos.lat.toFixed(6));
            storeProfileForm.value.longitude = Number(pos.lng.toFixed(6));
        });

        storePickerMap.on('click', (e) => {
            storeProfileForm.value.latitude = Number(e.latlng.lat.toFixed(6));
            storeProfileForm.value.longitude = Number(e.latlng.lng.toFixed(6));
            storePickerMarker.setLatLng(e.latlng);
        });

        setTimeout(() => {
            if (storePickerMap) storePickerMap.invalidateSize();
        }, 250);
    } catch {
        // Input angka latitude & longitude tetap berfungsi sebagai cadangan
    }
}

function openAddStoreLocationFlow() {
    if (!user.value) {
        showAuthModal.value = true;
        statusMsg.value = 'Silakan daftar sebagai Penjual atau masuk ke akun Anda untuk menambahkan lokasi toko di peta.';
        return;
    }
    if (user.value.role !== 'penjual') {
        errorMsg.value = 'Fitur penambahan titik toko hanya untuk akun Mitra Penjual. Silakan daftar akun Penjual baru jika ingin membuka toko.';
        return;
    }
    showMapLocationModal.value = true;
    renderStorePickerMap('modal-store-picker-map');
}

function syncPickerFromInputs() {
    const lat = Number(storeProfileForm.value.latitude);
    const lng = Number(storeProfileForm.value.longitude);
    if (!Number.isNaN(lat) && !Number.isNaN(lng) && storePickerMap && storePickerMarker) {
        storePickerMap.setView([lat, lng], storePickerMap.getZoom());
        storePickerMarker.setLatLng([lat, lng]);
    }
}

function setStoreGpsNow() {
    if (!navigator.geolocation) {
        errorMsg.value = 'Perangkat Anda tidak mendukung fitur lokasi GPS.';
        return;
    }
    navigator.geolocation.getCurrentPosition(
        (pos) => {
            const lat = Number(pos.coords.latitude.toFixed(6));
            const lng = Number(pos.coords.longitude.toFixed(6));
            storeProfileForm.value.latitude = lat;
            storeProfileForm.value.longitude = lng;

            if (storePickerMap && storePickerMarker) {
                storePickerMap.setView([lat, lng], 16);
                storePickerMarker.setLatLng([lat, lng]);
            }
            statusMsg.value = 'Titik koordinat toko berhasil diambil dari lokasi GPS perangkat Anda!';
        },
        () => {
            errorMsg.value = 'Izin GPS tidak aktif. Silakan klik langsung posisi toko pada peta.';
        }
    );
}

function detectMyLocation() {
    if (!navigator.geolocation) {
        errorMsg.value = 'Perangkat tidak mendukung fitur lokasi GPS.';
        return;
    }
    navigator.geolocation.getCurrentPosition(
        async (pos) => {
            userCoords.value = {
                lat: pos.coords.latitude,
                lng: pos.coords.longitude,
                label: `GPS Real-Time (${pos.coords.latitude.toFixed(4)}, ${pos.coords.longitude.toFixed(4)})`,
            };
            const storeRes = await api.get('/stores', {
                params: { lat: pos.coords.latitude, lng: pos.coords.longitude },
            });
            stores.value = storeRes.data.data;
            statusMsg.value = 'Peta & jarak toko diperbarui secara real-time dari GPS Anda!';
            if (activeTab.value === 'stores') {
                renderRealtimeMap();
            }
        },
        () => {
            errorMsg.value = 'Izin GPS tidak aktif. Menggunakan titik pusat Kota Palopo.';
        }
    );
}

async function loadMonthlyPrices() {
    loadingMonthly.value = true;
    try {
        const res = await api.get('/monthly-prices', {
            params: {
                commodity_id: monthlyCommodityId.value || undefined,
                district: monthlyDistrict.value || undefined,
            },
        });
        monthlyPrices.value = res.data.data || [];
        monthlyMeta.value = {
            commodity: res.data.commodity,
            district: res.data.district || 'Semua Kecamatan',
        };
        if (res.data.commodity && !monthlyCommodityId.value) {
            monthlyCommodityId.value = res.data.commodity.id;
        }
    } catch (err) {
        errorMsg.value = 'Gagal memuat data perbandingan harga bulanan.';
    } finally {
        loadingMonthly.value = false;
    }
}

watch(activeTab, (tab) => {
    if (tab === 'stores') {
        renderRealtimeMap();
    }
    if (tab === 'monthly') {
        loadMonthlyPrices();
    }
    if (tab === 'profile' && user.value?.role === 'penjual') {
        renderStorePickerMap('store-picker-map');
    }
});

async function loadAllData() {
    errorMsg.value = '';
    try {
        const [masterRes, stockRes, storeRes, marketRes, annRes] = await Promise.all([
            api.get('/master-data'),
            api.get('/stocks'),
            api.get('/stores', { params: { lat: userCoords.value.lat, lng: userCoords.value.lng } }),
            api.get('/cheap-markets'),
            api.get('/announcements', { params: { role: user.value?.role || 'all' } }),
        ]);
        categories.value = masterRes.data.categories;
        commodities.value = masterRes.data.commodities;
        if (commodities.value.length && !selectedStatCommodity.value) {
            selectedStatCommodity.value = commodities.value[0].id;
        }
        if (commodities.value.length && !monthlyCommodityId.value) {
            monthlyCommodityId.value = commodities.value[0].id;
        }
        stocks.value = stockRes.data.data;
        stores.value = storeRes.data.data;
        cheapMarkets.value = marketRes.data.data;
        announcements.value = annRes.data.data;

        if (user.value && user.value.role !== 'admin') {
            try {
                const reqStatusRes = await api.get('/profile/admin-request-status');
                adminRequestStatus.value = reqStatusRes.data.data;
            } catch {
                adminRequestStatus.value = null;
            }
        }

        if (user.value?.role === 'penjual') {
            const myStore = stores.value.find((s) => s.id === user.value.store?.id) || user.value.store;
            const savedDraftCoords = JSON.parse(localStorage.getItem('sipasem_last_store_coords') || 'null');
            if (myStore) {
                storeProfileForm.value = {
                    name: myStore.name || '',
                    district: myStore.district || 'Wara',
                    address: myStore.address || '',
                    phone: myStore.phone || '',
                    operating_hours: myStore.operating_hours || '07:30 - 21:00 WITA',
                    delivery_option: myStore.delivery_option || 'Ambil di Toko & Pesan Antar',
                    description: myStore.description || '',
                    latitude: Number(myStore.latitude) || savedDraftCoords?.latitude || -2.9925,
                    longitude: Number(myStore.longitude) || savedDraftCoords?.longitude || 120.1969,
                };
            }
            const inqRes = await api.get('/seller/inquiries');
            sellerInquiries.value = inqRes.data.data;

            if (activeTab.value === 'profile') {
                renderStorePickerMap('store-picker-map');
            }
        }

        if (user.value?.role === 'admin') {
            const [pendRes, contactRes, admReqRes] = await Promise.all([
                api.get('/admin/pending-stores'),
                api.get('/admin/contacts'),
                api.get('/admin/admin-requests'),
            ]);
            pendingStores.value = pendRes.data.data;
            adminContacts.value = contactRes.data.data;
            pendingAdminRequests.value = admReqRes.data.data;
        }

        if (activeTab.value === 'stores') {
            renderRealtimeMap();
        }
        if (activeTab.value === 'monthly') {
            loadMonthlyPrices();
        }
    } catch (err) {
        errorMsg.value = 'Gagal memuat data server: ' + (err.response?.data?.message || err.message);
    }
}

async function checkSession() {
    if (!localStorage.getItem('sipasem_token')) return;
    try {
        const res = await api.get('/me');
        user.value = res.data.data;
    } catch {
        localStorage.removeItem('sipasem_token');
    }
}

async function handleLogout() {
    try {
        await api.post('/logout');
    } finally {
        localStorage.removeItem('sipasem_token');
        user.value = null;
        activeTab.value = 'home';
        isSidebarOpen.value = false;
    }
}

async function submitAdminRequest() {
    busy.value = true;
    errorMsg.value = '';
    try {
        const res = await api.post('/profile/request-admin', adminRequestForm.value);
        statusMsg.value = res.data.message;
        recordActivity('Daftar Admin', 'Mengajukan Pendaftaran Admin Palopo', `Unit: ${adminRequestForm.value.unit_kerja}`);
        await loadAllData();
    } catch (err) {
        errorMsg.value = err.response?.data?.message || 'Gagal mengirim pendaftaran admin.';
    } finally {
        busy.value = false;
    }
}

async function processAdminRequest(id, action) {
    busy.value = true;
    errorMsg.value = '';
    try {
        const res = await api.patch(`/admin/admin-requests/${id}`, { action });
        statusMsg.value = res.data.message;
        recordActivity(
            'ACC Admin',
            action === 'approve' ? 'Menyetujui Pendaftar Admin Baru' : 'Menolak Pendaftar Admin',
            `ID Pengajuan #${id}`
        );
        await loadAllData();
    } catch (err) {
        errorMsg.value = err.response?.data?.message || 'Gagal memproses pendaftaran admin.';
    } finally {
        busy.value = false;
    }
}

async function handleDeleteAccount() {
    if (!confirm('PERINGATAN: Akun Anda akan dihapus permanen. Lanjutkan?')) return;
    busy.value = true;
    errorMsg.value = '';
    try {
        const res = await api.delete('/me', { data: deleteAccountForm.value });
        localStorage.removeItem('sipasem_token');
        user.value = null;
        deleteAccountForm.value = { password: '', confirm_text: '' };
        activeTab.value = 'home';
        statusMsg.value = res.data.message || 'Akun berhasil dihapus.';
    } catch (err) {
        errorMsg.value = err.response?.data?.message || 'Gagal menghapus akun. Periksa kata sandi dan teks konfirmasi.';
    } finally {
        busy.value = false;
    }
}

async function saveSellerStock() {
    busy.value = true;
    try {
        const res = await api.post('/stocks', stockForm.value);
        const comm = commodities.value.find((c) => c.id === Number(stockForm.value.commodity_id));
        recordActivity(
            'Stok Toko',
            `Update Harga ${comm?.name || 'Komoditas'}`,
            `Harga baru: ${formatRupiah(stockForm.value.price)} • Sisa stok: ${stockForm.value.stock_qty} ${comm?.unit || ''}`
        );
        statusMsg.value = res.data.message;
        await loadAllData();
    } catch (err) {
        errorMsg.value = err.response?.data?.message || 'Gagal menyimpan data stok.';
    } finally {
        busy.value = false;
    }
}

async function saveStoreProfile() {
    busy.value = true;
    try {
        const res = await api.put('/seller/store-profile', storeProfileForm.value);
        localStorage.setItem(
            'sipasem_last_store_coords',
            JSON.stringify({
                latitude: storeProfileForm.value.latitude,
                longitude: storeProfileForm.value.longitude,
            })
        );
        recordActivity(
            'Lokasi & Profil Toko',
            `Pengajuan Pin Peta: ${storeProfileForm.value.name}`,
            `Koordinat (${storeProfileForm.value.latitude}, ${storeProfileForm.value.longitude}) • Kec. ${storeProfileForm.value.district}`
        );
        statusMsg.value = res.data.message || 'Profil & titik lokasi toko di peta berhasil diajukan untuk ACC Admin!';
        showMapLocationModal.value = false;
        await loadAllData();
    } catch (err) {
        errorMsg.value = err.response?.data?.message || 'Gagal mengajukan pembaruan profil toko.';
    } finally {
        busy.value = false;
    }
}

async function approveStoreProfile(id, action) {
    busy.value = true;
    try {
        const res = await api.patch(`/admin/stores/${id}/approve`, { action });
        recordActivity(
            'ACC Admin',
            action === 'approve' ? 'Menyetujui Profil & Pin Peta Toko' : 'Menolak Perubahan Toko',
            `ID Toko #${id}`
        );
        statusMsg.value = res.data.message;
        await loadAllData();
    } catch (err) {
        errorMsg.value = err.response?.data?.message || 'Gagal memproses persetujuan toko.';
    } finally {
        busy.value = false;
    }
}

async function sendAdminNotification() {
    busy.value = true;
    try {
        const res = await api.post('/admin/announcements', announceForm.value);
        recordActivity('Pengumuman Admin', announceForm.value.title, `Target: ${announceForm.value.target_role}`);
        statusMsg.value = res.data.message;
        announceForm.value = { title: '', message: '', target_role: 'all', priority: 'info' };
        await loadAllData();
    } catch (err) {
        errorMsg.value = err.response?.data?.message || 'Gagal mengirim notifikasi.';
    } finally {
        busy.value = false;
    }
}

function openReportModal(item) {
    if (!user.value) {
        showAuthModal.value = true;
        return;
    }
    reportTarget.value = item;
    reportForm.value = {
        reported_price: item.price,
        is_stock_available: item.stock_qty > 0,
        notes: '',
    };
}

async function submitPriceReport() {
    if (!reportTarget.value) return;
    busy.value = true;
    try {
        const res = await api.post('/reports', {
            store_stock_id: reportTarget.value.id,
            ...reportForm.value,
        });
        reportHistory.value.unshift({
            id: Date.now(),
            commodity_name: reportTarget.value.commodity?.name,
            unit: reportTarget.value.commodity?.unit,
            store_name: reportTarget.value.store?.name,
            district: reportTarget.value.store?.district,
            reported_price: reportForm.value.reported_price,
            notes: reportForm.value.notes || 'Harga sesuai pantauan lapangan.',
            status: 'Terkirim ke Tim Validasi',
            created_at: new Date().toLocaleString('id-ID'),
        });
        saveHistoryStorage();
        statusMsg.value = res.data.message || 'Laporan harga berhasil dikirim & tersimpan di Riwayat!';
        reportTarget.value = null;
    } catch (err) {
        errorMsg.value = err.response?.data?.message || 'Gagal mengirim laporan harga.';
    } finally {
        busy.value = false;
    }
}

async function handleDeleteMarket(id, title) {
    if (!confirm(`Hapus jadwal acara "${title}"?`)) return;
    busy.value = true;
    try {
        await api.delete(`/cheap-markets/${id}`);
        recordActivity('Pasar Murah', `Menghapus Jadwal: ${title}`, 'Dihapus oleh Admin');
        statusMsg.value = `Acara "${title}" berhasil dihapus.`;
        await loadAllData();
    } catch (err) {
        errorMsg.value = err.response?.data?.message || 'Gagal menghapus acara pasar murah.';
    } finally {
        busy.value = false;
    }
}

function clearAllHistory() {
    if (!confirm('Hapus seluruh catatan riwayat lokal di perangkat ini?')) return;
    orderHistory.value = [];
    reportHistory.value = [];
    activityHistory.value = [];
    saveHistoryStorage();
    statusMsg.value = 'Seluruh catatan riwayat berhasil dibersihkan.';
}

function printMonthlyReport() {
    window.print();
}

onMounted(async () => {
    applyThemeAttributes();
    await checkSession();
    await loadAllData();
});
</script>

<template>
    <div class="app-painted-shell" :class="[roleThemeClass, { 'large-text-mode': settings.largeText }]">
        <!-- BILAH ATAS SLOGAN RESMI & AKSES CEPAT -->
        <div class="slogan-topbar py-1 px-3">
            <div class="container-xl d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="fw-semibold">
                    "Buat waktu seefisien mungkin karena waktu adalah uang, uangnya? Buat belanja!"
                </span>
                <div class="d-flex align-items-center gap-2">
                    <button
                        type="button"
                        class="btn btn-sm btn-light py-0 px-2 fw-bold"
                        @click="settings.darkMode = !settings.darkMode"
                    >
                        {{ settings.darkMode ? 'Mode Terang' : 'Mode Gelap' }}
                    </button>
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-light py-0 px-2"
                        @click="settings.largeText = !settings.largeText"
                    >
                        {{ settings.largeText ? 'Huruf Normal' : 'Huruf Besar' }}
                    </button>
                </div>
            </div>
        </div>

        <!-- NAVBAR UTAMA: TOMBOL MENU DI SEBELAH KIRI (SEPERTI GEMINI) -->
        <header class="market-navbar py-2 px-3 sticky-top">
            <div class="container-xl d-flex justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2 gap-md-3">
                    <!-- Tombol Menu Kiri Gaya Gemini -->
                    <button
                        type="button"
                        class="btn btn-outline-secondary rounded-3 px-2.5 py-2 d-flex align-items-center justify-content-center"
                        aria-label="Buka Menu Navigasi"
                        @click="isSidebarOpen = true"
                    >
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
                            <line x1="3" y1="6" x2="21" y2="6" />
                            <line x1="3" y1="12" x2="21" y2="12" />
                            <line x1="3" y1="18" x2="21" y2="18" />
                        </svg>
                    </button>

                    <a class="text-decoration-none d-flex align-items-center gap-2" href="#beranda" @click.prevent="selectMenuTab('home')">
                        <img
                            v-if="hasSipasemLogo"
                            src="/images/sipasem-logo.png"
                            alt="Logo SIPASEM"
                            width="42"
                            height="42"
                            class="rounded-3 bg-white p-1 shadow-sm"
                            @error="hasSipasemLogo = false"
                        />
                        <svg v-else width="40" height="40" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                            <path d="M32 4L56 13V31C56 46.5 45.6 56.8 32 61C18.4 56.8 8 46.5 8 31V13L32 4Z" fill="#0B2E59" stroke="#F59E0B" stroke-width="3"/>
                            <path d="M32 10L50 17V31C50 43.2 42.1 51.6 32 55C21.9 51.6 14 43.2 14 31V17L32 10Z" fill="#0F766E"/>
                            <path d="M32 16C26.5 16 22 20.5 22 26C22 33.5 32 44 32 44C32 44 42 33.5 42 26C42 20.5 37.5 16 32 16Z" fill="#FFFBEB"/>
                            <rect x="25" y="25" width="14" height="9" rx="2" fill="#D97706"/>
                        </svg>
                        <div>
                            <div class="d-flex align-items-center gap-2">
                                <span class="fw-extrabold fs-5 lh-1 brand-title-text">SIPASEM</span>
                                <span class="badge bg-warning text-dark d-none d-sm-inline">{{ roleBadgeInfo.badge }}</span>
                            </div>
                            <small class="text-secondary d-none d-md-block">Sistem Pemetaan Harga &amp; Stok Sembako Palopo</small>
                        </div>
                    </a>
                </div>

                <!-- Akses Cepat Keranjang di Kanan Header -->
                <div class="d-flex align-items-center gap-2">
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-primary fw-semibold"
                        @click="selectMenuTab('calculator')"
                    >
                        Keranjang <span class="badge text-bg-primary ms-1">{{ totalBasketQty }}</span>
                    </button>
                </div>
            </div>
        </header>

                <QuickToolsPanel
    :user="user"
    :stores="stores"
    :commodities="commodities"
    :cart="cart"
/>

        <!-- BACKDROP & DRAWER MENU DARI KIRI KE KANAN (ALA GEMINI) -->
        <div
            v-if="isSidebarOpen"
            class="drawer-backdrop"
            @click="isSidebarOpen = false"
        ></div>

        <aside class="left-drawer" :class="{ open: isSidebarOpen }" aria-label="Menu Navigasi SIPASEM">
            <!-- Header Drawer: Tombol Tutup di Kiri, PROFIL BERADA DI ATAS KANAN -->
            <div class="drawer-header p-3 border-bottom d-flex align-items-center justify-content-between gap-2">
                <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary rounded-3"
                    aria-label="Tutup Menu"
                    @click="isSidebarOpen = false"
                >
                    ✕
                </button>

                <!-- Fitur Profil di Pojok Kanan Atas -->
                <button
                    v-if="user"
                    type="button"
                    class="btn btn-sm btn-role d-flex align-items-center gap-2 ms-auto text-end px-3 py-2 rounded-3"
                    @click="selectMenuTab('profile')"
                >
                    <div>
                        <div class="fw-bold small lh-1">{{ user.name }}</div>
                        <small class="opacity-90" style="font-size: 0.72rem;">Profil ({{ user.role.toUpperCase() }})</small>
                    </div>
                    <span
                        class="rounded-circle bg-white text-dark fw-bold d-inline-flex align-items-center justify-content-center"
                        style="width: 28px; height: 28px;"
                    >
                        {{ user.name.charAt(0).toUpperCase() }}
                    </span>
                </button>

                <button
                    v-else
                    type="button"
                    class="btn btn-sm btn-role ms-auto fw-semibold px-3 py-2 rounded-3"
                    @click="isSidebarOpen = false; showAuthModal = true"
                >
                    Masuk / Profil
                </button>
            </div>

            <!-- Semua Fitur Berjejer Vertikal ke Bawah -->
            <div class="drawer-body p-3 d-flex flex-column gap-1 overflow-y-auto flex-grow-1">
                <small class="text-uppercase fw-bold text-secondary px-2 mb-1" style="font-size: 0.7rem;">
                    Daftar Menu &amp; Fitur
                </small>

                <button type="button" class="drawer-menu-item" :class="{ active: activeTab === 'home' }" @click="selectMenuTab('home')">
                    <span>🏠</span>
                    <span>Beranda &amp; Statistik</span>
                </button>

                <button type="button" class="drawer-menu-item" :class="{ active: activeTab === 'monthly' }" @click="selectMenuTab('monthly')">
                    <span>📈</span>
                    <span class="flex-grow-1 text-start">Perbandingan Harga Bulanan</span>
                    <span class="badge bg-warning text-dark">Baru</span>
                </button>

                <button type="button" class="drawer-menu-item" :class="{ active: activeTab === 'stocks' }" @click="selectMenuTab('stocks')">
                    <span>🛒</span>
                    <span>Belanja &amp; Harga Sembako</span>
                </button>

                <button type="button" class="drawer-menu-item" :class="{ active: activeTab === 'stores' }" @click="selectMenuTab('stores')">
                    <span>📍</span>
                    <span>Peta &amp; Profil Toko</span>
                </button>

                <button type="button" class="drawer-menu-item" :class="{ active: activeTab === 'calculator' }" @click="selectMenuTab('calculator')">
                    <span>🧮</span>
                    <span class="flex-grow-1 text-start">Keranjang &amp; Kalkulator</span>
                    <span class="badge text-bg-primary">{{ totalBasketQty }}</span>
                </button>

                <button type="button" class="drawer-menu-item" :class="{ active: activeTab === 'history' }" @click="selectMenuTab('history')">
                    <span>🧾</span>
                    <span class="flex-grow-1 text-start">Riwayat Transaksi</span>
                    <span v-if="totalHistoryCount > 0" class="badge text-bg-secondary">{{ totalHistoryCount }}</span>
                </button>

                <button type="button" class="drawer-menu-item" :class="{ active: activeTab === 'markets' }" @click="selectMenuTab('markets')">
                    <span>🏪</span>
                    <span>Pasar Murah &amp; Info</span>
                </button>

                <button type="button" class="drawer-menu-item" :class="{ active: activeTab === 'about' }" @click="selectMenuTab('about')">
                    <span>ℹ️</span>
                    <span>Tentang Web</span>
                </button>

                <button type="button" class="drawer-menu-item" :class="{ active: activeTab === 'settings' }" @click="selectMenuTab('settings')">
                    <span>⚙️</span>
                    <span>Settings &amp; Mode Gelap</span>
                </button>

                <hr class="my-2" />

                <button
                    v-if="user"
                    type="button"
                    class="drawer-menu-item"
                    :class="{ active: activeTab === 'profile' }"
                    @click="selectMenuTab('profile')"
                >
                    <span>👤</span>
                    <span>Profil, Daftar Admin &amp; Hapus Akun</span>
                </button>

                <button
                    v-if="user"
                    type="button"
                    class="drawer-menu-item text-danger mt-auto"
                    @click="handleLogout"
                >
                    <span>🚪</span>
                    <span>Keluar dari Akun</span>
                </button>
            </div>
        </aside>

        <main class="container-xl py-4 main-wrapper" id="beranda">
            <!-- BANNER UTAMA -->
            <section class="market-hero p-4 p-md-5 mb-4">
                <div class="row align-items-center g-4">
                    <div class="col-12 col-lg-8">
                        <span class="badge bg-warning text-dark fw-bold px-3 py-2 mb-2">
                            {{ roleBadgeInfo.title.toUpperCase() }}
                        </span>
                        <h1 class="h2 fw-bold mb-2">
                            "Buat waktu seefisien mungkin karena waktu adalah uang, uangnya? Buat belanja!"
                        </h1>
                        <p class="mb-3 opacity-90">
                            Cek harga sembako tervalidasi di pasar dan toko Kota Palopo, pantau perbandingan harga antarbulan,
                            serta kelola titik lokasi toko di <em>real-time maps</em>.
                        </p>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-warning fw-bold text-dark px-4" @click="activeTab = 'stocks'">
                                Mulai Belanja &amp; Cek Harga
                            </button>
                            <button type="button" class="btn btn-outline-light fw-semibold px-3" @click="activeTab = 'monthly'">
                                Grafik Harga Bulanan
                            </button>
                            <button type="button" class="btn btn-outline-light fw-semibold px-3" @click="activeTab = 'stores'">
                                Peta Toko Real-Time
                            </button>
                        </div>
                    </div>

                    <div class="col-12 col-lg-4">
                        <div class="fun-card p-3">
                            <div class="d-flex justify-content-between py-2 border-bottom">
                                <span class="text-secondary small">Toko Mitra Palopo</span>
                                <strong class="text-primary">{{ stores.length }} Toko Aktif</strong>
                            </div>
                            <div class="d-flex justify-content-between py-2 border-bottom">
                                <span class="text-secondary small">Komoditas Terpantau</span>
                                <strong class="text-success">{{ stocks.length }} Data Harga</strong>
                            </div>
                            <div class="d-flex justify-content-between pt-2">
                                <span class="text-secondary small">Catatan Riwayat Anda</span>
                                <strong>{{ totalHistoryCount }} Catatan</strong>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- NOTIFIKASI STATUS -->
            <div v-if="statusMsg" class="alert alert-success py-2 small d-flex justify-content-between align-items-center">
                <span>{{ statusMsg }}</span>
                <button type="button" class="btn-close btn-sm" @click="statusMsg = ''"></button>
            </div>
            <div v-if="errorMsg" class="alert alert-danger py-2 small d-flex justify-content-between align-items-center">
                <span>{{ errorMsg }}</span>
                <button type="button" class="btn-close btn-sm" @click="errorMsg = ''"></button>
            </div>

            <!-- TAB 1: BERANDA & INDIKATOR HARGA -->
            <section v-if="activeTab === 'home'">
                <div class="row g-3 mb-4">
                    <div v-for="c in commoditySummaries" :key="c.id" class="col-12 col-sm-6 col-lg-3">
                        <article class="fun-card p-3 h-100 d-flex flex-column">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <span class="badge text-bg-light border">{{ c.unit }}</span>
                                <span class="badge" :class="c.diffPercent <= 0 ? 'text-bg-success' : 'text-bg-danger'">
                                    {{ c.diffPercent > 0 ? `+${c.diffPercent}%` : `${c.diffPercent}%` }} HET
                                </span>
                            </div>
                            <h2 class="h6 fw-bold mb-1">{{ c.name }}</h2>
                            <div class="fs-4 fw-bold text-primary mb-2">{{ formatRupiah(c.avgPrice) }}</div>
                            <div class="small text-secondary border-top pt-2 mt-auto">
                                <div class="d-flex justify-content-between">
                                    <span>Acuan HET:</span>
                                    <strong>{{ formatRupiah(c.het_price) }}</strong>
                                </div>
                                <div class="d-flex justify-content-between">
                                    <span>Rentang Harga:</span>
                                    <span>{{ formatRupiah(c.minPrice) }} – {{ formatRupiah(c.maxPrice) }}</span>
                                </div>
                            </div>
                        </article>
                    </div>
                </div>

                <!-- Grafik Disparitas Harga Antar Kecamatan Palopo -->
                <div class="fun-card p-3 p-md-4 mb-4">
                    <div class="row align-items-center g-2 mb-3 pb-2 border-bottom">
                        <div class="col-12 col-md-7">
                            <h3 class="h5 fw-bold mb-1">Perbandingan Harga Antar-Kecamatan Palopo</h3>
                            <p class="small text-secondary mb-0">
                                Hemat waktu &amp; uang dengan melihat wilayah dengan harga terbaik hari ini.
                            </p>
                        </div>
                        <div class="col-12 col-md-5">
                            <select v-model="selectedStatCommodity" class="form-select">
                                <option v-for="c in commodities" :key="c.id" :value="c.id">
                                    {{ c.name }} (per {{ c.unit }})
                                </option>
                            </select>
                        </div>
                    </div>

                    <div v-if="districtComparison.length > 0" class="d-grid gap-3">
                        <div v-for="row in districtComparison" :key="row.district">
                            <div class="d-flex justify-content-between small mb-1">
                                <span class="fw-semibold">Kecamatan {{ row.district }} ({{ row.count }} toko)</span>
                                <strong class="text-primary">{{ formatRupiah(row.avg) }}</strong>
                            </div>
                            <div class="district-bar-track">
                                <div class="district-bar-fill" :style="{ width: row.barPercent + '%' }"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Galeri Ilustrasi Suasana Pasar & Keluarga Palopo -->
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <div class="fun-card p-3 h-100">
                            <h4 class="h6 fw-bold mb-2">Suasana Pasar Tradisional Palopo</h4>
                            <img
                                v-if="hasMarketBg"
                                src="/images/market-bg.jpg"
                                alt="Ilustrasi Pasar Tradisional Palopo"
                                class="img-fluid rounded-3 w-100"
                                style="max-height: 240px; object-fit: cover;"
                                @error="hasMarketBg = false"
                            />
                            <div v-else class="p-3 rounded-3 subtle-box small">
                                Simpan gambar pasar tradisional ke <code>public/images/market-bg.jpg</code> agar muncul di sini.
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="fun-card p-3 h-100">
                            <h4 class="h6 fw-bold mb-2">Belanja Hemat Bersama Keluarga</h4>
                            <img
                                v-if="hasFamilyArt"
                                src="/images/family-art.jpg"
                                alt="Ilustrasi Keluarga Berbelanja Sembako"
                                class="img-fluid rounded-3 w-100"
                                style="max-height: 240px; object-fit: cover;"
                                @error="hasFamilyArt = false"
                            />
                            <div v-else class="p-3 rounded-3 subtle-box small">
                                Simpan gambar keluarga belanja ke <code>public/images/family-art.jpg</code> agar ilustrasi keluarga tampil di sini.
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- TAB BARU: PERBANDINGAN HARGA DARI BULAN KE BULAN -->
            <section v-if="activeTab === 'monthly'">
                <div class="fun-card p-3 p-md-4 mb-4">
                    <div class="row g-3 align-items-end">
                        <div class="col-12 col-lg-5">
                            <span class="badge bg-warning text-dark fw-bold mb-1">ANALISIS TREN BULANAN PALOPO</span>
                            <h2 class="h4 fw-bold mb-1">Perbandingan Harga Bulan ke Bulan</h2>
                            <p class="small text-secondary mb-0">
                                Pantau perkembangan rata-rata harga sembako 6 bulan terakhir dan perbandingannya terhadap HET.
                            </p>
                        </div>
                        <div class="col-12 col-sm-5 col-lg-3">
                            <label class="form-label small fw-semibold mb-1">Pilih Komoditas</label>
                            <select v-model="monthlyCommodityId" class="form-select" @change="loadMonthlyPrices">
                                <option v-for="c in commodities" :key="c.id" :value="c.id">
                                    {{ c.name }} ({{ c.unit }})
                                </option>
                            </select>
                        </div>
                        <div class="col-12 col-sm-4 col-lg-2">
                            <label class="form-label small fw-semibold mb-1">Kecamatan</label>
                            <select v-model="monthlyDistrict" class="form-select" @change="loadMonthlyPrices">
                                <option value="">Semua Kecamatan</option>
                                <option v-for="d in palopoDistricts" :key="d" :value="d">{{ d }}</option>
                            </select>
                        </div>
                        <div class="col-12 col-sm-3 col-lg-2">
                            <button type="button" class="btn btn-outline-primary w-100 fw-semibold" @click="printMonthlyReport">
                                Cetak Laporan
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Kartu Ringkasan Tren Bulanan -->
                <div v-if="latestMonthlyPoint" class="row g-3 mb-4">
                    <div class="col-12 col-md-4">
                        <div class="fun-card p-3 h-100">
                            <small class="text-secondary d-block">Rata-Rata Harga Bulan Ini ({{ latestMonthlyPoint.month_label }})</small>
                            <div class="fs-4 fw-bold text-primary my-1">{{ formatRupiah(latestMonthlyPoint.avg_price) }}</div>
                            <small class="text-secondary">Wilayah: {{ monthlyMeta.district }}</small>
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="fun-card p-3 h-100">
                            <small class="text-secondary d-block">Perubahan vs Bulan Lalu</small>
                            <div
                                class="fs-4 fw-bold my-1"
                                :class="latestMonthlyPoint.diff_prev > 0 ? 'text-danger' : 'text-success'"
                            >
                                {{ latestMonthlyPoint.diff_prev > 0 ? '+' : '' }}{{ formatRupiah(latestMonthlyPoint.diff_prev) }}
                                ({{ latestMonthlyPoint.pct_prev > 0 ? '+' : '' }}{{ latestMonthlyPoint.pct_prev }}%)
                            </div>
                            <small class="text-secondary">
                                {{ latestMonthlyPoint.diff_prev > 0 ? 'Mengalami kenaikan harga' : latestMonthlyPoint.diff_prev < 0 ? 'Harga turun lebih hemat' : 'Harga stabil dari bulan lalu' }}
                            </small>
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="fun-card p-3 h-100">
                            <small class="text-secondary d-block">Bulan Termurah (6 Bulan Terakhir)</small>
                            <div class="fs-4 fw-bold text-success my-1">
                                {{ cheapestMonthlyPoint ? formatRupiah(cheapestMonthlyPoint.avg_price) : '-' }}
                            </div>
                            <small class="text-secondary">Tercatat pada {{ cheapestMonthlyPoint?.month_label }}</small>
                        </div>
                    </div>
                </div>

                <!-- Grafik Batang Perkembangan Harga Bulanan -->
                <div class="fun-card p-3 p-md-4 mb-4">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                        <h3 class="h5 fw-bold mb-0">
                            Grafik Perkembangan: {{ monthlyMeta.commodity?.name || 'Komoditas' }}
                        </h3>
                        <span v-if="monthlyMeta.commodity" class="badge text-bg-primary">
                            Acuan HET: {{ formatRupiah(monthlyMeta.commodity.het_price) }}
                        </span>
                    </div>

                    <div v-if="loadingMonthly" class="text-center py-4 text-secondary">Memuat data bulanan...</div>

                    <div v-else class="row g-3 align-items-end pt-3">
                        <div v-for="m in monthlyPrices" :key="m.month_key" class="col-6 col-sm-4 col-md-2 text-center">
                            <div class="small fw-bold text-primary mb-1">{{ formatRupiah(m.avg_price) }}</div>
                            <div class="monthly-bar-well mx-auto">
                                <div class="monthly-bar-column" :style="{ height: m.bar_percent + '%' }"></div>
                            </div>
                            <div class="small fw-semibold mt-2">{{ m.month_label }}</div>
                        </div>
                    </div>
                </div>

                <!-- Tabel Detail Perbandingan Bulan ke Bulan -->
                <div class="fun-card p-3 p-md-4">
                    <h3 class="h5 fw-bold mb-3">Tabel Perbandingan Harga Antarbulan</h3>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Bulan</th>
                                    <th>Rata-Rata Harga</th>
                                    <th>Rentang Min – Max</th>
                                    <th>Perubahan vs Bulan Lalu</th>
                                    <th>Selisih vs HET</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(m, idx) in monthlyPrices" :key="m.month_key">
                                    <td class="fw-bold">{{ m.month_label }}</td>
                                    <td class="fw-bold text-primary">{{ formatRupiah(m.avg_price) }}</td>
                                    <td class="small text-secondary">
                                        {{ formatRupiah(m.min_price) }} – {{ formatRupiah(m.max_price) }}
                                    </td>
                                    <td>
                                        <span v-if="idx === 0" class="badge text-bg-secondary">Bulan Dasar</span>
                                        <span v-else-if="m.diff_prev > 0" class="badge text-bg-danger">
                                            ▲ +{{ formatRupiah(m.diff_prev) }} (+{{ m.pct_prev }}%)
                                        </span>
                                        <span v-else-if="m.diff_prev < 0" class="badge text-bg-success">
                                            ▼ -{{ formatRupiah(Math.abs(m.diff_prev)) }} ({{ m.pct_prev }}%)
                                        </span>
                                        <span v-else class="badge text-bg-secondary">Stabil (0%)</span>
                                    </td>
                                    <td>
                                        <span class="badge" :class="m.het_diff_pct > 0 ? 'text-bg-danger' : 'text-bg-success'">
                                            {{ m.het_diff_pct > 0 ? `+${m.het_diff_pct}% di atas HET` : `${m.het_diff_pct}% (Aman HET)` }}
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- TAB 2: BELANJA & HARGA SEMBAKO -->
            <section v-if="activeTab === 'stocks'">
                <div class="fun-card p-3 mb-4">
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-md-3">
                            <label class="form-label small fw-semibold mb-1">Cari Barang / Toko</label>
                            <input v-model="keyword" type="search" class="form-control" placeholder="Beras, Minyakita, Telur..." />
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-semibold mb-1">Kecamatan</label>
                            <select v-model="selectedDistrict" class="form-select">
                                <option value="">Semua Kecamatan</option>
                                <option v-for="d in palopoDistricts" :key="d" :value="d">{{ d }}</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Kategori</label>
                            <select v-model="selectedCategory" class="form-select">
                                <option value="">Semua Kategori</option>
                                <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Urutkan</label>
                            <select v-model="sortBy" class="form-select">
                                <option value="cheapest">Harga Termurah</option>
                                <option value="stock">Stok Terbanyak</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <button
                                type="button"
                                class="btn btn-outline-secondary w-100"
                                @click="keyword = ''; selectedDistrict = ''; selectedCategory = ''; onlyValidated = false"
                            >
                                Reset
                            </button>
                        </div>
                    </div>
                </div>

                <div class="row g-3">
                    <div v-for="item in filteredStocks" :key="item.id" class="col-12 col-md-6 col-lg-4">
                        <article class="fun-card p-3 h-100 d-flex flex-column">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <div>
                                    <span class="badge text-bg-light border mb-1">
                                        {{ item.commodity?.category?.name || 'Sembako' }}
                                    </span>
                                    <h2 class="h5 fw-bold mb-0">{{ item.commodity?.name }}</h2>
                                    <small class="text-secondary d-block">
                                        {{ item.store?.name }} • Kec. {{ item.store?.district }}
                                    </small>
                                </div>
                                <span
                                    class="badge"
                                    :class="item.validation_status === 'tervalidasi' ? 'text-bg-success' : 'text-bg-warning'"
                                >
                                    {{ item.validation_status === 'tervalidasi' ? 'Tervalidasi' : 'Menunggu Cek' }}
                                </span>
                            </div>

                            <div class="p-3 rounded-3 subtle-box my-2">
                                <div class="d-flex justify-content-between align-items-baseline">
                                    <span class="fs-4 fw-bold text-primary">{{ formatRupiah(item.price) }}</span>
                                    <span class="small text-secondary">/ {{ item.commodity?.unit }}</span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center small mt-1">
                                    <span class="text-secondary">HET: {{ formatRupiah(item.commodity?.het_price) }}</span>
                                    <span class="badge" :class="getHetBadge(item.price, item.commodity?.het_price).cls">
                                        {{ getHetBadge(item.price, item.commodity?.het_price).label }}
                                    </span>
                                </div>
                            </div>

                            <div class="d-flex justify-content-between small text-secondary mb-3">
                                <span>Sisa Stok:</span>
                                <strong>{{ item.stock_qty }} {{ item.commodity?.unit }}</strong>
                            </div>

                            <div class="mt-auto d-grid gap-2">
                                <button
                                    type="button"
                                    class="btn btn-sm btn-success fw-semibold"
                                    @click="openContactSeller({
                                        store_id: item.store_id,
                                        store_name: item.store?.name,
                                        district: item.store?.district,
                                        items_summary: `${item.commodity?.name} (1 ${item.commodity?.unit})`,
                                        total_estimate: item.price
                                    })"
                                >
                                    Beli / Hubungi Penjual (Web &amp; WA)
                                </button>

                                <div v-if="getBasketQty(item.commodity_id) > 0" class="d-flex gap-2">
                                    <button type="button" class="btn btn-sm btn-role flex-grow-1" @click="addToBasket(item)">
                                        Di Keranjang ({{ getBasketQty(item.commodity_id) }}) • +1
                                    </button>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-danger"
                                        @click="removeFromBasket(item.commodity_id, item.commodity?.name)"
                                    >
                                        Batalkan
                                    </button>
                                </div>
                                <button v-else type="button" class="btn btn-sm btn-outline-primary" @click="addToBasket(item)">
                                    + Masukkan ke Keranjang
                                </button>

                                <button type="button" class="btn btn-sm btn-outline-secondary" @click="openReportModal(item)">
                                    Lapor Harga Lapangan
                                </button>
                            </div>
                        </article>
                    </div>
                </div>
            </section>

            <!-- TAB 3: PEMETAAN REAL-TIME & PROFIL TOKO PALOPO -->
            <section v-if="activeTab === 'stores'">
                <div class="fun-card p-3 mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h2 class="h5 fw-bold mb-0">Pemetaan Real-Time &amp; Profil Toko Palopo</h2>
                        <small class="text-secondary">Titik GPS Anda: {{ userCoords.label }}</small>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-sm btn-success fw-semibold px-3" @click="openAddStoreLocationFlow">
                            + Tambahkan / Atur Lokasi Toko di Map
                        </button>
                        <button type="button" class="btn btn-sm btn-role px-3" @click="detectMyLocation">
                            Deteksi Lokasi GPS Saya
                        </button>
                    </div>
                </div>

                <!-- Filter Pencarian Toko di Peta -->
                <div class="fun-card p-3 mb-3">
                    <div class="row g-2">
                        <div class="col-12 col-md-7">
                            <input
                                v-model="mapSearchKeyword"
                                type="search"
                                class="form-control form-control-sm"
                                placeholder="Cari nama toko atau jalan di Palopo..."
                            />
                        </div>
                        <div class="col-12 col-md-5">
                            <select v-model="mapDistrictFilter" class="form-select form-select-sm">
                                <option value="">Semua Kecamatan Kota Palopo</option>
                                <option v-for="d in palopoDistricts" :key="d" :value="d">Kecamatan {{ d }}</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="fun-card p-2 mb-4">
                    <div
                        v-if="!mapLoadError"
                        id="palopo-realtime-map"
                        style="height: 380px; width: 100%; border-radius: 12px; z-index: 1;"
                    ></div>
                    <iframe
                        v-else
                        title="Peta Kota Palopo"
                        width="100%"
                        height="380"
                        style="border: 0; border-radius: 12px;"
                        src="https://www.openstreetmap.org/export/embed.html?bbox=120.1650%2C-3.0250%2C120.2250%2C-2.9650&layer=mapnik&marker=-2.9925%2C120.1969"
                    ></iframe>
                </div>

                <div class="row g-3">
                    <div v-for="st in filteredStores" :key="st.id" class="col-12 col-md-6">
                        <article class="fun-card p-3 p-md-4 h-100 d-flex flex-column">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <div>
                                    <span class="badge text-bg-light border mb-1 me-1">Kec. {{ st.district }}</span>
                                    <span class="badge text-bg-success mb-1">Profil Terverifikasi</span>
                                    <h3 class="h5 fw-bold mb-0">{{ st.name }}</h3>
                                </div>
                                <span class="badge text-bg-primary fs-6">{{ st.distance_km }} km</span>
                            </div>

                            <p class="small text-secondary mb-2">{{ st.address }}</p>
                            <p v-if="st.description" class="small p-2 rounded-3 subtle-box mb-2">{{ st.description }}</p>

                            <div class="small text-secondary mb-3">
                                <div><strong>Jam Buka:</strong> {{ st.operating_hours || '07:30 - 21:00 WITA' }}</div>
                                <div><strong>Layanan:</strong> {{ st.delivery_option || 'Ambil di Toko & Pesan Antar' }}</div>
                                <div><strong>WhatsApp Toko:</strong> {{ st.phone || '081241112201' }}</div>
                            </div>

                            <div class="mt-auto d-flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    class="btn btn-sm btn-success fw-semibold flex-grow-1"
                                    @click="openContactSeller({ store_id: st.id, store_name: st.name, district: st.district })"
                                >
                                    Hubungi / Pesan ke Toko
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-secondary fw-semibold"
                                    @click="focusStoreOnMap(st)"
                                >
                                    Lihat Pin di Map
                                </button>
                                <a
                                    :href="st.google_maps_route_url"
                                    target="_blank"
                                    rel="noopener"
                                    class="btn btn-sm btn-outline-primary fw-semibold"
                                >
                                    Rute Google Maps
                                </a>
                            </div>
                        </article>
                    </div>
                </div>
            </section>

            <!-- TAB 4: KERANJANG & KALKULATOR BELANJA -->
            <PriceCalculator
                v-if="activeTab === 'calculator'"
                :commodities="commodities"
                :initial-basket="familyBasket"
                @update-basket="familyBasket = $event"
                @clear-basket="clearBasket"
                @contact-store="openContactSeller"
            />

            <!-- TAB 5: RIWAYAT (HISTORY) LENGKAP -->
            <section v-if="activeTab === 'history'">
                <div class="fun-card p-3 p-md-4 mb-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <div>
                            <h2 class="h4 fw-bold mb-1">Riwayat Aktivitas &amp; Transaksi (History)</h2>
                            <p class="small text-secondary mb-0">
                                Seluruh riwayat belanja, pesanan toko, laporan harga warga, dan perubahan pin peta tersimpan otomatis di sini.
                            </p>
                        </div>
                        <button
                            v-if="totalHistoryCount > 0"
                            type="button"
                            class="btn btn-sm btn-outline-danger"
                            @click="clearAllHistory"
                        >
                            Bersihkan Riwayat
                        </button>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="btn btn-sm"
                            :class="historySubTab === 'all' ? 'btn-role' : 'btn-outline-secondary'"
                            @click="historySubTab = 'all'"
                        >
                            Semua ({{ totalHistoryCount }})
                        </button>
                        <button
                            type="button"
                            class="btn btn-sm"
                            :class="historySubTab === 'orders' ? 'btn-role' : 'btn-outline-secondary'"
                            @click="historySubTab = 'orders'"
                        >
                            Riwayat Belanja &amp; Pesanan ({{ orderHistory.length }})
                        </button>
                        <button
                            type="button"
                            class="btn btn-sm"
                            :class="historySubTab === 'reports' ? 'btn-role' : 'btn-outline-secondary'"
                            @click="historySubTab = 'reports'"
                        >
                            Riwayat Laporan Harga ({{ reportHistory.length }})
                        </button>
                        <button
                            type="button"
                            class="btn btn-sm"
                            :class="historySubTab === 'activities' ? 'btn-role' : 'btn-outline-secondary'"
                            @click="historySubTab = 'activities'"
                        >
                            Riwayat Toko &amp; Admin ({{ activityHistory.length }})
                        </button>
                    </div>
                </div>

                <!-- 1. RIWAYAT BELANJA & PESANAN -->
                <div v-if="historySubTab === 'all' || historySubTab === 'orders'" class="mb-4">
                    <h3 class="h6 fw-bold mb-2">Riwayat Belanja &amp; Pemesanan Toko ({{ orderHistory.length }})</h3>
                    <div v-if="orderHistory.length > 0" class="row g-3">
                        <div v-for="ord in orderHistory" :key="ord.id" class="col-12 col-md-6">
                            <div class="fun-card p-3 h-100 d-flex flex-column">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <div>
                                        <span class="badge text-bg-success me-1">{{ ord.channel }}</span>
                                        <span class="badge text-bg-light border">{{ ord.status }}</span>
                                        <h4 class="h6 fw-bold mt-1 mb-0">{{ ord.store_name }} (Kec. {{ ord.district }})</h4>
                                    </div>
                                    <small class="text-secondary">{{ ord.created_at }}</small>
                                </div>
                                <p class="small p-2 rounded-3 subtle-box mb-2">{{ ord.items_summary }}</p>
                                <div class="small text-secondary mb-3">
                                    <div><strong>Metode:</strong> {{ ord.delivery_method }} • {{ ord.payment_method }}</div>
                                    <div v-if="ord.total_estimate > 0">
                                        <strong>Estimasi Total:</strong>
                                        <span class="text-primary fw-bold"> {{ formatRupiah(ord.total_estimate) }}</span>
                                    </div>
                                </div>
                                <div class="mt-auto d-flex gap-2">
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-primary fw-semibold"
                                        @click="openContactSeller({
                                            store_id: ord.store_id,
                                            store_name: ord.store_name,
                                            district: ord.district,
                                            items_summary: ord.items_summary,
                                            total_estimate: ord.total_estimate
                                        })"
                                    >
                                        Pesan Ulang
                                    </button>
                                    <a
                                        :href="toWhatsappUrl(ord.phone, `Halo ${ord.store_name}, saya ingin menindaklanjuti pesanan: ${ord.items_summary}`)"
                                        target="_blank"
                                        class="btn btn-sm btn-success"
                                    >
                                        Follow Up WA
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div v-else class="fun-card p-3 small text-secondary">
                        Belum ada riwayat pesanan belanja. Klik <strong>Beli / Hubungi Penjual</strong> pada daftar sembako untuk mencatat pesanan pertama Anda.
                    </div>
                </div>

                <!-- 2. RIWAYAT LAPORAN HARGA LAPANGAN -->
                <div v-if="historySubTab === 'all' || historySubTab === 'reports'" class="mb-4">
                    <h3 class="h6 fw-bold mb-2">Riwayat Laporan Harga Warga ({{ reportHistory.length }})</h3>
                    <div v-if="reportHistory.length > 0" class="row g-3">
                        <div v-for="rep in reportHistory" :key="rep.id" class="col-12 col-md-6">
                            <div class="fun-card p-3">
                                <div class="d-flex justify-content-between align-items-start mb-1">
                                    <strong>{{ rep.commodity_name }} — {{ rep.store_name }}</strong>
                                    <span class="badge text-bg-primary">{{ rep.status }}</span>
                                </div>
                                <div class="small text-secondary mb-1">
                                    Harga Dilaporkan: <strong>{{ formatRupiah(rep.reported_price) }}</strong> / {{ rep.unit }}
                                </div>
                                <div class="small text-secondary">Catatan: {{ rep.notes }} • <em>{{ rep.created_at }}</em></div>
                            </div>
                        </div>
                    </div>
                    <div v-else class="fun-card p-3 small text-secondary">
                        Belum ada riwayat laporan harga lapangan yang dikirim.
                    </div>
                </div>

                <!-- 3. RIWAYAT AKTIVITAS TOKO & ADMIN -->
                <div v-if="historySubTab === 'all' || historySubTab === 'activities'">
                    <h3 class="h6 fw-bold mb-2">Riwayat Pengaturan Peta Toko, Stok &amp; Admin ({{ activityHistory.length }})</h3>
                    <div v-if="activityHistory.length > 0" class="d-grid gap-2">
                        <div v-for="act in activityHistory" :key="act.id" class="fun-card p-3 d-flex justify-content-between align-items-center gap-2">
                            <div>
                                <span class="badge text-bg-warning text-dark me-2">{{ act.type }}</span>
                                <strong>{{ act.title }}</strong>
                                <div class="small text-secondary">{{ act.detail }}</div>
                            </div>
                            <small class="text-secondary text-end">{{ act.time }}</small>
                        </div>
                    </div>
                    <div v-else class="fun-card p-3 small text-secondary">
                        Belum ada catatan perubahan lokasi toko, stok, maupun persetujuan admin.
                    </div>
                </div>
            </section>

            <!-- TAB 6: JADWAL PASAR MURAH & PENGUMUMAN -->
            <section v-if="activeTab === 'markets'">
                <div class="row g-4">
                    <div class="col-12 col-lg-7">
                        <h2 class="h5 fw-bold mb-3">Jadwal Operasi Pasar Murah Kota Palopo</h2>
                        <div class="d-grid gap-3">
                            <article v-for="m in cheapMarkets" :key="m.id" class="fun-card p-4 border-start border-4 border-success">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <span class="badge text-bg-success px-3 py-2">
                                        {{ m.event_date }} • {{ m.operational_hours }}
                                    </span>
                                    <button
                                        v-if="user?.role === 'admin'"
                                        type="button"
                                        class="btn btn-sm btn-outline-danger"
                                        :disabled="busy"
                                        @click="handleDeleteMarket(m.id, m.title)"
                                    >
                                        Hapus Acara
                                    </button>
                                </div>
                                <h3 class="h5 fw-bold mb-1">{{ m.title }}</h3>
                                <p class="fw-semibold small mb-2">{{ m.location_name }} — {{ m.address }}</p>
                                <p class="small text-secondary mb-0">{{ m.description }}</p>
                            </article>
                        </div>
                    </div>

                    <div class="col-12 col-lg-5">
                        <h2 class="h5 fw-bold mb-3">Notifikasi &amp; Pengumuman Resmi</h2>
                        <div class="d-grid gap-3">
                            <div v-for="ann in announcements" :key="ann.id" class="fun-card p-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="badge" :class="ann.priority === 'penting' ? 'text-bg-danger' : 'text-bg-primary'">
                                        {{ ann.target_role === 'all' ? 'SEMUA PENGGUNA' : ann.target_role.toUpperCase() }}
                                    </span>
                                    <small class="text-secondary">{{ ann.sender_name }}</small>
                                </div>
                                <h3 class="h6 fw-bold mb-1">{{ ann.title }}</h3>
                                <p class="small text-secondary mb-0">{{ ann.message }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- TAB 7: PROFIL WEB & UNIVERSITAS MEGA BUANA PALOPO -->
            <section v-if="activeTab === 'about'">
                <div class="fun-card p-4 p-md-5">
                    <div class="row align-items-center g-4">
                        <div class="col-12 col-lg-7">
                            <span class="badge text-bg-warning text-dark fw-bold px-3 py-2 mb-2">
                                PROFIL RESMI PLATFORM SIPASEM
                            </span>
                            <h2 class="h3 fw-bold mb-2">SIPASEM Kota Palopo</h2>
                            <p class="fw-semibold text-primary mb-3">
                                "Buat waktu seefisien mungkin karena waktu adalah uang, uangnya? Buat belanja!"
                            </p>
                            <p class="text-secondary">
                                <strong>SIPASEM</strong> (<em>Sistem Informasi Pemetaan Harga dan Stok Sembako Masyarakat</em>)
                                merupakan proyek aplikasi web yang kami kembangkan untuk membantu <strong>masyarakat Kota Palopo</strong>
                                dan <strong>pedagang sembako lokal</strong> agar kegiatan berbelanja kebutuhan pokok menjadi jauh
                                lebih cepat, hemat, transparan, dan ramah untuk seluruh anggota keluarga termasuk orang tua.
                            </p>

                            <!-- Kartu Identitas Kampus Universitas Mega Buana Palopo -->
                            <div class="p-3 rounded-4 subtle-box d-flex align-items-center gap-3 mt-4">
                                <svg width="64" height="64" viewBox="0 0 80 80" fill="none" xmlns="http://www.w3.org/2000/svg" aria-label="Logo Universitas Mega Buana Palopo">
                                    <circle cx="40" cy="40" r="37" fill="#0B2E59" stroke="#F59E0B" stroke-width="4"/>
                                    <path d="M40 14L62 24V41C62 54.5 52.5 63.5 40 67C27.5 63.5 18 54.5 18 41V24L40 14Z" fill="#1D4ED8" stroke="#FBBF24" stroke-width="2"/>
                                    <path d="M26 36L40 29L54 36L40 43L26 36Z" fill="#FBBF24"/>
                                    <path d="M30 43V50C30 52.5 34.5 55 40 55C45.5 55 50 52.5 50 50V43" stroke="#FFFFFF" stroke-width="2.5" stroke-linecap="round"/>
                                </svg>
                                <div>
                                    <span class="badge text-bg-primary mb-1">PROYEK MAHASISWA INFORMATIKA</span>
                                    <h3 class="h6 fw-bold mb-0">Universitas Mega Buana Palopo</h3>
                                    <small class="text-secondary d-block">
                                        Program Studi Sarjana Informatika • Kota Palopo, Sulawesi Selatan
                                    </small>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 col-lg-5 text-center">
                            <img
                                v-if="hasFamilyArt"
                                src="/images/family-art.jpg"
                                alt="Ilustrasi Keluarga Belanja Sembako SIPASEM"
                                class="img-fluid rounded-4 shadow"
                                @error="hasFamilyArt = false"
                            />
                            <div class="p-3 rounded-4 subtle-box mt-3 text-start small">
                                <strong>3 Pilar Utama SIPASEM:</strong>
                                <ul class="mb-0 mt-1 ps-3">
                                    <li><strong>Efisiensi Waktu:</strong> Bandingkan harga seluruh toko dari rumah sebelum berangkat.</li>
                                    <li><strong>Peta Real-Time:</strong> Ketahui jarak toko terdekat dari lokasi GPS Anda.</li>
                                    <li><strong>Koneksi Langsung:</strong> Pesan lewat web atau WhatsApp penjual tanpa perantara.</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- TAB 8: MENU SETTINGS -->
            <section v-if="activeTab === 'settings'">
                <div class="fun-card p-4 mx-auto" style="max-width: 720px;">
                    <h2 class="h4 fw-bold mb-1">Pengaturan Tampilan &amp; Kenyamanan (Settings)</h2>
                    <p class="small text-secondary mb-4">
                        Sesuaikan tampilan SIPASEM agar nyaman digunakan oleh orang tua maupun anak muda di semua perangkat.
                    </p>

                    <div class="d-grid gap-3">
                        <div class="p-3 rounded-3 subtle-box d-flex justify-content-between align-items-center">
                            <div>
                                <strong class="d-block">Mode Gelap (Dark Mode)</strong>
                                <small class="text-secondary">Mengurangi silau layar saat membuka web di malam hari.</small>
                            </div>
                            <div class="form-check form-switch fs-4 mb-0">
                                <input id="darkSwitch" v-model="settings.darkMode" class="form-check-input" type="checkbox" />
                            </div>
                        </div>

                        <div class="p-3 rounded-3 subtle-box d-flex justify-content-between align-items-center">
                            <div>
                                <strong class="d-block">Mode Huruf Besar (Ramah Orang Tua)</strong>
                                <small class="text-secondary">Memperbesar ukuran tulisan harga dan tombol agar mudah dibaca.</small>
                            </div>
                            <div class="form-check form-switch fs-4 mb-0">
                                <input id="fontSwitch" v-model="settings.largeText" class="form-check-input" type="checkbox" />
                            </div>
                        </div>

                        <div class="p-3 rounded-3 subtle-box">
                            <label class="form-label fw-bold mb-1">Kecamatan Utama Anda di Palopo</label>
                            <select v-model="settings.defaultDistrict" class="form-select" @change="selectedDistrict = settings.defaultDistrict">
                                <option value="">Tampilkan Semua Kecamatan Palopo</option>
                                <option v-for="d in palopoDistricts" :key="d" :value="d">Kecamatan {{ d }}</option>
                            </select>
                        </div>
                    </div>
                </div>
            </section>

            <!-- TAB 9: RUANG & PROFIL (TERMASUK DAFTAR ADMIN & HAPUS AKUN) -->
            <section v-if="activeTab === 'profile' && user">
                <div class="fun-card p-4 mb-4 border-top border-4" :class="user.role === 'admin' ? 'border-primary' : user.role === 'penjual' ? 'border-success' : 'border-warning'">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <div class="d-flex align-items-center gap-3">
                            <div
                                class="rounded-circle d-flex align-items-center justify-content-center fw-bold text-white fs-3"
                                style="width: 64px; height: 64px; background: var(--role-primary);"
                            >
                                {{ user.name.charAt(0).toUpperCase() }}
                            </div>
                            <div>
                                <span class="badge text-uppercase mb-1" :class="user.role === 'admin' ? 'text-bg-primary' : user.role === 'penjual' ? 'text-bg-success' : 'text-bg-warning'">
                                    Akun {{ user.role }}
                                </span>
                                <h2 class="h4 fw-bold mb-0">{{ user.name }}</h2>
                                <small class="text-secondary">{{ user.email }}</small>
                            </div>
                        </div>

                        <button type="button" class="btn btn-outline-danger fw-semibold" @click="handleLogout">
                            Keluar dari Akun
                        </button>
                    </div>
                </div>

                <!-- 1. TAMPILAN KHUSUS PELANGGAN -->
                <div v-if="user.role === 'masyarakat'" class="row g-4 mb-4">
                    <div class="col-12 col-md-6">
                        <div class="fun-card p-4 h-100">
                            <h3 class="h5 fw-bold mb-2">Profil Belanja Keluarga</h3>
                            <p class="small text-secondary">
                                Status Keanggotaan: <strong>Warga &amp; Kontributor Harga Kota Palopo</strong>
                            </p>
                            <div class="p-3 rounded-3 subtle-box mb-3">
                                <div class="d-flex justify-content-between mb-1">
                                    <span>Barang di Keranjang Aktif:</span>
                                    <strong>{{ totalBasketQty }} Item</strong>
                                </div>
                                <div class="d-flex justify-content-between">
                                    <span>Riwayat Pesanan &amp; Laporan:</span>
                                    <strong>{{ orderHistory.length + reportHistory.length }} Catatan</strong>
                                </div>
                            </div>
                            <button type="button" class="btn btn-role w-100" @click="activeTab = 'history'">
                                Lihat Semua Riwayat Belanja &amp; Laporan
                            </button>
                        </div>
                    </div>

                    <div class="col-12 col-md-6">
                        <div class="fun-card p-4 h-100">
                            <h3 class="h5 fw-bold mb-2">Akses Cepat Pelanggan</h3>
                            <div class="d-grid gap-2">
                                <button type="button" class="btn btn-outline-primary text-start" @click="activeTab = 'stocks'">
                                    1. Cek Harga Sembako Termurah Hari Ini
                                </button>
                                <button type="button" class="btn btn-outline-success text-start" @click="activeTab = 'stores'">
                                    2. Cari Toko Terdekat Lewat Peta Real-Time
                                </button>
                                <button type="button" class="btn btn-outline-secondary text-start" @click="activeTab = 'settings'">
                                    3. Atur Mode Gelap &amp; Ukuran Huruf Orang Tua
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 2. TAMPILAN KHUSUS PENJUAL -->
                <div v-if="user.role === 'penjual'" class="row g-4 mb-4">
                    <div class="col-12 col-lg-7">
                        <div class="fun-card p-4">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h3 class="h5 fw-bold mb-0">Profil &amp; Titik Peta Toko Saya</h3>
                                <span class="badge text-bg-warning">Wajib ACC Admin</span>
                            </div>
                            <form class="row g-3" @submit.prevent="saveStoreProfile">
                                <div class="col-12 col-md-6">
                                    <label class="form-label small fw-semibold">Nama Toko</label>
                                    <input v-model="storeProfileForm.name" type="text" class="form-control" required />
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label small fw-semibold">Nomor WhatsApp Toko</label>
                                    <input v-model="storeProfileForm.phone" type="text" class="form-control" required />
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label small fw-semibold">Kecamatan</label>
                                    <select v-model="storeProfileForm.district" class="form-select">
                                        <option v-for="d in palopoDistricts" :key="d" :value="d">{{ d }}</option>
                                    </select>
                                </div>
                                <div class="col-12 col-md-8">
                                    <label class="form-label small fw-semibold">Alamat Lengkap Toko</label>
                                    <input v-model="storeProfileForm.address" type="text" class="form-control" required />
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label small fw-semibold">Jam Buka</label>
                                    <input v-model="storeProfileForm.operating_hours" type="text" class="form-control" required />
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label small fw-semibold">Layanan Belanja</label>
                                    <select v-model="storeProfileForm.delivery_option" class="form-select">
                                        <option value="Ambil di Toko & Pesan Antar">Ambil di Toko &amp; Pesan Antar</option>
                                        <option value="Ambil di Toko Saja">Ambil di Toko Saja</option>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label small fw-semibold">Deskripsi Toko</label>
                                    <textarea v-model="storeProfileForm.description" class="form-control" rows="2"></textarea>
                                </div>

                                <!-- PEMILIH LOKASI TOKO DI PETA REAL-TIME -->
                                <div class="col-12">
                                    <div class="p-3 rounded-3 subtle-box">
                                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                            <label class="form-label small fw-bold mb-0">
                                                Atur Titik Lokasi Toko di Peta Real-Time (Klik Peta / Geser Pin)
                                            </label>
                                            <button type="button" class="btn btn-sm btn-success fw-semibold" @click="setStoreGpsNow">
                                                Ambil Titik GPS Toko Sekarang
                                            </button>
                                        </div>

                                        <div
                                            id="store-picker-map"
                                            style="height: 260px; width: 100%; border-radius: 10px; border: 1px solid var(--border-color); z-index: 1;"
                                        ></div>

                                        <div class="row g-2 mt-2">
                                            <div class="col-6">
                                                <label class="form-label small text-secondary mb-0">Latitude</label>
                                                <input
                                                    v-model.number="storeProfileForm.latitude"
                                                    type="number"
                                                    step="any"
                                                    class="form-control form-control-sm"
                                                    required
                                                    @change="syncPickerFromInputs"
                                                />
                                            </div>
                                            <div class="col-6">
                                                <label class="form-label small text-secondary mb-0">Longitude</label>
                                                <input
                                                    v-model.number="storeProfileForm.longitude"
                                                    type="number"
                                                    step="any"
                                                    class="form-control form-control-sm"
                                                    required
                                                    @change="syncPickerFromInputs"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-12">
                                    <button type="submit" class="btn btn-role px-4" :disabled="busy">
                                        Simpan Profil &amp; Titik Peta (Ajukan ACC Admin)
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div class="col-12 col-lg-5">
                        <div class="fun-card p-4 mb-4">
                            <h3 class="h5 fw-bold mb-3">Update Harga &amp; Stok Harian</h3>
                            <form class="d-grid gap-2" @submit.prevent="saveSellerStock">
                                <select v-model="stockForm.commodity_id" class="form-select" required>
                                    <option value="">-- Pilih Komoditas --</option>
                                    <option v-for="c in commodities" :key="c.id" :value="c.id">{{ c.name }} ({{ c.unit }})</option>
                                </select>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <input v-model.number="stockForm.price" type="number" min="500" class="form-control" placeholder="Harga (Rp)" required />
                                    </div>
                                    <div class="col-6">
                                        <input v-model.number="stockForm.stock_qty" type="number" min="0" class="form-control" placeholder="Stok" required />
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-success fw-semibold" :disabled="busy">Simpan Stok</button>
                            </form>
                        </div>

                        <div class="fun-card p-4">
                            <h3 class="h5 fw-bold mb-3">Pesanan Pelanggan Masuk ({{ sellerInquiries.length }})</h3>
                            <div v-if="sellerInquiries.length > 0" class="d-grid gap-2">
                                <div v-for="inq in sellerInquiries" :key="inq.id" class="p-3 rounded-3 subtle-box small">
                                    <div class="fw-bold">{{ inq.buyer_name }} ({{ inq.buyer_phone }})</div>
                                    <div class="text-secondary mb-2">{{ inq.items_summary }}</div>
                                    <a
                                        :href="toWhatsappUrl(inq.buyer_phone, `Halo ${inq.buyer_name}, pesanan Anda (${inq.items_summary}) siap kami proses.`)"
                                        target="_blank"
                                        class="btn btn-sm btn-success"
                                    >
                                        Balas WhatsApp Pembeli
                                    </a>
                                </div>
                            </div>
                            <p v-else class="small text-secondary mb-0">Belum ada pesanan baru masuk.</p>
                        </div>
                    </div>
                </div>

                <!-- 3. TAMPILAN KHUSUS ADMIN -->
                <div v-if="user.role === 'admin'" class="row g-4 mb-4">
                    <!-- Persetujuan Pendaftar Admin Baru -->
                    <div class="col-12">
                        <div class="fun-card p-4">
                            <h3 class="h5 fw-bold mb-3">Permohonan Pendaftaran Menjadi Admin ({{ pendingAdminRequests.length }})</h3>
                            <div v-if="pendingAdminRequests.length > 0" class="row g-3">
                                <div v-for="reqItem in pendingAdminRequests" :key="reqItem.id" class="col-12 col-md-6">
                                    <div class="p-3 rounded-3 subtle-box">
                                        <h4 class="h6 fw-bold mb-1">{{ reqItem.name }} ({{ reqItem.email }})</h4>
                                        <p class="small text-secondary mb-1">
                                            Unit: <strong>{{ reqItem.unit_kerja }}</strong> • WA: {{ reqItem.phone }}
                                        </p>
                                        <p class="small mb-2">{{ reqItem.reason }}</p>
                                        <div class="d-flex gap-2">
                                            <button type="button" class="btn btn-sm btn-success" :disabled="busy" @click="processAdminRequest(reqItem.id, 'approve')">
                                                Setujui Jadi Admin
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-danger" :disabled="busy" @click="processAdminRequest(reqItem.id, 'reject')">
                                                Tolak
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <p v-else class="small text-secondary mb-0">Belum ada pengajuan pendaftaran admin baru.</p>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="fun-card p-4">
                            <h3 class="h5 fw-bold mb-3">Antrean ACC Profil &amp; Titik Lokasi Toko ({{ pendingStores.length }})</h3>
                            <div v-if="pendingStores.length > 0" class="row g-3">
                                <div v-for="ps in pendingStores" :key="ps.id" class="col-12 col-md-6">
                                    <div class="p-3 rounded-3 subtle-box">
                                        <h4 class="h6 fw-bold mb-1">{{ ps.pending_changes?.name || ps.name }}</h4>
                                        <p class="small text-secondary mb-1">
                                            Kec. {{ ps.pending_changes?.district }} • WA: {{ ps.pending_changes?.phone }}
                                        </p>
                                        <p v-if="ps.pending_changes?.latitude" class="small text-primary mb-2">
                                            Koordinat Peta: {{ ps.pending_changes.latitude }}, {{ ps.pending_changes.longitude }}
                                        </p>
                                        <div class="d-flex gap-2">
                                            <button type="button" class="btn btn-sm btn-success" @click="approveStoreProfile(ps.id, 'approve')">
                                                ACC Tayang
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-danger" @click="approveStoreProfile(ps.id, 'reject')">
                                                Tolak
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <p v-else class="small text-secondary mb-0">Tidak ada pengajuan perubahan profil toko yang menunggu ACC.</p>
                        </div>
                    </div>

                    <div class="col-12 col-lg-6">
                        <div class="fun-card p-4 h-100">
                            <h3 class="h5 fw-bold mb-3">Kirim Notifikasi ke Penjual / Pelanggan</h3>
                            <form class="d-grid gap-2" @submit.prevent="sendAdminNotification">
                                <input v-model="announceForm.title" type="text" class="form-control" placeholder="Judul Pengumuman" required />
                                <select v-model="announceForm.target_role" class="form-select">
                                    <option value="all">Semua (Penjual &amp; Pelanggan)</option>
                                    <option value="penjual">Khusus Penjual</option>
                                    <option value="masyarakat">Khusus Pelanggan</option>
                                </select>
                                <textarea v-model="announceForm.message" class="form-control" rows="3" placeholder="Isi pesan notifikasi..." required></textarea>
                                <button type="submit" class="btn btn-role" :disabled="busy">Kirim Notifikasi</button>
                            </form>
                        </div>
                    </div>

                    <div class="col-12 col-lg-6">
                        <div class="fun-card p-4 h-100">
                            <h3 class="h5 fw-bold mb-3">Direktori Kontak Penjual &amp; Pelanggan</h3>
                            <div class="table-responsive" style="max-height: 260px;">
                                <table class="table table-sm align-middle mb-0 small">
                                    <thead>
                                        <tr>
                                            <th>Nama</th>
                                            <th>Peran</th>
                                            <th>Hubungi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="c in adminContacts" :key="c.id">
                                            <td>{{ c.name }}</td>
                                            <td><span class="badge text-bg-secondary">{{ c.role }}</span></td>
                                            <td>
                                                <a
                                                    v-if="c.store_phone"
                                                    :href="toWhatsappUrl(c.store_phone, `Halo ${c.name}, pesan dari Admin SIPASEM Palopo.`)"
                                                    target="_blank"
                                                    class="btn btn-sm btn-success py-0 px-2 me-1"
                                                >
                                                    WA
                                                </a>
                                                <a :href="`mailto:${c.email}`" class="btn btn-sm btn-outline-primary py-0 px-2">Email</a>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 4. FITUR DAFTAR MENJADI ADMIN (UNTUK PELANGGAN & PENJUAL) -->
                <div v-if="user.role !== 'admin'" class="fun-card p-4 mb-4">
                    <h3 class="h5 fw-bold mb-1">Daftar Menjadi Admin Palopo</h3>
                    <p class="small text-secondary mb-3">
                        Ajukan akses Admin SIPASEM untuk membantu verifikasi harga HET, validasi toko, dan jadwal pasar murah Kota Palopo.
                    </p>

                    <div v-if="adminRequestStatus?.status === 'pending'" class="alert alert-warning py-2 small mb-3">
                        <strong>Status Pengajuan:</strong> Menunggu verifikasi Admin Palopo (Unit: {{ adminRequestStatus.unit_kerja }}).
                    </div>
                    <div v-else-if="adminRequestStatus?.status === 'rejected'" class="alert alert-danger py-2 small mb-3">
                        Pengajuan sebelumnya ditolak. Silakan lengkapi alasan/unit kerja Anda untuk mengajukan ulang.
                    </div>

                    <form class="row g-3" @submit.prevent="submitAdminRequest">
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold">Unit Kerja / Kelurahan / Kecamatan</label>
                            <input
                                v-model="adminRequestForm.unit_kerja"
                                type="text"
                                class="form-control"
                                placeholder="Contoh: Dinas Perdagangan / Kel. Wara Timur"
                                required
                            />
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold">Nomor WhatsApp Aktif</label>
                            <input
                                v-model="adminRequestForm.phone"
                                type="text"
                                class="form-control"
                                placeholder="Contoh: 0812xxxxxxxx"
                                required
                            />
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Alasan &amp; Tugas Pemantauan</label>
                            <textarea
                                v-model="adminRequestForm.reason"
                                class="form-control"
                                rows="2"
                                placeholder="Jelaskan peran Anda dalam memantau harga atau stok sembako..."
                                required
                            ></textarea>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-role px-4 fw-semibold" :disabled="busy">
                                Kirim Pendaftaran Admin
                            </button>
                        </div>
                    </form>
                </div>

                <!-- 5. FITUR MENGHAPUS AKUN -->
                <div class="fun-card p-4 border border-danger">
                    <h3 class="h5 fw-bold text-danger mb-1">Hapus Akun Saya</h3>
                    <p class="small text-secondary mb-3">
                        Menghapus akun akan menonaktifkan akses login Anda secara permanen. Masukkan kata sandi Anda dan ketik
                        <strong>HAPUS AKUN</strong> untuk melanjutkan.
                    </p>

                    <form class="row g-3 align-items-end" @submit.prevent="handleDeleteAccount">
                        <div class="col-12 col-md-4">
                            <label class="form-label small fw-semibold">Kata Sandi Saat Ini</label>
                            <input
                                v-model="deleteAccountForm.password"
                                type="password"
                                class="form-control"
                                placeholder="Masukkan kata sandi"
                                required
                            />
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label small fw-semibold">Ketik: HAPUS AKUN</label>
                            <input
                                v-model="deleteAccountForm.confirm_text"
                                type="text"
                                class="form-control"
                                placeholder="HAPUS AKUN"
                                required
                            />
                        </div>
                        <div class="col-12 col-md-4">
                            <button type="submit" class="btn btn-danger w-100 fw-semibold" :disabled="busy">
                                Hapus Akun Permanen
                            </button>
                        </div>
                    </form>
                </div>
            </section>
        </main>

        <!-- NAVIGASI BAWAH KHUSUS LAYAR PONSEL -->
        <nav class="mobile-bottom-nav d-md-none" aria-label="Navigasi cepat ponsel">
            <div class="row g-1 text-center">
                <div class="col-3">
                    <button type="button" class="mobile-nav-item" :class="{ active: activeTab === 'stocks' }" @click="activeTab = 'stocks'">
                        Belanja
                    </button>
                </div>
                <div class="col-3">
                    <button type="button" class="mobile-nav-item" :class="{ active: activeTab === 'monthly' }" @click="activeTab = 'monthly'">
                        Bulanan
                    </button>
                </div>
                <div class="col-3">
                    <button type="button" class="mobile-nav-item" :class="{ active: activeTab === 'stores' }" @click="activeTab = 'stores'">
                        Peta Toko
                    </button>
                </div>
                <div class="col-3">
                    <button type="button" class="mobile-nav-item" :class="{ active: activeTab === 'profile' || activeTab === 'settings' }" @click="activeTab = user ? 'profile' : 'settings'">
                        {{ user ? 'Profil' : 'Settings' }}
                    </button>
                </div>
            </div>
        </nav>

        <!-- MODAL ATUR TITIK LOKASI TOKO LANGSUNG DARI TAB PETA -->
        <div v-if="showMapLocationModal" class="modal d-block" tabindex="-1" style="background: rgba(15, 23, 42, 0.65);">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content rounded-4">
                    <div class="modal-header">
                        <h2 class="modal-title h5 fw-bold mb-0">Atur Titik Lokasi Toko di Peta Real-Time</h2>
                        <button type="button" class="btn-close" @click="showMapLocationModal = false"></button>
                    </div>
                    <form @submit.prevent="saveStoreProfile">
                        <div class="modal-body">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <span class="small text-secondary">Klik lokasi toko di peta, geser pin, atau tekan tombol GPS:</span>
                                <button type="button" class="btn btn-sm btn-success fw-semibold" @click="setStoreGpsNow">
                                    Ambil Titik GPS Sekarang
                                </button>
                            </div>
                            <div
                                id="modal-store-picker-map"
                                style="height: 300px; width: 100%; border-radius: 12px; border: 1px solid var(--border-color);"
                            ></div>
                            <div class="row g-2 mt-2">
                                <div class="col-6">
                                    <label class="form-label small fw-semibold mb-0">Latitude</label>
                                    <input v-model.number="storeProfileForm.latitude" type="number" step="any" class="form-control form-control-sm" required />
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold mb-0">Longitude</label>
                                    <input v-model.number="storeProfileForm.longitude" type="number" step="any" class="form-control form-control-sm" required />
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" @click="showMapLocationModal = false">Batal</button>
                            <button type="submit" class="btn btn-role" :disabled="busy">Simpan Titik Peta Toko</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- MODAL BELI & HUBUNGI PENJUAL -->
        <div v-if="contactModal" class="modal d-block" tabindex="-1" style="background: rgba(15, 23, 42, 0.6);">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content rounded-4">
                    <div class="modal-header">
                        <div>
                            <h2 class="modal-title h5 fw-bold mb-0">Beli / Hubungi {{ contactModal.store_name }}</h2>
                            <small class="text-secondary">Kec. {{ contactModal.district }} • {{ contactModal.operating_hours }}</small>
                        </div>
                        <button type="button" class="btn-close" @click="contactModal = null"></button>
                    </div>
                    <form @submit.prevent="submitWebInquiry">
                        <div class="modal-body">
                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="form-label small fw-semibold">Nama Anda</label>
                                    <input v-model="inquiryForm.buyer_name" type="text" class="form-control" required />
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold">No. HP / WA Anda</label>
                                    <input v-model="inquiryForm.buyer_phone" type="text" class="form-control" required />
                                </div>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Daftar Barang</label>
                                <textarea v-model="inquiryForm.items_summary" class="form-control" rows="2" required></textarea>
                            </div>
                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="form-label small fw-semibold">Pengambilan</label>
                                    <select v-model="inquiryForm.delivery_method" class="form-select">
                                        <option value="Ambil Sendiri di Toko">Ambil Sendiri di Toko</option>
                                        <option value="Pesan Antar Kurir Toko">Pesan Antar Kurir Toko</option>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold">Pembayaran</label>
                                    <select v-model="inquiryForm.payment_method" class="form-select">
                                        <option value="Tunai di Toko / COD">Tunai / COD</option>
                                        <option value="Transfer Bank / QRIS">Transfer / QRIS</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer d-flex justify-content-between">
                            <a
                                :href="whatsappOrderPreviewUrl"
                                target="_blank"
                                rel="noopener"
                                class="btn btn-success fw-semibold"
                                @click="logWhatsappOrder"
                            >
                                Hubungi WhatsApp Toko
                            </a>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-outline-secondary" @click="contactModal = null">Tutup</button>
                                <button type="submit" class="btn btn-role" :disabled="busy">Kirim via Web</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- MODAL LAPOR HARGA LAPANGAN -->
        <div v-if="reportTarget" class="modal d-block" tabindex="-1" style="background: rgba(15, 23, 42, 0.6);">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content rounded-4">
                    <div class="modal-header">
                        <h2 class="modal-title h5 fw-bold mb-0">Lapor Harga {{ reportTarget.commodity?.name }}</h2>
                        <button type="button" class="btn-close" @click="reportTarget = null"></button>
                    </div>
                    <form @submit.prevent="submitPriceReport">
                        <div class="modal-body">
                            <p class="small text-secondary mb-2">
                                Toko: <strong>{{ reportTarget.store?.name }}</strong> (Kec. {{ reportTarget.store?.district }})
                            </p>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Harga yang Anda Temukan di Toko (Rp)</label>
                                <input v-model.number="reportForm.reported_price" type="number" min="500" class="form-control" required />
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Catatan Tambahan</label>
                                <textarea v-model="reportForm.notes" class="form-control" rows="2" placeholder="Contoh: Stok beras banyak, harga sesuai spanduk toko."></textarea>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" @click="reportTarget = null">Batal</button>
                            <button type="submit" class="btn btn-role" :disabled="busy">Kirim Laporan</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <AuthModal v-if="showAuthModal" @close="showAuthModal = false" @authenticated="user = $event; loadAllData()" />
        <AppFooter />
    </div>
</template>

<style>
:root,
[data-theme="light"] {
    --bg-page: #f5f2eb;
    --bg-card: #ffffff;
    --bg-subtle: #eef3ef;
    --text-main: #16211c;
    --text-muted: #52615a;
    --border-color: #d7e0db;
    --role-primary: #135d43;
}

[data-theme="dark"] {
    --bg-page: #0b120f;
    --bg-card: #14201b;
    --bg-subtle: #1c2c25;
    --text-main: #f1f5f3;
    --text-muted: #b4c2bb;
    --border-color: #2b3f36;
    --role-primary: #1c8560;
}

.theme-role-admin {
    --role-primary: #1d4ed8;
}

.theme-role-penjual {
    --role-primary: #0f766e;
}

.app-painted-shell {
    min-height: 100vh;
    background-color: var(--bg-page);
    color: var(--text-main);
    transition: background-color 0.2s ease, color 0.2s ease;
}

.large-text-mode {
    font-size: 1.12rem;
}

.slogan-topbar {
    background-color: #135d43;
    color: #ffffff;
    font-size: 0.82rem;
}

.market-navbar {
    background-color: var(--bg-card);
    border-bottom: 1px solid var(--border-color);
    z-index: 1030;
}

.brand-title-text {
    color: var(--text-main);
}

.market-hero {
    background: linear-gradient(135deg, #0b2e59 0%, #135d43 65%, #0f766e 100%);
    color: #ffffff;
    border-radius: 1.25rem;
}

.fun-card {
    background-color: var(--bg-card);
    color: var(--text-main);
    border: 1px solid var(--border-color);
    border-radius: 1rem;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.04);
}

.subtle-box {
    background-color: var(--bg-subtle);
    color: var(--text-main);
    border: 1px solid var(--border-color);
}

.btn-role {
    background-color: var(--role-primary);
    color: #ffffff !important;
    border: none;
}

.btn-role:hover {
    opacity: 0.92;
    color: #ffffff !important;
}

/* DRAWER NAVIGASI KIRI KE KANAN (ALA GEMINI) */
.drawer-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.55);
    z-index: 1040;
}

.left-drawer {
    position: fixed;
    top: 0;
    left: 0;
    bottom: 0;
    width: 310px;
    max-width: 86vw;
    background-color: var(--bg-card);
    color: var(--text-main);
    border-right: 1px solid var(--border-color);
    z-index: 1050;
    display: flex;
    flex-direction: column;
    transform: translateX(-100%);
    transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1);
    box-shadow: 8px 0 30px rgba(0, 0, 0, 0.22);
}

.left-drawer.open {
    transform: translateX(0);
}

.drawer-menu-item {
    display: flex;
    align-items: center;
    gap: 0.7rem;
    width: 100%;
    padding: 0.65rem 0.85rem;
    border: none;
    border-radius: 0.75rem;
    background: transparent;
    color: var(--text-main);
    font-size: 0.92rem;
    font-weight: 500;
    text-align: left;
    transition: background-color 0.15s ease;
}

.drawer-menu-item:hover {
    background-color: var(--bg-subtle);
}

.drawer-menu-item.active {
    background-color: var(--role-primary);
    color: #ffffff !important;
    font-weight: 600;
}

/* GRAFIK BATANG BULANAN & KECAMATAN */
.district-bar-track {
    height: 10px;
    background-color: var(--bg-subtle);
    border-radius: 999px;
    overflow: hidden;
}

.district-bar-fill {
    height: 100%;
    background: linear-gradient(90deg, #135d43, #10b981);
    border-radius: 999px;
}

.monthly-bar-well {
    width: 48px;
    height: 140px;
    background-color: var(--bg-subtle);
    border-radius: 0.75rem;
    padding: 4px;
    display: flex;
    align-items: flex-end;
}

.monthly-bar-column {
    width: 100%;
    background: linear-gradient(180deg, #10b981 0%, #135d43 100%);
    border-radius: 0.5rem;
    transition: height 0.35s ease;
}

/* PERBAIKAN KONTRAS TEKS, INPUT, TABEL & MODAL DI MODE GELAP */
[data-theme="dark"] .text-dark {
    color: #f1f5f3 !important;
}

[data-theme="dark"] .text-secondary,
[data-theme="dark"] .text-muted {
    color: #b4c2bb !important;
}

[data-theme="dark"] .text-primary {
    color: #60a5fa !important;
}

[data-theme="dark"] .text-success {
    color: #34d399 !important;
}

[data-theme="dark"] .text-danger {
    color: #f87171 !important;
}

[data-theme="dark"] .text-bg-light,
[data-theme="dark"] .bg-light,
[data-theme="dark"] .bg-white {
    background-color: #21342c !important;
    color: #f1f5f3 !important;
    border-color: #344e43 !important;
}

[data-theme="dark"] .btn-outline-secondary,
[data-theme="dark"] .btn-outline-dark {
    color: #e2e8f0 !important;
    border-color: #3a5247 !important;
}

[data-theme="dark"] .btn-outline-secondary:hover,
[data-theme="dark"] .btn-outline-dark:hover {
    background-color: #23362e !important;
    color: #ffffff !important;
}

[data-theme="dark"] .form-control,
[data-theme="dark"] .form-select {
    background-color: #101915 !important;
    color: #f1f5f3 !important;
    border-color: #344e43 !important;
}

[data-theme="dark"] .form-control::placeholder {
    color: #8fa399 !important;
}

[data-theme="dark"] .modal-content,
[data-theme="dark"] .modal-header,
[data-theme="dark"] .modal-footer {
    background-color: #14201b !important;
    color: #f1f5f3 !important;
    border-color: #2b3f36 !important;
}

[data-theme="dark"] .btn-close {
    filter: invert(1) grayscale(100%) brightness(200%);
}

[data-theme="dark"] .table {
    --bs-table-bg: transparent;
    --bs-table-color: #f1f5f3;
    --bs-table-border-color: #2b3f36;
    color: #f1f5f3 !important;
}

.mobile-bottom-nav {
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    background-color: var(--bg-card);
    border-top: 1px solid var(--border-color);
    padding: 0.4rem;
    z-index: 1030;
}

.mobile-nav-item {
    width: 100%;
    border: none;
    background: transparent;
    color: var(--text-main);
    font-size: 0.78rem;
    font-weight: 600;
    padding: 0.45rem 0.2rem;
    border-radius: 0.6rem;
}

.mobile-nav-item.active {
    background-color: var(--role-primary);
    color: #ffffff !important;
}
</style>