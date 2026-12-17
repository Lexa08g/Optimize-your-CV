# CVMatch

[![License: MIT](https://img.shields.io/badge/License-MIT-0f172a.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-8.3%2B-4f5b93.svg)](https://www.php.net/)
[![Laravel](https://img.shields.io/badge/Laravel-13-ff2d20.svg)](https://laravel.com/)
[![React](https://img.shields.io/badge/React-19-20232a.svg)](https://react.dev/)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-v4-38bdf8.svg)](https://tailwindcss.com/)

> **"Sesuaikan CV dengan pekerjaan yang dituju, tanpa mengarang pengalaman."**

**CVMatch** adalah aplikasi web open-source untuk mencocokkan, menganalisis, dan mengoptimalkan CV terhadap lowongan kerja berbasis bukti (*Evidence-Based CV Matching*).

Aplikasi ini berjalan dengan konsep **Bring Your Own Key (BYOK)**: tidak ada sistem login, tidak ada langganan, dan tidak ada paywall. Jalankan secara lokal, tempel API key dari provider AI pilihan Anda di browser, unggah CV, lalu ekspor hasil CV ke PDF ATS-friendly bergaya **Editorial Serif**.

---

## Daftar Isi

- [Fitur Utama](#fitur-utama)
- [Provider AI yang Didukung](#provider-ai-yang-didukung)
- [Cara Kerja & Metode Penilaian](#cara-kerja--metode-penilaian)
- [Tech Stack](#tech-stack)
- [Struktur Repositori](#struktur-repositori)
- [Instalasi & Menjalankan Lokal](#instalasi--menjalankan-lokal)
- [Contoh CV untuk Uji Coba](#contoh-cv-untuk-uji-coba)
- [Referensi REST API](#referensi-rest-api)
- [Keamanan & Privasi](#keamanan--privasi)
- [Pengujian & Kualitas Kode](#pengujian--kualitas-kode)
- [Kontribusi](#kontribusi)
- [Lisensi](#lisensi)

---

## Fitur Utama

- **Tanpa Login & Tanpa Paywall**: Pengunjung langsung masuk ke alur **Buat & Sesuaikan CV**. Setiap browser otomatis mendapat `X-Workspace-Id` unik agar data CV, lowongan, dan riwayat analisis terpisah antar sesi/perangkat.
- **Universal BYOK AI API Key**: Cukup tempel API key AI milik Anda di modal pengaturan tanpa perlu memilih model secara manual. Backend mendeteksi provider dari format key dan memilih model cepat beserta fallback otomatis.
- **Hemat Token & Cepat**: Ekstraksi syarat lowongan, pencocokan berbasis bukti, gap analysis, dan rekomendasi perbaikan dijalankan dalam **1 panggilan AI tunggal** dengan pemadatan payload JSON (menghapus field kosong dan menghindari duplikasi teks mentah).
- **Upload & Parsing CV (PDF / DOCX)**:
  - Ekstraksi teks otomatis dengan `smalot/pdfparser` (PDF) dan parser XML `ZipArchive` (DOCX).
  - Fallback pembacaan PDF berbasis gambar/scan menggunakan AI (didukung pada Gemini, Claude, dan OpenAI).
  - Editor data CV terstruktur mencakup informasi personal & *headline*, ringkasan profil, *skill groups* per kategori, pendidikan, pengalaman kerja, magang, proyek (lengkap dengan *tech stack*, klien/tipe, dan tautan Source/Live), organisasi, sertifikasi, *soft skills*, dan *currently learning*.
- **Input Lowongan Manual & URL**: Tempel deskripsi pekerjaan secara langsung atau ambil dari URL halaman lowongan publik (JSON-LD & HTML parser) dengan proteksi anti-SSRF.
- **Evidence-Based Matching & Rekomendasi Interaktif**:
  - Setiap persyaratan lowongan dinilai terhadap bukti nyata di CV ke dalam 4 status: `SUPPORTED`, `PARTIALLY SUPPORTED`, `NOT FOUND`, dan `NEEDS CONFIRMATION`.
  - Di bagian **Saran Perbaikan**, klik **Terapkan** pada poin yang sesuai pengalaman nyata Anda. Tersedia opsi jawaban siap klik serta tombol **Rekomendasi AI** untuk membantu menyusun detail jawaban sebelum mengoptimalkan CV.
- **Editor CV Langsung & Ekspor PDF ATS-Friendly**:
  - 3 pilihan template single-column berbasis teks: **Editorial Serif** (default, gaya serif klasik dengan header terpusat, garis judul navy, skill terkategori, proyek ber-bullet, dan bagian *Currently Learning*), **ATS Classic**, dan **ATS Modern**.
  - Atur urutan bagian (*reorder*), sembunyikan bagian tertentu, tinjau *live preview*, lihat perbandingan *Before / After*, lalu unduh PDF langsung.

---

## Provider AI yang Didukung

Backend (`UniversalAiProvider`) mendeteksi provider secara otomatis dari pola API key. Jika menggunakan endpoint mandiri (seperti Ollama, LM Studio, atau proxy LiteLLM), Anda dapat mengisi Base URL di bagian **Opsi lanjutan** pada modal API Key.

| Provider | Deteksi Otomatis (Prefix Key) | Baca PDF Gambar (Scan) |
| :--- | :--- | :---: |
| **Google Gemini** | `AIza...` | Ya |
| **OpenAI** | `sk-proj-...`, `sk-svcacct-...`, `sk-...` | Ya |
| **Anthropic Claude** | `sk-ant-...` | Ya |
| **DeepSeek** | `sk-<32 hex>` (auto-probe dengan OpenAI) | Tidak |
| **Groq** | `gsk_...` | Tidak |
| **OpenRouter** | `sk-or-...` | Tidak |
| **Mistral AI** | Deteksi / pilih manual di Opsi lanjutan | Tidak |
| **xAI (Grok)** | `xai-...` | Tidak |
| **Perplexity** | `pplx-...` | Tidak |
| **Cerebras** | `csk-...` | Tidak |
| **Together AI** | 64-char hex / pilih manual | Tidak |
| **Fireworks AI** | `fw_...` | Tidak |
| **Hugging Face** | `hf_...` | Tidak |
| **Custom OpenAI-Compatible** | Base URL kustom (`https://...` / `http://localhost:11434/v1`) | Tidak |

---

## Cara Kerja & Metode Penilaian

```mermaid
flowchart LR
    A[Upload CV PDF/DOCX] --> B[Input Lowongan Manual / URL]
    B --> C[Analisis AI 1 Panggilan]
    C --> D[Skor Deterministik + Saran Perbaikan]
    D --> E[Pilih Saran & Jawaban AI]
    E --> F[Optimasi CV Berbasis Bukti]
    F --> G[Live Editor & Ekspor PDF]
```

Skor kecocokan dihitung secara **deterministik di backend** (`CompatibilityScoreService`) dari hasil pencocokan AI, bukan angka acak dari LLM:

| Kategori Persyaratan | Bobot Default |
| :--- | :---: |
| Required Skills | 50% |
| Preferred Skills | 20% |
| Experience | 20% |
| Education & Qualifications | 10% |

Nilai tiap status: `SUPPORTED = 100`, `PARTIALLY SUPPORTED = 55`, `NEEDS CONFIRMATION = 30`, `NOT FOUND = 0`. Skor berfungsi sebagai indikator kelengkapan bukti pada CV, bukan probabilitas diterima kerja.

---

## Tech Stack

- **Backend**: PHP 8.3+, Laravel 13, `smalot/pdfparser`, `barryvdh/laravel-dompdf`, SQLite / MySQL
- **Frontend**: React 19, Vite 8, React Router 7, Tailwind CSS v4, Axios, Lucide React
- **AI Layer**: Multi-provider HTTP router tanpa dependensi SDK tambahan, output JSON terstruktur, cache model aktif, dan fallback otomatis

---

## Struktur Repositori

```text
.
├── backend/
│   ├── app/
│   │   ├── Http/Controllers/Api/   # Endpoint CV, Lowongan, Analisis, Optimasi, Config AI
│   │   ├── Http/Middleware/        # ResolveWorkspace (isolasi per X-Workspace-Id)
│   │   ├── Http/Requests/          # Form Request validation
│   │   ├── Http/Resources/         # API Resources
│   │   ├── Models/                 # Eloquent models
│   │   └── Services/
│   │       ├── Ai/                 # UniversalAiProvider, Gemini, Anthropic, OpenAI-Compatible, AiCvService
│   │       └── ...                 # Parser PDF/DOCX, URL Extractor anti-SSRF, Optimizer
│   ├── config/ai.php               # Konfigurasi default AI & bobot penilaian
│   ├── database/migrations/        # Skema tabel berbasis workspace_id
│   ├── resources/views/pdf/        # Template DomPDF (Editorial Serif, Classic, Modern)
│   ├── routes/api.php              # Daftar route REST API
│   └── tests/                      # Feature & Unit tests (PHPUnit)
├── frontend/
│   └── src/
│       ├── api/                    # Axios client (X-Workspace-Id & X-Ai-Api-Key)
│       ├── components/             # UI reusable, ApiKeyModal, AtsCvPreview, StructuredCvEditor
│       ├── context/                # ApiKeyContext (localStorage)
│       └── pages/user/             # Buat CV, CV Saya, Lowongan, Riwayat, Detail Analisis, Editor CV
├── samples/                        # Contoh CV fiktif (PDF & DOCX) untuk uji coba
├── LICENSE
└── README.md
```

---

## Instalasi & Menjalankan Lokal

### Prasyarat

- **PHP >= 8.3** dengan ekstensi: `pdo_sqlite` (atau `pdo_mysql`), `zip`, `xml`, `dom`, `mbstring`, `fileinfo`, `curl`, `openssl`
- **Composer**
- **Node.js >= 20** dan **npm**
- **API Key** dari salah satu provider AI di atas

### 1. Setup Backend

```bash
cd backend
cp .env.example .env
composer install
php artisan key:generate
```

Pilih database yang diinginkan:

- **Opsi A: SQLite (Default, tanpa setup server database)**
  ```bash
  # macOS / Linux
  touch database/database.sqlite

  # Windows PowerShell
  New-Item -ItemType File -Path database/database.sqlite -Force
  ```
- **Opsi B: MySQL**
  Ubah `backend/.env`:
  ```env
  DB_CONNECTION=mysql
  DB_HOST=127.0.0.1
  DB_PORT=3306
  DB_DATABASE=cv_recomend
  DB_USERNAME=root
  DB_PASSWORD=
  ```

Jalankan migrasi dan server backend:

```bash
php artisan migrate
php artisan serve --host=localhost --port=8000
```

> **Catatan untuk Windows**: Jika PHP lokal Anda belum memiliki `curl.cainfo` pada `php.ini`, backend otomatis menggunakan `C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt` apabila Git for Windows terpasang. Anda juga bisa menentukan path sertifikat CA sendiri melalui `AI_CA_BUNDLE=` di `backend/.env`.
>
> **Fallback `.env` (Opsional)**: Untuk penggunaan pribadi di komputer lokal, Anda boleh mengisi `AI_API_KEY=` di `backend/.env` agar tidak perlu menempel key di browser. Jangan pernah commit file `.env`.

### 2. Setup Frontend

Buka terminal baru:

```bash
cd frontend
cp .env.example .env
npm install
npm run dev -- --host localhost --port 5173
```

### 3. Mulai Menggunakan

1. Buka `http://localhost:5173`.
2. Klik **Atur API Key** di pojok kanan atas atau bawah sidebar.
3. Tempel API key AI Anda lalu klik **Tes & Simpan**.
4. Unggah CV (PDF/DOCX), tempel deskripsi atau URL lowongan, lalu klik **Analisis & Sesuaikan CV**.

---

## Contoh CV untuk Uji Coba

Tersedia dua CV fiktif di folder `samples/` jika Anda ingin langsung menguji aplikasi:

- `samples/cv_test_backend_developer.docx`
- `samples/cv_test_frontend_developer.pdf`

---

## Referensi REST API

Semua endpoint di bawah `/api/*` (kecuali `/api/health`) menggunakan header berikut:

- `X-Workspace-Id`: ID workspace unik per browser (4–64 karakter alfanumerik/`-`/`_`).
- `X-Ai-Api-Key`: API key AI milik pengguna (dikirim hanya pada endpoint AI).
- `X-Ai-Provider` *(opsional)*: override provider (`auto`, `gemini`, `openai`, `anthropic`, `deepseek`, `groq`, `openrouter`, `mistral`, `xai`, `perplexity`, `cerebras`, `together`, `fireworks`, `huggingface`, `custom`).
- `X-Ai-Base-Url` *(opsional)*: Base URL endpoint OpenAI-compatible kustom.

| Method | Endpoint | Keterangan |
| :--- | :--- | :--- |
| `GET` | `/api/health` | Status kesehatan layanan |
| `GET` | `/api/ai/status` | Status fallback key server & daftar provider |
| `POST` | `/api/ai/verify-key` | Uji validitas API key AI |
| `GET` | `/api/cvs` | Daftar CV pada workspace |
| `POST` | `/api/cvs` | Unggah & ekstrak teks CV (PDF/DOCX) |
| `GET` | `/api/cvs/{id}` | Detail CV & data terstruktur |
| `PUT` | `/api/cvs/{id}` | Simpan/konfirmasi perubahan data CV |
| `DELETE` | `/api/cvs/{id}` | Hapus CV beserta file privatnya |
| `GET` | `/api/cvs/{id}/download` | Unduh dokumen CV asli |
| `POST` | `/api/cvs/{id}/ai-extract` | Ekstraksi terstruktur berbantuan AI |
| `GET` | `/api/job-postings` | Daftar lowongan tersimpan (support search & filter) |
| `POST` | `/api/job-postings/extract-url` | Ekstraksi lowongan dari URL publik (anti-SSRF) |
| `POST` | `/api/job-postings` | Simpan lowongan baru |
| `GET` | `/api/job-postings/{id}` | Detail lowongan |
| `PUT` | `/api/job-postings/{id}` | Perbarui data lowongan |
| `DELETE` | `/api/job-postings/{id}` | Hapus lowongan |
| `GET` | `/api/analyses` | Riwayat analisis CV |
| `POST` | `/api/analyses` | Jalankan analisis kecocokan CV (1 panggilan AI) |
| `GET` | `/api/analyses/{id}` | Detail hasil matching, skor, gap, dan saran |
| `DELETE` | `/api/analyses/{id}` | Hapus riwayat analisis |
| `POST` | `/api/analyses/{id}/recommendations/{recId}/suggest-answer` | Buat 3 opsi rekomendasi jawaban AI |
| `POST` | `/api/analyses/{id}/optimize` | Buat CV teroptimasi (menerapkan saran terpilih) |
| `GET` | `/api/optimized-cvs` | Daftar CV teroptimasi |
| `GET` | `/api/optimized-cvs/{id}` | Detail CV teroptimasi |
| `PUT` | `/api/optimized-cvs/{id}` | Simpan edit CV, urutan bagian, & template |
| `DELETE` | `/api/optimized-cvs/{id}` | Hapus CV teroptimasi |
| `GET` | `/api/optimized-cvs/{id}/export-pdf` | Ekspor CV teroptimasi ke PDF ATS-friendly |

---

## Keamanan & Privasi

- **API Key Tidak Disimpan di Database**: Key disimpan hanya di `localStorage` browser pengguna dan diteruskan per request ke provider AI terkait.
- **Isolasi Data per Workspace**: Setiap akses ke CV, lowongan, analisis, dan CV teroptimasi diverifikasi terhadap `X-Workspace-Id` pemiliknya (`403 Forbidden` jika tidak cocok).
- **Penyimpanan Dokumen Privat**: File CV asli disimpan di disk privat Laravel (`storage/app/private/cvs/`) dan hanya dapat diunduh melalui endpoint tervalidasi.
- **Proteksi Anti-SSRF**: Ekstraktor URL lowongan dan Base URL AI kustom memblokir alamat metadata cloud (`169.254.169.254`), rentang IP privat/internal, kredensial pada URL, serta membatasi ukuran halaman dan timeout.

---

## Pengujian & Kualitas Kode

```bash
# Backend: PHPUnit (menggunakan SQLite in-memory)
cd backend
php artisan test

# Backend: Format kode PHP (Laravel Pint)
./vendor/bin/pint --test

# Frontend: ESLint & Build Produksi
cd frontend
npm run lint
npm run build
```

---

## Kontribusi

Kontribusi sangat terbuka melalui *Issue* maupun *Pull Request*.

1. Fork repositori ini dan buat branch baru (`git checkout -b feat/nama-fitur`).
2. Pastikan seluruh tes lulus (`php artisan test`, `./vendor/bin/pint`, `npm run lint`, `npm run build`).
3. Kirim Pull Request dengan penjelasan singkat perubahan yang dibuat.

---

## Lisensi

Proyek ini dirilis di bawah lisensi [MIT](LICENSE).
