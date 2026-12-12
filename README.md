# SIPASEM — Sistem Informasi Pemetaan Harga dan Stok Sembako Masyarakat Kota Palopo

> **"Buat waktu seefisien mungkin karena waktu adalah uang, uangnya? Buat belanja!"**

**SIPASEM** adalah aplikasi web *full-stack* untuk memantau harga dan ketersediaan bahan pokok (sembako) secara *real-time* di seluruh kecamatan Kota Palopo. Aplikasi ini dirancang ramah bagi seluruh anggota keluarga (dilengkapi mode huruf besar dan mode gelap), menghubungkan pembeli langsung dengan pedagang lokal melalui peta interaktif dan WhatsApp, serta membantu pengawasan Harga Eceran Tertinggi (HET).

---

## Identitas Mata Kuliah & Kelompok 3

* **Mata Kuliah:** Pengembangan Web
* **Dosen Pengampu:** Abdul Malik
* **Program Studi:** Sarjana Informatika — Universitas Mega Buana Palopo
* **Repository GitHub:** [https://github.com/xmgxountervfp306-coder/sipasem-palopo](https://github.com/xmgxountervfp306-coder/sipasem-palopo)

| No | Nama Mahasiswa | NIM | Peran dalam Tim | Branch Git | Tanggung Jawab Utama |
| :--- | :--- | :--- | :--- | :--- | :--- |
| 1 | **Afriyani Putri** | `IK2511048` | Koordinator & Lead DB | `feat/database-schema` | Desain ERD, migrasi database, seeder data Palopo, dan relasi Eloquent |
| 2 | **Muhammad Fathir** | `IK2511019` | Lead Back-End & Integrasi | `feat/backend-integration` | Arsitektur REST API, peta *real-time* Leaflet, kalkulator keranjang hemat, integrasi Vue 3 |
| 3 | **Nur Afiah** | `IK2511047` | Lead Auth & Security | `feat/auth-security` | Autentikasi Laravel Sanctum, manajemen *role*, rotasi token, pencabutan sesi perangkat |
| 4 | **Nurhaerunnisa** | `IK2511017` | Lead Validasi & Pasar Murah | `feat/validation-markets` | Validasi HET, *Anomaly Guard*, laporan harga warga, jadwal operasi pasar murah |
| 5 | **Sintha Lestari Sasa** | `IK2511034` | Lead QA, API & UI Layout | `feat/qa-ui-layout` | Pengujian otomatis PHPUnit, Postman Collection, responsivitas UI, mode gelap & aksesibilitas |

---

## Teknologi yang Digunakan

* **Back-End:** PHP 8.2+, Laravel 12, Laravel Sanctum (Token-Based Authentication & Role Abilities), SQLite/MySQL
* **Front-End:** Vue 3 (`<script setup>`), Vite, Bootstrap 5.3, Axios (dengan *request/response interceptors*)
* **Pemetaan & Integrasi:** Leaflet.js + OpenStreetMap, Geolocation GPS API, Deep-Link Google Maps & WhatsApp API
* **Pengujian & Dokumentasi:** PHPUnit (`Feature` & `Unit` Test), Postman Collection v2.1

---

## Fitur Utama Sistem

1. **Multi-Role Access Control (`masyarakat`, `penjual`, `admin`):**
   * **Masyarakat / Warga:** Cek perbandingan harga antar-toko dan antar-kecamatan, grafik tren harga 6 bulan terakhir, kalkulator keranjang belanja paling hemat, rute Google Maps, pesan langsung ke penjual via Web/WhatsApp, serta lapor harga lapangan.
   * **Mitra Penjual:** Kelola profil toko, tandai koordinat toko langsung di peta interaktif, perbarui harga & stok harian, serta terima pesanan pelanggan.
   * **Admin Palopo:** Validasi (ACC) profil & titik peta toko baru, kelola pengajuan admin baru, publikasi jadwal operasi pasar murah, kirim pengumuman resmi, pantau *Audit Trail*, dan ekspor laporan CSV.
2. **Anomaly Guard & Keamanan Server:**
   * Pemblokiran otomatis input harga tidak wajar yang menyimpang ekstrem dari HET, pembatasan percobaan login (*rate limiting*), pencabutan sesi perangkat lain, dan pencatatan aktivitas keamanan di `storage/logs/sipasem_audit.jsonl`.

---

## Diagram Entity Relationship (ERD)

```mermaid
erDiagram
    USERS ||--o| STORES : "memiliki"
    USERS ||--o{ PRICE_REPORTS : "melaporkan"
    USERS ||--o{ ADMIN_REQUESTS : "mengajukan"
    CATEGORIES ||--o{ COMMODITIES : "mengelompokkan"
    STORES ||--o{ STORE_STOCKS : "menyediakan"
    COMMODITIES ||--o{ STORE_STOCKS : "tercatat_pada"
    STORE_STOCKS ||--o{ PRICE_REPORTS : "divalidasi_lewat"
    STORES ||--o{ INQUIRIES : "menerima"

    USERS {
        int id PK
        string name
        string email
        string password
        string role
    }

    STORES {
        int id PK
        int user_id FK
        string name
        string district
        string address
        string phone
        string operating_hours
        decimal latitude
        decimal longitude
        string status
    }

    CATEGORIES {
        int id PK
        string name
    }

    COMMODITIES {
        int id PK
        int category_id FK
        string name
        string unit
        int het_price
    }

    STORE_STOCKS {
        int id PK
        int store_id FK
        int commodity_id FK
        int price
        int stock_qty
        string validation_status
    }

    PRICE_REPORTS {
        int id PK
        int store_stock_id FK
        int user_id FK
        int reported_price
        boolean is_stock_available
        string notes
    }

    INQUIRIES {
        int id PK
        int store_id FK
        string buyer_name
        string buyer_phone
        string delivery_method
        string payment_method
        text items_summary
        int total_estimate
    }

    CHEAP_MARKETS {
        int id PK
        string title
        date event_date
        string operational_hours
        string location_name
        string address
    }

    ANNOUNCEMENTS {
        int id PK
        string title
        text message
        string target_role
        string priority
    }

    ADMIN_REQUESTS {
        int id PK
        int user_id FK
        string unit_kerja
        string phone
        text reason
        string status
    }