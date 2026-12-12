# Logbook Pengerjaan Proyek & Log Penggunaan AI — Kelompok 3

* **Aplikasi:** SIPASEM (Sistem Informasi Pemetaan Harga dan Stok Sembako Masyarakat Kota Palopo)
* **Mata Kuliah:** Pengembangan Web (Dosen: Abdul Malik)
* **Institusi:** Program Studi Sarjana Informatika, Universitas Mega Buana Palopo

---

## A. Logbook Kontribusi Anggota Kelompok

| Tahap / Milestone | Tanggal | Anggota Pelaksana | NIM | Branch Git | Aktivitas & Hasil Kerja | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **1. Desain DB & Seeder** | 15–22 Nov 2026 | Afriyani Putri | `IK2511048` | `feat/database-schema` | Perancangan ERD, pembuatan migrasi 10 tabel utama, relasi model Eloquent, dan seeder data harga/toko 8 kecamatan Kota Palopo | Selesai |
| **2. Autentikasi & Keamanan** | 23–30 Nov 2026 | Nur Afiah | `IK2511047` | `feat/auth-security` | Implementasi Laravel Sanctum, pembagian hak akses (`admin`, `penjual`, `masyarakat`), pencabutan sesi perangkat lain, dan rotasi token sandi | Selesai |
| **3. Validasi HET & Pasar Murah** | 01–05 Des 2026 | Nurhaerunnisa | `IK2511017` | `feat/validation-markets` | Pembuatan modul validasi harga terhadap HET, fitur laporan harga lapangan warga, pengelolaan jadwal pasar murah, dan *Anomaly Guard* | Selesai |
| **4. Back-End API & Integrasi Vue 3** | 06–10 Des 2026 | Muhammad Fathir | `IK2511019` | `feat/backend-integration` | Pengembangan REST API utama, integrasi peta *real-time* Leaflet & GPS, kalkulator keranjang hemat, perbandingan harga bulanan, dan integrasi komponen Vue 3 | Selesai |
| **5. QA Testing, Postman & UI** | 11–12 Des 2026 | Sintha Lestari Sasa | `IK2511034` | `feat/qa-ui-layout` | Penyusunan `SipasemFeatureTest` & `SipasemUnitTest`, pengujian skenario sukses/gagal via Postman Collection, penyempurnaan responsivitas mobile, mode gelap, dan huruf besar | Selesai |

---

## B. Log Penggunaan AI Coding Assistant

Sesuai ketentuan transparansi akademik pada modul Pengembangan Web, berikut catatan pemanfaatan AI selama tahap pengembangan proyek (dan tidak digunakan pada sesi asesmen individu):

| No | Area Pengerjaan | Peran AI Coding Assistant | Verifikasi & Modifikasi Mandiri oleh Tim |
| :--- | :--- | :--- | :--- |
| 1 | **Struktur Komponen Vue 3 & Kalkulator** | Membantu menyusun kerangka awal komponen `QuickToolsPanel.vue` dan logika perbandingan estimasi harga keranjang antar-toko. | Tim menyesuaikan variabel *state* (`familyBasket`, `stores`, `commodities`), warna tema gelap `[data-theme="dark"]`, serta format pesan WhatsApp toko Palopo. |
| 2 | **Validasi Anomaly Guard & Audit Trail** | Memberikan referensi struktur kontroler `SipasemEnhancementController.php` untuk pengecekan deviasi harga HET dan pencatatan log JSONL. | Tim menyesuaikan ambang batas kewajaran HET sesuai komoditas sembako Palopo dan menguji penolakan HTTP `422` lewat Postman. |
| 3 | **Debugging Integrasi Build & Git** | Membantu menelusuri penyebab pesan `Unauthenticated.` pada interceptor Axios dan urutan perintah build aset Vite (`npm run build`). | Tim melakukan pengujian langsung pada browser dengan 3 akun berbeda serta memverifikasi token tersimpan normal di `localStorage`. |
| 4 | **Dokumentasi Teknis & ERD** | Membantu memformat struktur `README.md`, diagram Mermaid ERD, dan template koleksi Postman. | Seluruh nama tabel, atribut, endpoint API, dan data anggota kelompok diperiksa ulang agar cocok 100% dengan kode sumber aplikasi. |