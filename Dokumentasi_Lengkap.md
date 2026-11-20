# DOKUMEN SPESIFIKASI SISTEM & ARSITEKTUR LENGKAP: GIZILENS
> **AI-READABLE MASTER TECHNICAL SPECIFICATION & ARCHITECTURE REFERENCE**  
> *Dokumen ini merupakan Single Source of Truth (SSOT) yang memuat seluruh rancangan arsitektur, basis kode, alur logika, formula matematis, skema basis data, mekanisme RAG, aturan klinis, dan spesifikasi API aplikasi Gizilens.*

---

## DAFTAR ISI SISTEM
1. [RINGKASAN EKSEKUTIF & KONTEKS SISTEM](#1-ringkasan-eksekutif--konteks-sistem)
2. [DOMAIN PENELITIAN & ATURAN BISNIS KLINIS](#2-domain-penelitian--aturan-bisnis-klinis)
   - 2.1 Konteks 1000 HPK & Pencegahan Stunting
   - 2.2 Dual-Subject Profiling (Ibu & Anak)
   - 2.3 Standar Baku Kebutuhan Gizi (AKG Permenkes No. 28/2019)
   - 2.4 Aturan Logika Kualitas ASI Adaptif (ASI Quality Boost)
   - 2.5 Strict Medical Safety Boundary (Pengecekan Alergi Kritis)
3. [ARSITEKTUR TINGKAT TINGGI (HIGH-LEVEL ARCHITECTURE)](#3-arsitektur-tingkat-tinggi-high-level-architecture)
   - 3.1 Peta Ekosistem Perangkat Lunak
   - 3.2 Diagram Arsitektur Komponen (Mermaid Flowchart)
   - 3.3 Tumpukan Teknologi (Technology Stack)
4. [MEKANISME RETRIEVAL-AUGMENTED GENERATION (RAG) LENGKAP](#4-mekanisme-retrieval-augmented-generation-rag-lengkap)
   - 4.1 Mengapa RAG Diperlukan (Mitigasi Halusinasi AI)
   - 4.2 Evaluasi & Eliminasi Heuristik Lama (21 Kata Acak)
   - 4.3 Landasan Standar Ilmiah Resmi (Kemenkes RI & FAO/INFOODS)
   - 4.4 Formulasi Matematis Two-Tier Heuristic Scoring
   - 4.5 Taksonomi 11 Kelompok Pangan Baku Kemenkes RI
   - 4.6 Basis Data Vektor Pinecone & 16 Parameter Gizi TKPI
5. [ALUR KERJA SISTEM STEP-BY-STEP (5-STAGE PIPELINE)](#5-alur-kerja-sistem-step-by-step-5-stage-pipeline)
   - 5.1 Diagram Sekuens End-to-End (Mermaid Sequence Diagram)
   - 5.2 Step 1: Input Multimodal & Ekstraksi Cerdas (20%)
   - 5.3 Step 2: Retrieval & Two-Tier Reranking Komposisi TKPI (40%)
   - 5.4 Step 3: Estimasi Porsi & Kalkulasi Nutrisi Kompleks (60%)
   - 5.5 Step 4: Clinical Reasoning & AI Safety Decision (80%)
   - 5.6 Step 5: Persistensi Data, Visualisasi & Auditability (100%)
6. [BEDAH BASIS KODE & STRUKTUR MODUL (CODEBASE BREAKDOWN)](#6-bedah-basis-kode--struktur-modul-codebase-breakdown)
   - 6.1 Backend Service: `gizilens/` (Laravel 11 API)
   - 6.2 Frontend Client: `gizilens-flutter/` (Flutter Mobile App)
7. [SKEMA BASIS DATA RELASIONAL & DATA DICTIONARY](#7-skema-basis-data-relasional--data-dictionary)
   - 7.1 Entity Relationship Diagram (Mermaid ERD)
   - 7.2 Kamus Data Tabel Utama (`users`, `mother_profiles`, `child_profiles`, `food_logs`, `growth_records`)
   - 7.3 Kamus Data Tabel Granular RAG Audit (`rag_audit_logs`)
   - 7.4 Struktur JSON `composition_details` (Audit Chain & Backward Compatibility)
8. [SPESIFIKASI KONTRAK API RESTFUL](#8-spesifikasi-kontrak-api-restful)
   - 8.1 Endpoint Autentikasi & Profil
   - 8.2 Endpoint Pipeline RAG Multimodal (`POST /api/scan`)
   - 8.3 Endpoint Riwayat Konsumsi Makanan (`POST & GET /api/food-logs`)
   - 8.4 Endpoint Ekspor Dataset Penelitian (`GET /api/food-logs/export-csv` & `GET /api/rag-audit/export`)
   - 8.5 Endpoint Evaluasi & Ground Truth RAG (`GET /api/rag-audit` & `PATCH /api/rag-audit/{id}/ground-truth`)
9. [SISTEM PELAPORAN AUDIT RAG (PDF & DUAL CSV DATASET)](#9-sistem-pelaporan-audit-rag-pdf--dual-csv-dataset)
   - 9.1 Laporan Audit Klinis Format PDF (Client-side Rendering)
   - 9.2 CSV 1: Dataset Ringkasan Scan (`gizilens_scan_summary.csv`, 43 Kolom)
   - 9.3 CSV 2: Dataset Audit Granular Top-K Hybrid RAG (`gizilens_rag_audit.csv`, 104 Kolom)
10. [RANCANGAN PENGUJIAN AKADEMIS & METRIK EVALUASI](#10-rancangan-pengujian-akademis--metrik-evaluasi)
    - 10.1 Metrik Kuantitatif Information Retrieval & Hybrid RAG (Recall@K, MRR, NDCG@K)
    - 10.2 Metrik Evaluasi Two-Tier Reranker vs Vektor Murni (Rerank Shift & Winner Delta)
    - 10.3 Metrik Presisi Nutrisi & Ground Truth Agreement (MAPE, Precision, Recall, F1)
    - 10.4 Matriks Pengujian Kasus Ekstrem & Anomali Pangan

---

# 1. RINGKASAN EKSEKUTIF & KONTEKS SISTEM

**Gizilens** adalah sistem asisten pemantauan nutrisi cerdas berbasis kecerdasan buatan (*multimodal artificial intelligence*) dan *Knowledge Retrieval* yang dirancang untuk mengatasi permasalahan gizi ibu (hamil dan menyusui) serta anak balita di Indonesia. 

Sistem ini memecahkan kelemahan mendasar pada model visi generatif murni—yang sering mengalami halusinasi perhitungan nutrisi (*AI nutrient hallucination*)—dengan memadukan pengenalan citra hidangan berbasis **Google Gemini Vision** dengan basis data resmi **Tabel Komposisi Pangan Indonesia (TKPI)** yang diindeks secara semantik di **Pinecone Vector Database**.

Keunggulan metodologis utama sistem terletak pada mekanisme **Two-Tier Heuristic Scoring**:
$$\mathcal{S}_{\text{final}}(q, c) = \mathcal{S}_{\text{vector}}(q, c) + \mathcal{B}_{\text{leksikal}}(q, c) - \mathcal{P}_{\text{kategori}}(q, c) - \mathcal{P}_{\text{bentuk}}(q, c)$$
Sebuah formulasi pemeringkat ulang (*reranker*) yang dibatasi secara ketat oleh **11 Kelompok Pangan Baku Kemenkes RI (Permenkes No. 41 Tahun 2014)** dan **Multi-Facet Food Ontology (FAO/INFOODS; Emara et al., 2022)**, sehingga menjamin bahwa kandidat nutrisi yang dipilih 100% konsisten secara biologis dan bentuk olahan.

---

# 2. DOMAIN PENELITIAN & ATURAN BISNIS KLINIS

### 2.1 Konteks 1000 HPK & Pencegahan Stunting
Periode 1000 Hari Pertama Kehidupan (270 hari selama kehamilan dan 730 hari pertama setelah lahir) merupakan *window of opportunity* penentu masa depan kognitif dan fisik anak. Kegagalan pemenuhan zat gizi mikro esensial (seperti zat besi, kalsium, fosfor, seng, dan vitamin B1) pada fase ini berakibat langsung pada kejadian *stunting* (tengkes), wasting, dan hambatan perkembangan otak. Gizilens menyediakan pemantauan asupan harian presisi untuk memastikan kebutuhan gizi pada periode emas ini tercukupi.

### 2.2 Dual-Subject Profiling (Ibu & Anak)
Aplikasi mengelola data profil ganda yang terikat dalam satu relasi keluarga:
1. **Profil Ibu (`mother_profiles`):**
   * Menyimpan tanggal lahir, riwayat alergi, serta status fisiologis: `Umum`, `Hamil`, atau `Menyusui`.
   * Pada status `Hamil`, tanggal awal kehamilan (`pregnancy_date`) dicatat untuk menghitung usia gestasi (Trimester 1, 2, atau 3).
2. **Profil Anak (`child_profiles`):**
   * Menyimpan nama, tanggal lahir (usia dalam bulan), jenis kelamin (`L`/`P`), dan riwayat alergi spesifik anak.
   * Terhubung dengan riwayat pemantauan pertumbuhan antropometri (`growth_records`: Berat Badan, Tinggi Badan, Lingkar Kepala).

### 2.3 Standar Baku Kebutuhan Gizi (AKG Permenkes No. 28/2019)
Kalkulasi kecukupan gizi diimplementasikan di [`AKGCalculatorService.php`](file:///Users/m/Documents/01.%20Folder%20Kuliah/00.%20Tugas%20Akhir/Mobile%20App/gizilens/app/Services/AKGCalculatorService.php) mengacu pada **Peraturan Menteri Kesehatan Republik Indonesia No. 28 Tahun 2019 tentang Angka Kecukupan Gizi yang Dianjurkan untuk Masyarakat Indonesia**:
* **Kebutuhan Tambahan Ibu Hamil:** Tambahan energi (+180 hingga +300 kkal), protein (+30g), zat besi (+9mg), kalsium (+200mg).
* **Kebutuhan Tambahan Ibu Menyusui:** Tambahan energi (+330 hingga +400 kkal), protein (+20g), cairan (+800ml).
* **Kategori Usia Balita:** Dikelompokkan ke dalam rentang usia 0–5 bulan (ASI Eksklusif), 6–11 bulan (MPASI Awal), 1–3 tahun (Toddler), dan 4–5 tahun (Prasekolah).

### 2.4 Aturan Logika Kualitas ASI Adaptif (ASI Quality Boost)
Kandungan gizi ASI tidak bersifat statis, melainkan dipengaruhi secara nyata oleh status nutrisi ibu. Sistem menerapkan aturan inferensi dinamis:
* Saat makanan yang dipindai untuk subjek Anak memuat komponen **"Air Susu Ibu" (ASI)**, sistem secara otomatis mengagregasi riwayat konsumsi makanan ibu dalam beberapa hari terakhir.
* **Kondisi:** Jika rata-rata asupan protein ibu memenuhi target optimal ($\ge 40$ gram/hari), maka densitas protein ASI yang dikonsumsi anak dinaikkan sebesar **$20\%$ ($1.2\times$)** dan densitas kalori dinaikkan sebesar **$10\%$ ($1.1\times$)**.
* Logika ini merefleksikan prinsip ilmiah bahwa kecukupan makronutrien ibu meningkatkan kualitas biokimia ASI yang diterima anak.

### 2.5 Strict Medical Safety Boundary (Pengecekan Alergi Kritis)
* **Aturan Keras (Hard Safety Constraint):** Sebelum model AI memberikan saran makanan, sistem mencocokkan seluruh bahan masukan terhadap array `allergies` milik subjek target.
* **Aksi Mutlak:** Jika terdeteksi irisan antara bahan makanan (misal: "udang", "telur", "susu sapi", "kacang") dengan riwayat alergi subjek, status rekomendasi **wajib mutlak dikunci pada `HINDARI`**, mengabaikan nilai gizi yang tinggi sekalipun, dan model AI diwajibkan menulis peringatan medis bahaya syok anafilaksis / reaksi alergi.

---

# 3. ARSITEKTUR TINGKAT TINGGI (HIGH-LEVEL ARCHITECTURE)

### 3.1 Peta Ekosistem Perangkat Lunak
Sistem terdistribusi ke dalam 4 lapisan mandiri:

```text
+-----------------------------------------------------------------------------------+
| 1. LAPISAN KLIEN (MOBILE APP - FLUTTER 3.27+)                                     |
|    - State Management: Riverpod (scanProvider, historyProvider, profileProvider)  |
|    - Engine Render: GoRouter, FlChart, Pdf/Printing Native PDF Engine            |
+-----------------------------------------------------------------------------------+
                                         |
                       HTTPS REST API (Bearer Sanctum Token)
                                         v
+-----------------------------------------------------------------------------------+
| 2. LAPISAN GATEWAY & BACKEND (LARAVEL 11.X API)                                   |
|    - ScanController: Orkestrator Pipeline RAG 5 Langkah & Two-Tier Heuristic      |
|    - FoodLogController: CRUD Riwayat Konsumsi & Generator CSV Audit 28 Kolom      |
|    - AKGCalculatorService: Engine Standar Baku Permenkes No. 28/2019              |
|    - OpenRouterService: Adapter Komunikasi AI Multimodal Eksternal                |
+-----------------------------------------------------------------------------------+
                         |                                 |
         Kueri Vektor & Dense Embedding           Inference API Multimodal
                         v                                 v
+------------------------------------+   +------------------------------------------+
| 3. PERSISTENT STORAGE LAYER        |   | 4. EXTERNAL AI SERVICES (OPENROUTER)     |
| - MySQL: Database Relasional       |   | - Google Gemini Flash: Vision & Reason   |
| - Pinecone: Serverless Vector DB   |   | - OpenAI text-embedding-3-small: 1536-dim|
|   Index: tkpi-food-nutrition (TKPI)|   +------------------------------------------+
+------------------------------------+
```

### 3.2 Diagram Arsitektur Komponen (Mermaid Flowchart)

```mermaid
flowchart TD
    subgraph Client ["Client Layer (Mobile App Flutter)"]
        UI["Flutter UI Components"]
        ScanP["scanProvider (Riverpod)"]
        ProfP["profileProvider (Riverpod)"]
        PDFS["PdfService (Client-Side Generator)"]
    end

    subgraph Backend ["Backend Gateway (Laravel 11 API)"]
        Router["REST Router (/api)"]
        Sanctum["Sanctum Auth Middleware"]
        ScanCtrl["ScanController (RAG Pipeline)"]
        FoodCtrl["FoodLogController"]
        AKG["AKGCalculatorService"]
        ORSvc["OpenRouterService"]
    end

    subgraph AICloud ["External AI Services"]
        GeminiVision["Gemini Flash Vision (Optical Extractor)"]
        EmbeddingAPI["OpenAI text-embedding-3-small (1536-dim)"]
        GeminiReasoning["Gemini Flash (Clinical Reasoner)"]
    end

    subgraph DataStore ["Persistence & Knowledge Base"]
        MySQL[("MySQL Relational Database")]
        Pinecone[("Pinecone Serverless Vector DB\nIndex: tkpi-food-nutrition\nDim: 1536 | Metric: Cosine")]
    end

    UI -->|Kirim Foto & Catatan Pengguna| ScanP
    ScanP -->|POST /api/scan| Router
    Router --> Sanctum
    Sanctum --> ScanCtrl
    Sanctum --> FoodCtrl

    ScanCtrl -->|1. Deteksi Pangan Multimodal| ORSvc --> GeminiVision
    ScanCtrl -->|2. Vektorisasi Teks| ORSvc --> EmbeddingAPI
    ScanCtrl -->|3. Query Dense Vector Top-5| Pinecone
    ScanCtrl -->|4. Evaluasi Two-Tier Scoring| ScanCtrl
    ScanCtrl -->|5. Hitung Toleransi AKG| AKG
    ScanCtrl -->|6. Reasoning Keamanan Medis| ORSvc --> GeminiReasoning
    
    ScanCtrl -->|Simpan food_logs & audit JSON| MySQL
    FoodCtrl -->|Ambil Dataset Audit / CSV| MySQL
    FoodCtrl -->|Respon Data Konsumsi| ProfP
    ProfP -->|Data Riwayat Lengkap| PDFS
    PDFS -->|Cetak Laporan PDF Audit RAG| UI
```

### 3.3 Tumpukan Teknologi (Technology Stack)
* **Frontend:** Flutter SDK 3.27+, Dart 3.6+, Flutter Riverpod 2.6+, GoRouter 14+, HTTP, FlChart, Printing/PDF.
* **Backend:** Laravel 11.x, PHP 8.2+, Laravel Sanctum, Guzzle/Http Client.
* **Database Relasional:** MySQL 8.0+ / MariaDB.
* **Basis Data Vektor:** Pinecone Serverless Vector Database (AWS Region `us-east-1`).
* **Model AI:** Google Gemini Flash (`google/gemini-flash-1.5` / `gemini-2.0-flash`), OpenAI `text-embedding-3-small` via gateway OpenRouter.

---

# 4. MEKANISME RETRIEVAL-AUGMENTED GENERATION (RAG) LENGKAP

### 4.1 Mengapa RAG Diperlukan (Mitigasi Halusinasi AI)
Model Large Vision-Language Model (LVLM) seperti GPT-4V atau Gemini Vision sangat handal mengenali bentuk visual hidangan nusantara. Namun, jika model diminta menebak gramatur kalori dan mikronutrien secara langsung dari bobot neuron parametriknya, model akan **berhalusinasi** dengan menghasilkan angka yang tidak konsisten dan tidak memiliki rujukan ilmiah baku.

Sistem Gizilens membatasi peran Vision AI hanya pada tugas persepsi (*perception task*): mengidentifikasi nama bahan makanan dan faset fisiknya. Nilai gizi aktual sepenuhnya diambil (*retrieved*) secara deterministik dari **Tabel Komposisi Pangan Indonesia (TKPI)** melalui pencarian vektor semantik Pinecone.

### 4.2 Evaluasi & Eliminasi Heuristik Lama (21 Kata Acak)
Pada versi sebelumnya, sistem menggunakan heuristik array statis berisi 21 kata acak:
```php
// Heuristik lama yang telah DIHAPUS:
$primaryKeywords = ['nasi', 'ayam', 'sapi', 'telur', 'ikan', 'tahu', 'tempe', 'daging', 'bawang', 'mie', 'roti', 'kue', 'susu', 'pisang', 'jeruk', 'apel', 'mangga', 'kambing', 'udang', 'cumi', 'bebek'];
```
Pendekatan 21 kata acak ini terbukti tidak ilmiah karena:
1. Tidak memiliki landasan sitasi peraturan atau jurnal gizi resmi.
2. Menyebabkan anomali false-positive di mana bahan masukan sayuran seperti "Brokoli" dicocokkan ke "Spaghetti", "Alkohol" ke "Es Krim", atau "Rosemary" ke "Spaghetti".
3. Tidak mampu mengenali ribuan komoditas pangan daerah lain di luar 21 kata tersebut.

### 4.3 Landasan Standar Ilmiah Resmi (Kemenkes RI & FAO/INFOODS)
Heuristik lama digantikan secara total dengan **Two-Tier Heuristic Constrained Scoring** yang berlandaskan pada dua standar formal:
1. **Standar Nasional: 11 Kelompok Pangan Baku TKPI Kemenkes RI**
   * *Rujukan:* Permenkes No. 41 Tahun 2014 tentang Pedoman Gizi Seimbang & Balitbangkes Kemenkes RI (2018/2020).
   * Seluruh bahan makanan diklasifikasikan ke dalam 11 golongan biologis resmi. Jika kandidat dari basis data vektor memiliki kelompok yang bertentangan dengan kelompok masukan, entri tersebut dikenai penalti taksonomi berat.
2. **Standar Internasional: FAO/INFOODS & Multi-Facet Food Ontology (Emara et al., 2022)**
   * *Rujukan:* Guidelines for Food Composition Data Linking (Food and Agriculture Organization / International Network of Food Data Systems) dan publikasi *Trends in Food Science & Technology* (Emara et al., 2022).
   * Mewajibkan pengikatan data nutrisi menggunakan taksonomi hierarki bertingkat dan faset derajat pengolahan (*fresh vs. processed*).

### 4.4 Formulasi Matematis Two-Tier Heuristic Scoring
Pencocokan kandidat terbaik $c^*$ dari himpunan kandidat $\mathcal{C}$ hasil query Pinecone terhadap kueri masukan $q$ dihitung dengan rumus:

$$c^* = \arg\max_{c \in \mathcal{C}} \mathcal{S}_{\text{final}}(q, c)$$

$$\mathcal{S}_{\text{final}}(q, c) = \mathcal{S}_{\text{vector}}(q, c) + \mathcal{B}_{\text{leksikal}}(q, c) - \mathcal{P}_{\text{kategori}}(q, c) - \mathcal{P}_{\text{bentuk}}(q, c)$$

#### Parameter Skor:
* **$\mathcal{S}_{\text{vector}}(q, c) \in [0.00, 1.00]$ — Dense Cosine Similarity:**
  Kemiripan sudut kosinus antara embedding kueri $\mathbf{v}_q$ dan metadata entri $\mathbf{v}_c$:
  $$\mathcal{S}_{\text{vector}}(q, c) = \frac{\mathbf{v}_q \cdot \mathbf{v}_c}{\|\mathbf{v}_q\| \|\mathbf{v}_c\|}$$
* **$\mathcal{B}_{\text{leksikal}}(q, c)$ — Bonus Kesesuaian Nama Baku:**
  $$\mathcal{B}_{\text{leksikal}}(q, c) = \begin{cases} 
  +0.50, & \text{jika } \text{nama}(q) = \text{nama}(c) \text{ (Exact Match)} \\
  +0.30, & \text{jika } \text{nama}(q) \subset \text{nama}(c) \lor \text{nama}(c) \subset \text{nama}(q) \text{ (Substring Match)} \\
  + (0.05 \times n), & \text{irisan token kata dengan panjang } > 2 \text{ karakter } (n = \text{jumlah kata cocok})
  \end{cases}$$
* **$\mathcal{P}_{\text{kategori}}(q, c)$ — Penalti Inkonsistensi Kategori Pangan (Kemenkes RI):**
  $$\mathcal{P}_{\text{kategori}}(q, c) = \begin{cases} 
  0.60, & \text{jika } \text{Kategori}(q) \neq \text{Kategori}(c) \\
  0.00, & \text{jika } \text{Kategori}(q) = \text{Kategori}(c) \lor \text{salah satu kategori netral}
  \end{cases}$$
  *Contoh Kasus:* Kueri "Brokoli" ($\text{Kategori: Sayuran}$) terhadap kandidat "Spaghetti" ($\text{Kategori: Serealia}$) dengan skor vektor $0.55$:
  $$\mathcal{S}_{\text{final}} = 0.55 + 0.00 - 0.60 - 0.00 = -0.05 \quad (\text{Otomatis Tereliminasi})$$
* **$\mathcal{P}_{\text{bentuk}}(q, c)$ — Penalti Diskrepansi Faset Bentuk Olahan (FAO/INFOODS):**
  $$\mathcal{P}_{\text{bentuk}}(q, c) = \begin{cases} 
  0.20, & \text{jika kueri } \text{Segar} \land \text{kandidat } \text{Olahan (Processed/Kering/Keripik)} \\
  0.20, & \text{jika kueri } \text{Olahan} \land \text{kandidat } \text{Segar/Mentah} \\
  0.00, & \text{jika faset bentuk fisik selaras}
  \end{cases}$$
  *Contoh Kasus:* Kueri "Kentang rebus" (Segar/Basah) terhadap "Keripik kentang" (Olahan) dikenai penalti $-0.20$, memastikan sistem memilih entri "Kentang, segar/rebus".

### 4.5 Taksonomi 11 Kelompok Pangan Baku Kemenkes RI
Sistem backend [`ScanController.php`](file:///Users/m/Documents/01.%20Folder%20Kuliah/00.%20Tugas%20Akhir/Mobile%20App/gizilens/app/Http/Controllers/API/ScanController.php) mengintegrasikan kamus deterministik resmi:

| No | Kelompok Pangan Baku | Contoh Komoditas Nusantara | Kata Kunci Pengenal (Regex Anchor) |
|---|---|---|---|
| 1 | **Serealia** | Beras, nasi putih, nasi merah, jagung, gandum, havermut, mi, bihun, roti, pasta, sereal, lontong | `\b(nasi\|beras\|mie\|mi\|bihun\|kwetiau\|roti\|jagung\|gandum\|oat\|pasta\|spaghetti\|bubur\|lontong)\b` |
| 2 | **Umbi berpati** | Singkong, ubi jalar, ubi kayu, kentang, talas, gadung, ganyong, tapioka, aci, tiwul, getuk | `\b(singkong\|ubi\|kentang\|talas\|gadung\|ganyong\|tapioka\|aci\|tiwul\|getuk)\b` |
| 3 | **Kacang & biji-bijian** | Tempe kedelai, tahu, oncom, kacang tanah, kacang hijau, kacang merah, edamame, almond, wijen | `\b(tempe\|tahu\|oncom\|kedelai\|kacang\|almond\|wijen\|kenari\|mede\|edamame)\b` |
| 4 | **Sayuran** | Bayam, kangkung, wortel, brokoli, sawi, kubis, tomat, buncis, labu siam, terong, sayur sop, lodeh | `\b(sayur\|bayam\|kangkung\|brokoli\|wortel\|sawi\|kol\|tomat\|labu\|terong\|sop\|lodeh\|daun)\b` |
| 5 | **Buah-buahan** | Pisang, pepaya, jeruk, apel, mangga, alpukat, semangka, melon, nanas, jambu biji, anggur, kurma | `\b(buah\|pisang\|jeruk\|apel\|mangga\|pepaya\|semangka\|melon\|alpukat\|nanas\|jambu\|kurma)\b` |
| 6 | **Daging & unggas** | Daging ayam, daging sapi, daging kambing, bebek, kerbau, sosis, bakso, kornet, nugget, rendang, gulai | `\b(daging\|ayam\|sapi\|bebek\|kambing\|unggas\|sosis\|kornet\|bakso\|nugget\|rendang\|gulai)\b` |
| 7 | **Ikan, kerang & udang**| Ikan tongkol, lele, teri, gurame, nila, salmon, patin, udang, cumi-cumi, kepiting, belut, sarden, wadi | `\b(ikan\|udang\|cumi\|kerang\|kepiting\|lobster\|belut\|lele\|teri\|tongkol\|gurame\|salmon\|seafood)\b` |
| 8 | **Telur** | Telur ayam ras, telur ayam kampung, telur bebek, telur puyuh, telur dadar, telur ceplok, omelet | `\b(telur\|egg\|dadar\|ceplok\|omelet)\b` |
| 9 | **Susu** | Air Susu Ibu (ASI), susu sapi segar, susu UHT, susu formula, keju, yogurt | `\b(susu\|asi\|keju\|yogurt\|yoghurt\|milk)\b` |
| 10 | **Lemak & minyak** | Minyak kelapa sawit, minyak kelapa, santan kelapa, mentega, margarin, mayones | `\b(minyak\|lemak\|mentega\|margarin\|butter\|santan\|mayones\|oil)\b` |
| 11 | **Bumbu & serba-serbi** | Sambal, bawang merah, bawang putih, cabai, garam dapur, gula pasir, kecap manis, terasi, jahe, saus | `\b(bumbu\|sambal\|bawang\|cabai\|cabe\|garam\|gula\|merica\|lada\|kecap\|terasi\|jahe\|kunyit\|saus)\b` |

### 4.6 Basis Data Vektor Pinecone & 16 Parameter Gizi TKPI
Basis data vektor Pinecone menyimpan indeks bernama `tkpi-food-nutrition` (dimensi 1536, metrik Cosine). Setiap vektor memuat **16 parameter gizi lengkap** per 100 gram bahan:
1. `Energy` / `energi_kal`: Energi Total (kkal)
2. `Protein` / `protein_g`: Protein (g)
3. `Fat` / `lemak_g`: Lemak Total (g)
4. `CHO` / `karbohidrat_g`: Karbohidrat Total (g)
5. `Water` / `air_g`: Kadar Air (g)
6. `ASH` / `abu_g`: Kadar Abu (g)
7. `Fibre` / `serat_g`: Serat Pangan (g)
8. `Ca` / `kalsium_mg`: Kalsium (mg)
9. `P` / `fosfor_mg`: Fosfor (mg)
10. `Fe` / `besi_mg`: Zat Besi (mg)
11. `Na` / `natrium_mg`: Natrium (mg)
12. `K` / `kalium_mg`: Kalium (mg)
13. `Cu` / `tembaga_mg`: Tembaga (mg)
14. `Zn` / `seng_mg`: Seng (mg)
15. `Vit. B1` / `vit_b1_mg`: Vitamin B1 / Tiamin (mg)
16. `BDD` / `bdd_persen`: Bagian yang Dapat Dimakan (%)

---

# 5. ALUR KERJA SISTEM STEP-BY-STEP (5-STAGE PIPELINE)

### 5.1 Diagram Sekuens End-to-End (Mermaid Sequence Diagram)

```mermaid
sequenceDiagram
    autonumber
    actor User as Pengguna (Ibu)
    participant App as Mobile App (Flutter)
    participant ScanCtrl as Laravel ScanController
    participant Vision as Gemini Flash Vision
    participant Embed as OpenAI Embedding
    participant Pinecone as Pinecone Vector DB
    participant Reason as Gemini Flash Reasoning
    participant DB as MySQL Database

    User->>App: Unggah Foto Hidangan + Catatan (Contoh: "2 porsi nasi ayam sayur sop")
    App->>ScanCtrl: POST /api/scan (Multipart Form Data + Token)

    rect rgb(240, 248, 255)
    Note over ScanCtrl,Vision: STEP 1: Input Multimodal & Ekstraksi Cerdas (20%)
    ScanCtrl->>Vision: Ekstraksi Bahan berdasarkan 11 Kelompok Kemenkes & Faset
    Vision-->>ScanCtrl: JSON: {is_food: true, ingredients: [{nama, kategori, tipe_bahan}]}
    opt Jika Gambar Bukan Makanan (Pemandangan/Benda)
        ScanCtrl-->>App: HTTP 400 "Ini adalah gambar [Objek] bukan makanan..."
    end
    end

    rect rgb(255, 250, 240)
    Note over ScanCtrl,Pinecone: STEP 2: Retrieval & Two-Tier Reranking TKPI (40%)
    loop Untuk Setiap Bahan Terdeteksi
        ScanCtrl->>Embed: Embed Teks ("Nama Makanan: " + nama)
        Embed-->>ScanCtrl: Vektor Dense 1536-dimensi
        ScanCtrl->>Pinecone: Query Top-5 Vektor (Cosine Metric)
        Pinecone-->>ScanCtrl: Top-5 Matches + 16 Parameter Gizi TKPI
        ScanCtrl->>ScanCtrl: Hitung S_final = S_vector + B_leksikal - P_kategori - P_bentuk
        ScanCtrl->>ScanCtrl: Pilih Kandidat c* dengan S_final Tertinggi
    end
    end

    rect rgb(245, 255, 245)
    Note over ScanCtrl,Vision: STEP 3: Estimasi Porsi & Kalkulasi Nutrisi Kompleks (60%)
    ScanCtrl->>Vision: Estimasi Gramatur Porsi Aktual berdasarkan Visual & Catatan
    Vision-->>ScanCtrl: JSON Gramatur: {"Nasi Putih": 300, "Ayam": 160, ...}
    ScanCtrl->>ScanCtrl: Skalasi 16 Parameter Gizi: N_aktual = N_TKPI * (Weight / 100g)
    opt Jika Bahan Adalah ASI
        ScanCtrl->>DB: Cek Riwayat Asupan Protein Ibu Terkini
        ScanCtrl->>ScanCtrl: Terapkan ASI Quality Boost (Protein +20%, Kalori +10%)
    end
    end

    rect rgb(255, 245, 245)
    Note over ScanCtrl,Reason: STEP 4: Clinical Reasoning & AI Safety Decision (80%)
    ScanCtrl->>DB: Ambil Profil Klinis Target (Status Ibu, Usia Balita, Riwayat Alergi)
    ScanCtrl->>ScanCtrl: Pengecekan Alergi Kritis (Strict Medical Safety Check)
    ScanCtrl->>Reason: Evaluasi Kelayakan AKG & Analisis Klinis
    Reason-->>ScanCtrl: JSON: {food_name_detected, notes, recommendation_status}
    end

    rect rgb(248, 248, 255)
    Note over ScanCtrl,App: STEP 5: Persistensi Data, Visualisasi & Audit (100%)
    ScanCtrl->>DB: Simpan ke tabel food_logs (16 Nutrisi + composition_details JSON)
    ScanCtrl-->>App: Respon HTTP 201 Created (Nutrisi, Status, Rincian Audit RAG)
    App->>User: Tampilkan Hasil Analisis, Badge Kemenkes & Kartu Formula Audit
    end
```

### 5.2 Step 1: Input Multimodal & Ekstraksi Cerdas (20%)
* **Input:** File citra (`image`), string teks deskripsi (`description`), dan catatan porsi/kondisi makan (`user_notes`).
* **Non-Food Early Exit Filter:** Sebelum memproses nutrisi, Vision AI memeriksa kelayakan konsumsi manusia. Gambar air terjun, hewan peliharaan, kendaraan, atau piring kotor langsung ditolak dengan respon HTTP 400:
  `"Ini adalah gambar [Objek] bukan makanan coba foto makanan dengan benar!"`
* **Output:** Objek JSON terstruktur:
  ```json
  {
    "is_food": true,
    "detected_object": "Nasi Putih, Ayam Goreng, dan Sayur Sop",
    "ingredients": [
      {"nama": "Nasi Putih", "kategori": "Serealia", "tipe_bahan": "Olahan"},
      {"nama": "Ayam Goreng", "kategori": "Daging & unggas", "tipe_bahan": "Olahan"},
      {"nama": "Sayur Sop", "kategori": "Sayuran", "tipe_bahan": "Segar"}
    ]
  }
  ```
* **Fallback Deterministik:** Jika Vision AI mengembalikan string sederhana, fungsi leksikal `inferKemenkesCategory()` dan `inferProcessingType()` secara otomatis menetapkan kategori dan fasetnya.

### 5.3 Step 2: Retrieval & Two-Tier Reranking Komposisi TKPI (40%)
* Model embedding `openai/text-embedding-3-small` menghasilkan vektor semantik 1536-dimensi untuk kueri `"Nama Makanan: " . $ingItem['nama']`.
* Kueri dikirim ke Pinecone dengan parameter `topK = 5` dan `includeMetadata = true`.
* Sistem mengevaluasi kelima kandidat menggunakan rumus:
  $$\mathcal{S}_{\text{final}} = \mathcal{S}_{\text{vector}} + \mathcal{B}_{\text{leksikal}} - \mathcal{P}_{\text{kategori}} - \mathcal{P}_{\text{bentuk}}$$
* Entri dengan $\mathcal{S}_{\text{final}}$ tertinggi dipilih. Seluruh rincian perhitungan (`vector_score`, `bonus_leksikal`, `penalti_kategori`, `penalti_bentuk`, `final_score`) dicatat untuk keperluan audit transparansi.

### 5.4 Step 3: Estimasi Porsi & Kalkulasi Nutrisi Kompleks (60%)
* **Regex Kuantitas:** Mengekstrak pengali kuantitas dari teks pengguna (misal: "2 porsi", "2 piring", "minum asi 3 kali").
* **Visual Portions:** Vision AI memperkirakan berat bersih masing-masing bahan dalam satuan gram.
* **Skalasi 16 Parameter Gizi:** Dihitung untuk Kalori, Protein, Lemak, Karbohidrat, Serat, Air, Abu, Kalsium, Fosfor, Besi, Natrium, Kalium, Tembaga, Seng, Vitamin B1, dan BDD %.
* **ASI Quality Interconnection:** Mengintegrasikan riwayat gizi ibu terkini untuk meningkatkan densitas protein dan kalori ASI anak secara fisiologis.

### 5.5 Step 4: Clinical Reasoning & AI Safety Decision (80%)
* **Strict Allergy Check:** Jika salah satu bahan cocok dengan riwayat alergi pengguna, status rekomendasi seketika dikunci menjadi `HINDARI`.
* **Clinical Decision Engine:** Gemini Flash Reasoning menganalisis pemenuhan gizi terhadap batas AKG Permenkes No. 28/2019, menghasilkan status:
  * `DIANJURKAN`: Memenuhi gizi seimbang, aman dari alergen.
  * `PERHATIAN`: Mengandung natrium tinggi, lemak jenuh tinggi, atau melebihi porsi ideal.
  * `HINDARI`: Mengandung alergen atau kontraindikasi medis.

### 5.6 Step 5: Persistensi Data, Visualisasi & Auditability (100%)
* Citra hidangan disimpan ke penyimpanan publik server (`storage/food_logs/`).
* Log lengkap disimpan ke tabel database MySQL `food_logs`.
* Seluruh rincian bahan dan skor audit disimpan dalam kolom `composition_details` bertipe JSON.
* Data dikirim kembali ke aplikasi Flutter untuk dirender secara visual.

---

# 6. BEDAH BASIS KODE & STRUKTUR MODUL (CODEBASE BREAKDOWN)

### 6.1 Backend Service: `gizilens/` (Laravel 11 API)
* [`app/Http/Controllers/API/ScanController.php`](file:///Users/m/Documents/01.%20Folder%20Kuliah/00.%20Tugas%20Akhir/Mobile%20App/gizilens/app/Http/Controllers/API/ScanController.php):
  * Method `scan(Request $request)`: Pengendali utama pipeline RAG 5 langkah.
  * Method `selectBestPineconeMatch($ingredientInput, array $matches)`: Mengimplementasikan Two-Tier Heuristic Scoring.
  * Method `inferKemenkesCategory(string $foodName)`: Kamus regex deterministik pemetaan 11 kelompok Kemenkes RI.
  * Method `inferProcessingType(string $foodName)`: Pemetaan faset Segar vs Olahan.
  * Method `matchKemenkesCategories($queryKat, $candidateKat)`: Penguji kesesuaian kategori biologis.
  * Method `matchProcessingType($queryType, $candidateType)`: Penguji kesesuaian faset pengolahan.
* [`app/Http/Controllers/API/FoodLogController.php`](file:///Users/m/Documents/01.%20Folder%20Kuliah/00.%20Tugas%20Akhir/Mobile%20App/gizilens/app/Http/Controllers/API/FoodLogController.php):
  * Method `store(Request $request)`: Menyimpan data hasil scan ke tabel `food_logs`.
  * Method `getSummary(Request $request)`: Mengagregasi total nutrisi harian dan menghitung progres AKG.
  * Method `exportCsv(Request $request)`: Mengekspor dataset 28 kolom lengkap dengan rantai formula audit RAG per bahan.
* [`app/Services/OpenRouterService.php`](file:///Users/m/Documents/01.%20Folder%20Kuliah/00.%20Tugas%20Akhir/Mobile%20App/gizilens/app/Services/OpenRouterService.php):
  * Gateway HTTP terpadu ke OpenRouter untuk Vision AI (`generateContentWithImage`), Reasoning (`generateContent`), dan Embedding (`generateEmbedding` menggunakan `openai/text-embedding-3-small`).
* [`app/Services/AKGCalculatorService.php`](file:///Users/m/Documents/01.%20Folder%20Kuliah/00.%20Tugas%20Akhir/Mobile%20App/gizilens/app/Services/AKGCalculatorService.php):
  * Tabel referensi baku kebutuhan gizi harian merujuk Permenkes No. 28/2019.
* [`database/migrations/2026_09_28_183000_add_tkpi_nutrients_to_food_logs_table.php`](file:///Users/m/Documents/01.%20Folder%20Kuliah/00.%20Tugas%20Akhir/Mobile%20App/gizilens/database/migrations/2026_09_28_183000_add_tkpi_nutrients_to_food_logs_table.php):
  * Migrasi penambahan kolom gizi mikro TKPI: `water_g`, `ash_g`, `phosphorus_mg`, `sodium_mg`, `potassium_mg`, `copper_mg`, `zinc_mg`, `vit_b1_mg`, `bdd_persen`.

### 6.2 Frontend Client: `gizilens-flutter/` (Flutter Mobile App)
* [`lib/features/scan/models/scan_response_model.dart`](file:///Users/m/Documents/01.%20Folder%20Kuliah/00.%20Tugas%20Akhir/Mobile%20App/gizilens-flutter/lib/features/scan/models/scan_response_model.dart):
  * Model `FoodCompositionItem`: Menampung 16 zat gizi TKPI, metadata komoditas (`kode`, `kategori`, `tipe_bahan`, `asal`, `nama_latin`, `keterangan`), serta metrik audit (`detectedCategory`, `detectedProcessing`, `vectorScore`, `bonusLeksikal`, `penaltiKategori`, `penaltiBentuk`, `ragScore`).
  * Model `ScanResponseModel`: Menampung hasil keputusan AI, agregasi total nutrisi, dan daftar komposisi.
* [`lib/features/scan/providers/scan_provider.dart`](file:///Users/m/Documents/01.%20Folder%20Kuliah/00.%20Tugas%20Akhir/Mobile%20App/gizilens-flutter/lib/features/scan/providers/scan_provider.dart):
  * `ScanNotifier`: Mengelola alur pengambilan gambar, pemanggilan endpoint scan, serta persistensi ke riwayat (`saveToHistory`).
* [`lib/features/scan/views/scan_result_view.dart`](file:///Users/m/Documents/01.%20Folder%20Kuliah/00.%20Tugas%20Akhir/Mobile%20App/gizilens-flutter/lib/features/scan/views/scan_result_view.dart):
  * Layar hasil analisis gizi: Menampilkan kartu rekomendasi AI, badge kelompok pangan Kemenkes RI, kartu formula audit RAG, grid makronutrien, serta kartu dropdown ekspansi mikronutrien TKPI (`_buildMicrosExpansion`).
* [`lib/core/services/pdf_service.dart`](file:///Users/m/Documents/01.%20Folder%20Kuliah/00.%20Tugas%20Akhir/Mobile%20App/gizilens-flutter/lib/core/services/pdf_service.dart):
  * Method `generateNutritionReport()`: Menghasilkan dokumen PDF multi-halaman berstandar medis:
    * *Mode Audit Penuh (`isFullDetail = true`):* Menyajikan panel 16 zat gizi, tabel matriks evaluasi RAG lengkap dengan rincian formula, serta kotak landasan metodologi ilmiah (Permenkes 41/2014 & FAO/INFOODS).
* [`lib/features/history/views/history_detail_view.dart`](file:///Users/m/Documents/01.%20Folder%20Kuliah/00.%20Tugas%20Akhir/Mobile%20App/gizilens-flutter/lib/features/history/views/history_detail_view.dart):
  * Layar detail riwayat makanan: Memuat kartu audit RAG dan grid mikronutrien/mineral TKPI untuk makanan yang telah tersimpan di basis data.

---

# 7. SKEMA BASIS DATA RELASIONAL & DATA DICTIONARY

### 7.1 Entity Relationship Diagram (Mermaid ERD)

```mermaid
erDiagram
    users ||--o| mother_profiles : "has"
    users ||--o{ child_profiles : "has"
    users ||--o{ food_logs : "records"
    users ||--o{ rag_audit_logs : "owns"
    food_logs ||--o{ rag_audit_logs : "audits"
    child_profiles ||--o{ growth_records : "tracks"

    users {
        bigint id PK
        string name
        string email UK
        string password
        timestamp email_verified_at
        timestamps created_at
    }

    mother_profiles {
        bigint id PK
        bigint user_id FK
        string full_name
        date birth_date
        enum status "Umum, Hamil, Menyusui"
        date pregnancy_date
        json allergies
        timestamps created_at
    }

    child_profiles {
        bigint id PK
        bigint user_id FK
        string name
        date birth_date
        enum gender "L, P"
        json allergies
        timestamps created_at
    }

    food_logs {
        bigint id PK
        uuid scan_uuid UK
        bigint user_id FK
        enum target_type "MOTHER, CHILD"
        bigint target_id
        timestamp meal_time
        string food_name_detected
        string image_name
        string photo_url
        text user_notes
        text notes
        enum recommendation_status "DIANJURKAN, PERHATIAN, HINDARI"
        json composition_details
        double calories_kcal
        double protein_g
        double fat_g
        double carbs_g
        double fiber_g
        double iron_mg
        double calcium_mg
        double water_g
        double ash_g
        double phosphorus_mg
        double sodium_mg
        double potassium_mg
        double copper_mg
        double zinc_mg
        double vit_b1_mg
        double bdd_persen
        int scan_total_latency_ms
        timestamps created_at
    }

    rag_audit_logs {
        uuid id PK
        uuid audit_uuid UK
        uuid scan_uuid FK
        uuid food_log_id FK
        uuid user_id FK
        string target_type
        uuid target_id
        string image_name
        string image_hash_sha256
        string dish_name_detected
        uuid component_uuid
        int component_index
        string detected_name
        string detected_category
        string detected_processing
        double estimated_weight_grams
        string candidate_vector_id
        int candidate_rank_vector
        string tkpi_code
        string tkpi_name
        double vector_score
        double lexical_bonus_total
        double category_penalty
        double processing_penalty
        double final_hybrid_score
        int candidate_rank_final
        boolean is_vector_top1
        boolean is_hybrid_top1
        boolean rerank_changed_winner
        boolean is_selected
        double tkpi_energy_kcal_100g
        double tkpi_protein_g_100g
        double actual_energy_kcal
        double actual_protein_g
        int scan_total_latency_ms
        timestamps created_at
    }

    growth_records {
        bigint id PK
        bigint child_profile_id FK
        date record_date
        double weight_kg
        double height_cm
        double head_circ_cm
        string status
        timestamps created_at
    }
```

### 7.2 Kamus Data Tabel Utama

#### Tabel: `food_logs` (Pusat Log Asupan Nutrisi & Ringkasan Scan)
| Nama Kolom | Tipe Data | Nullable | Keterangan & Rujukan Ilmiah |
|---|---|---|---|
| `id` | BIGINT (PK) | No | Auto Increment Primary Key |
| `scan_uuid` | CHAR(36) / UUID | Yes | Correlation identifier stabil untuk RAG Audit Trail lintas tabel (Indexed) |
| `user_id` | BIGINT (FK) | No | Relasi ke tabel `users.id` (Indexed) |
| `target_type` | ENUM | No | Subjek penerima: `'MOTHER'` atau `'CHILD'` |
| `target_id` | BIGINT | No | ID entri pada `mother_profiles` atau `child_profiles` |
| `meal_time` | TIMESTAMP | No | Waktu konsumsi makanan |
| `food_name_detected` | VARCHAR(255) | No | Nama hidangan terdeteksi dari Vision AI |
| `image_name` | VARCHAR(255) | Yes | Nama berkas citra asli untuk keterlacakan (*traceability*) |
| `photo_url` | VARCHAR(255) | Yes | URL publik penyimpanan foto hidangan |
| `user_notes` | TEXT | Yes | Catatan porsi atau kondisi verbatim dari pengguna |
| `notes` | TEXT | Yes | Narasi penalaran medis dan anjuran AI |
| `recommendation_status`| ENUM | No | Status keputusan: `'DIANJURKAN'`, `'PERHATIAN'`, `'HINDARI'` |
| `composition_details` | JSON | No | Ringkasan terstruktur kandidat pemenang per bahan masukan (Audit Chain) |
| `calories_kcal` | DOUBLE(8,2) | No | Total Kalori Aktual (kkal) |
| `protein_g` | DOUBLE(8,2) | No | Total Protein Aktual (g) |
| `fat_g` | DOUBLE(8,2) | No | Total Lemak Aktual (g) |
| `carbs_g` | DOUBLE(8,2) | No | Total Karbohidrat Aktual (g) |
| `fiber_g` | DOUBLE(8,2) | No | Total Serat Aktual (g) |
| `iron_mg` | DOUBLE(8,2) | No | Total Zat Besi Aktual (mg) - Kunci Anemia |
| `calcium_mg` | DOUBLE(8,2) | No | Total Kalsium Aktual (mg) - Kunci Tulang/Gigi |
| `water_g` | DOUBLE(8,2) | No | Total Kadar Air Aktual (g) |
| `ash_g` | DOUBLE(8,2) | No | Total Kadar Abu Aktual (g) |
| `phosphorus_mg` | DOUBLE(8,2) | No | Total Fosfor Aktual (mg) |
| `sodium_mg` | DOUBLE(8,2) | No | Total Natrium Aktual (mg) - Batasan Hipertensi |
| `potassium_mg` | DOUBLE(8,2) | No | Total Kalium Aktual (mg) |
| `copper_mg` | DOUBLE(8,2) | No | Total Tembaga Aktual (mg) |
| `zinc_mg` | DOUBLE(8,2) | No | Total Seng Aktual (mg) - Kunci Pencegahan Stunting |
| `vit_b1_mg` | DOUBLE(8,2) | No | Total Vitamin B1 Aktual (mg) |
| `bdd_persen` | DOUBLE(5,2) | Yes | Rata-rata Bagian Dapat Dimakan (%) |
| `scan_total_latency_ms`| INT | Yes | Total latensi keseluruhan alur scan hidangan (ms) |

### 7.3 Kamus Data Tabel Granular RAG Audit (`rag_audit_logs`)
Tabel `rag_audit_logs` menyimpan setiap kandidat Top-K ($K=5$) yang dievaluasi dalam proses Hybrid RAG untuk setiap komponen makanan, sehingga proses matching TKPI dapat direkonstruksi 100% dan diekspor sebagai dataset riset.

| Grup Parameter | Nama Kolom | Tipe Data | Nullable | Keterangan & Rujukan Teknis |
|---|---|---|---|---|
| **1. Identifiers** | `id` | UUID (PK) | No | Primary Key UUID |
| | `audit_uuid` | UUID (UK) | No | UUID unik global per baris kandidat audit |
| | `scan_uuid` | UUID | No | UUID global untuk korelasi satu sesi scan (Indexed) |
| | `food_log_id` | UUID (FK) | Yes | Foreign key ke `food_logs.id` (`onDelete('set null')`, diisi saat history disimpan) |
| | `user_id` | UUID (FK) | No | Foreign key ke `users.id` (`onDelete('cascade')`, Indexed) |
| | `target_type` | VARCHAR(50) | No | Subjek penerima: `'MOTHER'` atau `'CHILD'` |
| | `target_id` | UUID | No | ID entri profil ibu atau anak |
| | `created_at` | TIMESTAMP | No | Waktu rekaman audit dibuat |
| **2. Input Scan** | `image_name` | VARCHAR(255) | Yes | Nama berkas citra masukan |
| | `image_hash_sha256` | CHAR(64) | Yes | Hash kriptografis SHA-256 berkas citra untuk integritas dataset |
| | `photo_url` | TEXT | Yes | URL foto hidangan |
| | `food_name_detected` | VARCHAR(255) | No | Nama hidangan yang diidentifikasi oleh Google Gemini Vision Flash |
| | `user_notes` | TEXT | Yes | Catatan pengguna |
| **3. Komponen Masukan** | `component_uuid` | UUID | No | UUID unik per komponen makanan (Indexed) |
| | `component_index` | INT | No | Indeks urutan bahan masukan (0, 1, 2, ...) |
| | `detected_name` | VARCHAR(255) | No | Nama komponen terdeteksi oleh Vision AI |
| | `detected_category` | VARCHAR(100) | Yes | Kategori pangan Kemenkes hasil inferensi masukan |
| | `detected_processing` | VARCHAR(50) | Yes | Bentuk pengolahan hasil inferensi masukan |
| | `estimated_weight_grams`| DOUBLE(8,2) | No | Estimasi gramatur bahan dari model visi |
| | `retrieval_query` | TEXT | No | String query yang digunakan untuk dense embedding |
| **4. Metadata Vektor** | `embedding_provider` | VARCHAR(50) | No | Penyedia embedding (`openrouter`) |
| | `embedding_model` | VARCHAR(100) | No | Model embedding aktif (`openai/text-embedding-3-small`) |
| | `embedding_dimension` | INT | No | Dimensi vektor (`1536`) |
| | `vector_database` | VARCHAR(50) | No | Database vektor (`pinecone`) |
| | `vector_index` | VARCHAR(100) | No | Nama index Pinecone (`tkpi-food-nutrition`) |
| | `vector_namespace` | VARCHAR(100) | Yes | Namespace Pinecone yang digunakan |
| | `vector_metric` | VARCHAR(50) | No | Metrik jarak kemiripan (`cosine`) |
| | `top_k` | INT | No | Jumlah kandidat diminta ke Pinecone ($K=5$) |
| **5. Kandidat TKPI** | `candidate_vector_id` | VARCHAR(100) | No | ID vektor pada database Pinecone |
| | `candidate_rank_vector`| INT | No | Peringkat kandidat pada pencarian vektor murni (1 hingga $K$) |
| | `tkpi_code` | VARCHAR(50) | Yes | Kode resmi pangan TKPI (misal: `GP055`, `1010`) |
| | `tkpi_name` | VARCHAR(255) | No | Nama pangan resmi dalam database TKPI |
| | `tkpi_latin_name` | VARCHAR(255) | Yes | Nama taksonomi ilmiah/Latin |
| | `tkpi_category` | VARCHAR(100) | Yes | Kelompok pangan resmi Kemenkes dari metadata TKPI |
| | `tkpi_processing` | VARCHAR(50) | Yes | Klasifikasi bentuk olahan TKPI (`Segar` / `Olahan`) |
| | `tkpi_origin` | VARCHAR(100) | Yes | Wilayah asal/daerah sampel pangan |
| | `tkpi_description` | TEXT | Yes | Deskripsi tekstual karakteristik pangan TKPI |
| **6. Raw Vector Score** | `vector_score` | DECIMAL(12,6)| No | Raw Cosine Similarity dari Pinecone ($S_{\text{vector}} \in [0.0, 1.0]$) |
| **7. Breakdown Leksikal**| `exact_match` | BOOLEAN | No | Bernilai `true` jika nama input sama persis dengan nama kandidat |
| | `exact_match_bonus` | DECIMAL(8,4) | No | Nilai bonus exact match (+0.50) |
| | `substring_match` | BOOLEAN | No | Bernilai `true` jika terjadi pencocokan substring |
| | `substring_match_bonus`| DECIMAL(8,4) | No | Nilai bonus substring match (+0.30) |
| | `matched_token_count` | INT | No | Jumlah token masukan (>2 huruf) yang cocok |
| | `matched_tokens` | JSON | Yes | Array token kata yang cocok |
| | `token_match_bonus` | DECIMAL(8,4) | No | Akumulasi bonus overlap token ($+0.05 \times \text{tokens}$) |
| | `lexical_bonus_total` | DECIMAL(8,4) | No | Total bonus leksikal: $B_{\text{leksikal}} = \text{exact/substr} + \text{token overlap}$ |
| **8. Audit Kategori** | `query_category` | VARCHAR(100) | Yes | Kategori Kemenkes query masukan |
| | `candidate_category` | VARCHAR(100) | Yes | Kategori Kemenkes kandidat TKPI |
| | `category_match` | BOOLEAN | No | Kesesuaian kelompok pangan Kemenkes |
| | `category_penalty` | DECIMAL(8,4) | No | Nilai penalti ketidakcocokan kategori Kemenkes ($P_{\text{kategori}} = 0.60$) |
| | `category_rule_applied`| VARCHAR(50) | No | Aturan kategori yang diterapkan (`NEUTRAL`, `MATCH`, `PENALIZED`) |
| **9. Audit Pengolahan** | `query_processing` | VARCHAR(50) | Yes | Faset bentuk olahan query masukan |
| | `candidate_processing`| VARCHAR(50) | Yes | Faset bentuk olahan kandidat TKPI |
| | `processing_match` | BOOLEAN | No | Kesesuaian faset bentuk olahan |
| | `processing_penalty` | DECIMAL(8,4) | No | Nilai penalti perbedaan bentuk olahan ($P_{\text{bentuk}} = 0.20$) |
| | `processing_rule_applied`| VARCHAR(50)| No | Aturan pengolahan yang diterapkan (`NEUTRAL`, `MATCH`, `PENALIZED`) |
| **10. Final Hybrid Score**| `final_hybrid_score`| DECIMAL(12,6)| No | Skor akhir Hybrid RAG: $S_{\text{final}} = S_{\text{vector}} + B_{\text{leksikal}} - P_{\text{kategori}} - P_{\text{bentuk}}$ |
| | `candidate_rank_final`| INT | No | Peringkat akhir kandidat berdasarkan $S_{\text{final}}$ (1 hingga $K$) |
| **11. Winner Analysis** | `is_vector_top1` | BOOLEAN | No | Indikator apakah kandidat ini rank 1 pada vektor murni |
| | `is_hybrid_top1` | BOOLEAN | No | Indikator apakah kandidat ini rank 1 pada Hybrid RAG |
| | `rerank_changed_winner`| BOOLEAN | No | Indikator apakah reranker mengubah pemenang dibandingkan vektor murni |
| | `is_selected` | BOOLEAN | No | Menandakan kandidat terpilih akhir untuk penghitungan nutrisi (`is_selected = true`) |
| **12. Snapshot TKPI /100g**| `tkpi_energy_kcal_100g` s/d `tkpi_vit_b1_mg_100g` | DOUBLE | No | 15 parameter nutrisi baku TKPI per 100g (Kalori, Protein, Lemak, Karbohidrat, Serat, Air, Abu, Kalsium, Fosfor, Zat Besi, Natrium, Kalium, Tembaga, Seng, Vit B1) — Tersedia untuk SEMUA Top-K |
| | `tkpi_bdd_percent` | DOUBLE | Yes | Bagian Dapat Dimakan baku TKPI (%) |
| **13. Nutrisi Aktual Terskala**| `portion_multiplier` | DOUBLE | No | Faktor pengali porsi: $\text{berat\_gram} / 100.0$ |
| | `actual_energy_kcal` s/d `actual_vit_b1_mg` | DOUBLE | Yes | 15 parameter nutrisi aktual setelah dikalikan porsi. **Catatan Null-Policy:** Hanya diisi jika `is_selected = true`. Jika `is_selected = false`, seluruh nilai `actual_*` bernilai `NULL` secara ketat agar tidak bias dalam dataset penelitian. |
| **14. Ground Truth Riset**| `ground_truth_tkpi_code`| VARCHAR(50)| Yes | Kode TKPI acuan yang dianotasi oleh pakar gizi/peneliti |
| | `ground_truth_tkpi_name`| VARCHAR(255)| Yes | Nama pangan TKPI yang dianggap benar oleh peneliti |
| | `ground_truth_category`| VARCHAR(100)| Yes | Kategori acuan ground truth |
| | `ground_truth_processing`| VARCHAR(50)| Yes | Bentuk olahan acuan ground truth |
| | `is_correct_vector` | BOOLEAN | Yes | Anotasi apakah vektor murni memilih kandidat benar |
| | `is_correct_hybrid` | BOOLEAN | Yes | Anotasi apakah Hybrid RAG memilih kandidat benar |
| | `audited_by` | VARCHAR(100) | Yes | Identitas peneliti / pakar yang memverifikasi |
| | `audited_at` | TIMESTAMP | Yes | Waktu verifikasi anotasi |
| | `audit_notes` | TEXT | Yes | Catatan justifikasi dari peneliti |
| **15. Versioning** | `scoring_version` | VARCHAR(50) | No | Versi formula scoring (`hybrid-rag-v1`) |
| | `pipeline_version` | VARCHAR(50) | No | Versi pipeline scanning (`v1.0` / `v2.1_rag_audit`) |
| | `app_version` | VARCHAR(50) | Yes | Versi aplikasi klien |
| **16. Latency Audit** | `embedding_latency_ms` | INT | Yes | Latensi pembuatan dense embedding (ms) |
| | `pinecone_latency_ms` | INT | Yes | Latensi query vektor ke Pinecone (ms) |
| | `reranking_latency_ms` | INT | Yes | Latensi komputasi Two-Tier Reranker per komponen (ms) |
| | `component_total_latency_ms`| INT | Yes | Total latensi pemrosesan satu komponen masukan (ms) |
| | `scan_total_latency_ms`| INT | Yes | Total latensi *end-to-end* keseluruhan proses satu sesi scan hidangan (ms) |
| **17. Status Transaksi**| `audit_status` | ENUM | No | Status integritas audit (`COMPLETE`, `PARTIAL`, `FAILED`) |
| | `audit_error_message` | TEXT | Yes | Pesan kesalahan jika terjadi kegagalan audit |

### 7.4 Struktur JSON `composition_details` (Audit Chain & Backward Compatibility)
Kolom `composition_details` pada `food_logs` dipertahankan 100% untuk kompatibilitas ke belakang (*backward compatibility*) dengan aplikasi mobile Flutter dan riwayat historis. Kolom ini menyimpan ringkasan kandidat pemenang (`is_winner = true`) untuk setiap komponen hidangan:

```json
[
  {
    "detected_name": "Ikan Betok",
    "detected_category": "Ikan, kerang & udang",
    "detected_processing": "Olahan",
    "matched_name": "Betok wadi, masakan (Climbing gouramy)",
    "kode": "GP055",
    "nama_latin": "Anabas testudineus",
    "asal": "Kalimantan Tengah",
    "kategori": "Ikan/Kerang/Udang dll",
    "tipe_bahan": "Olahan (Processed)",
    "keterangan": "Ikan betok yang dibersihkan lalu difermentasi dengan garam...",
    "bdd_persen": 100.0,
    "rag_score": 1.250,
    "vector_score": 0.850,
    "bonus_leksikal": 0.400,
    "penalti_kategori": 0.000,
    "penalti_bentuk": 0.000,
    "weight_grams": 100.0,
    "calories_kcal": 145.0,
    "protein_g": 16.3,
    "fat_g": 7.0,
    "carbs_g": 4.1,
    "fiber_g": 0.0,
    "iron_mg": 1.8,
    "calcium_mg": 405.0,
    "water_g": 69.2,
    "ash_g": 3.4,
    "phosphorus_mg": 523.0,
    "sodium_mg": 69.0,
    "potassium_mg": 203.0,
    "copper_mg": 1.0,
    "zinc_mg": 1.3,
    "vit_b1_mg": 0.22
  }
]
```

---

# 8. SPESIFIKASI KONTRAK API RESTFUL

### 8.1 Endpoint Autentikasi & Profil
* `POST /api/auth/register` : Pendaftaran pengguna baru.
* `POST /api/auth/login` : Autentikasi pengguna & penerbitan Sanctum Bearer Token.
* `GET /api/profile` : Mengambil data pengguna beserta relasi `mother_profiles` dan `child_profiles`.

### 8.2 Endpoint Pipeline RAG Multimodal (`POST /api/scan`)
* **URL:** `/api/scan`
* **Method:** `POST`
* **Headers:** `Authorization: Bearer <Sanctum_Token>`, `Accept: application/json`
* **Content-Type:** `multipart/form-data`
* **Payload:**
  * `image`: Berkas biner citra masakan (JPG/PNG, max 10MB).
  * `user_notes`: Catatan taksiran porsi pengguna verbatim (misal: `"1 piring sedang"`).
  * `target_type`: Target subjek (`"MOTHER"` atau `"CHILD"`).
  * `target_id`: ID profil subjek (`mother_profiles.id` atau `child_profiles.id`).
* **Struktur Respon Sukses (HTTP 201 Created):**
  ```json
  {
    "message": "Analisis berhasil",
    "data": {
      "scan_uuid": "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d",
      "target_type": "MOTHER",
      "target_id": 1,
      "photo_url": "https://be2-gizilens.maulanaap.my.id/storage/food_logs/abc.jpg",
      "image_name": "abc.jpg",
      "user_notes": "porsi makan siang 1 mangkok",
      "food_name_detected": "Sayur Bening Bayam dan Tempe Goreng",
      "notes": "Pilihan menu sangat baik untuk memenuhi kebutuhan asam folat dan zat besi...",
      "recommendation_status": "DIANJURKAN",
      "calories_kcal": 280.50,
      "protein_g": 18.20,
      "fat_g": 9.10,
      "carbs_g": 31.40,
      "iron_mg": 4.20,
      "calcium_mg": 210.00,
      "zinc_mg": 2.10,
      "composition_details": [...]
    }
  }
  ```

### 8.3 Endpoint Riwayat Konsumsi Makanan (`POST & GET /api/food-logs`)
* **`POST /api/food-logs`** : Menyimpan hasil scan yang telah diverifikasi pengguna ke riwayat permanen.
  * **Payload:** Menyertakan `scan_uuid` bersama data nutrisi dan `composition_details`.
  * **Sinkronisasi Database:** Menautkan `rag_audit_logs.food_log_id` secara atomik dengan entri `food_logs` yang baru dibuat melalui `scan_uuid`.
* **`GET /api/food-logs`** : Mengambil daftar riwayat konsumsi makanan pengguna terautentikasi (dengan filter tanggal & pagination).

### 8.4 Endpoint Ekspor Dataset Penelitian
Gizilens menyediakan dua mekanisme ekspor CSV terpisah yang dioptimalkan dengan **UTF-8 BOM** (agar kompatibel langsung dengan Microsoft Excel tanpa kendala encoding karakter) dan **Streamed Response** (efisiensi memori tinggi):

#### 1. CSV 1: Dataset Ringkasan Scan (`GET /api/food-logs/export-csv` atau `/api/food-logs/export`)
* **Nama Berkas:** `gizilens_scan_summary_YYYYMMDD_HHmmss.csv`
* **Granularitas:** 1 Baris = 1 Sesi Scan / 1 Log Makanan (`food_logs`).
* **Jumlah Kolom:** 43 Kolom.
* **Query Parameters:** `start_date` (YYYY-MM-DD), `end_date` (YYYY-MM-DD), `target_type` (`MOTHER`/`CHILD`), `scan_uuid`.

#### 2. CSV 2: Dataset Audit Granular Top-K Hybrid RAG (`GET /api/rag-audit/export`)
* **Nama Berkas:** `gizilens_rag_audit_YYYYMMDD_HHmmss.csv`
* **Granularitas:** 1 Baris = 1 Kandidat TKPI dari Komponen Makanan (`rag_audit_logs`).
* **Jumlah Kolom:** 104 Kolom komprehensif.
* **Query Parameters:** `scan_uuid`, `food_log_id`, `only_winners` (`1`/`0`), `start_date`, `end_date`.

### 8.5 Endpoint Evaluasi & Ground Truth RAG
* **`GET /api/rag-audit`** : Mengambil riwayat log audit RAG dengan filter `scan_uuid`, `food_log_id`, `only_winners`, `start_date`, `end_date` (paginated).
* **`GET /api/rag-audit/{id}`** : Mengambil detail satu kandidat RAG audit trail secara mendalam.
* **`PATCH /api/rag-audit/{id}/ground-truth`** : Memperbarui anotasi kebenaran (*ground truth annotation*) oleh peneliti/pakar gizi.
  * **Payload:**
    ```json
    {
      "ground_truth_tkpi_code": "GP055",
      "ground_truth_name": "Betok wadi, masakan",
      "is_correct_top1": true,
      "is_correct_top3": true,
      "is_correct_top5": true,
      "annotator_notes": "Sesuai dengan hidangan tradisional Kalimantan Tengah",
      "annotated_by": "Dr. Nutrisi"
    }
    ```
  * **Integritas Data:** Nilai skor operasional (`vector_score`, `final_hybrid_score`, latensi, dll.) bersifat *immutable* dan tidak berubah saat anotasi ground truth diperbarui.

---

# 9. SISTEM PELAPORAN AUDIT RAG (PDF & DUAL CSV DATASET)

### 9.1 Laporan Audit Klinis Format PDF (Client-side Rendering)
Dihasilkan secara instan oleh modul [`pdf_service.dart`](file:///Users/m/Documents/01.%20Folder%20Kuliah/00.%20Tugas%20Akhir/Mobile%20App/gizilens-flutter/lib/core/services/pdf_service.dart) pada aplikasi mobile Flutter:
* **Panel Identitas & Input Ganda:** Mencantumkan nama file citra, hash/UUID, dan catatan porsi verbatim pengguna.
* **Tabel Audit RAG Multidimensi:** Menampilkan perbandingan bahan masukan, kelompok Kemenkes, kode TKPI terpilih, dekomposisi formula skor RAG ($\mathcal{S}_{\text{final}}, \mathcal{S}_{\text{vec}}, \mathcal{B}_{\text{lek}}, \mathcal{P}_{\text{kat}}, \mathcal{P}_{\text{bntk}}$), gramatur porsi, serta nutrisi mikro esensial.
* **Kotak Landasan Ilmiah:** Menyajikan formula matematis baku dan sitasi resmi (**Permenkes 41/2014 & FAO/INFOODS**) untuk keperluan telaah akademis dan sidang tugas akhir.

### 9.2 CSV 1: Dataset Ringkasan Scan (`gizilens_scan_summary.csv`, 43 Kolom)
Tabel ringkasan agregat tingkat sesi scan / hidangan (`food_logs`), mencakup 43 kolom terstruktur:
1. `No`
2. `Scan UUID`
3. `Food Log ID`
4. `User ID`
5. `Target Type`
6. `Target ID`
7. `Waktu Konsumsi`
8. `Nama Subjek`
9. `Kondisi Klinis`
10. `Riwayat Alergi`
11. `Nama File Citra`
12. `Image SHA256`
13. `Photo URL`
14. `User Note`
15. `Makanan Terdeteksi`
16. `Jumlah Komponen Terdeteksi`
17. `Status Rekomendasi AI`
18. `Kalori (kkal)`
19. `Protein (g)`
20. `Lemak (g)`
21. `Karbohidrat (g)`
22. `Serat (g)`
23. `Zat Besi (mg)`
24. `Kalsium (mg)`
25. `Air (g)`
26. `Abu (g)`
27. `Fosfor (mg)`
28. `Natrium (mg)`
29. `Kalium (mg)`
30. `Tembaga (mg)`
31. `Seng (mg)`
32. `Vit B1 (mg)`
33. `BDD (%)`
34. `Rincian Komposisi TKPI`
35. `Rata-rata Raw Vector Score`
36. `Rata-rata Final Hybrid Score`
37. `Jumlah Rerank Changed Winner`
38. `Scoring Version`
39. `Embedding Model`
40. `Top-K`
41. `Alasan Rekomendasi AI`
42. `Total Latensi Scan (ms)`
43. `Created At`

### 9.3 CSV 2: Dataset Audit Granular Top-K Hybrid RAG (`gizilens_rag_audit.csv`, 104 Kolom)
Tabel evaluasi retrieval granular tingkat kandidat (seluruh $K=5$ kandidat per komponen masukan) untuk keperluan penelitian AI/RAG komprehensif, mencakup tepat **104 Kolom**:
* **1. Identitas Sesi & Audit (8 Kolom):** `Audit ID`, `Audit UUID`, `Scan UUID`, `Food Log ID`, `User ID`, `Target Type`, `Target ID`, `Created At`.
* **2. Input Scan (5 Kolom):** `Image Name`, `Image Hash SHA256`, `Photo URL`, `User Notes`, `Food Name Detected`.
* **3. Komponen Masukan Vision AI (7 Kolom):** `Component UUID`, `Component Index`, `Detected Name`, `Detected Category`, `Detected Processing`, `Estimated Weight Grams`, `Retrieval Query`.
* **4. Konfigurasi Vektor & Model (10 Kolom):** `Embedding Provider`, `Embedding Model`, `Embedding Dimension`, `Vector Database`, `Vector Index`, `Vector Namespace`, `Vector Metric`, `Top K`, `Scoring Version`, `Pipeline Version`.
* **5. Data Kandidat TKPI (8 Kolom):** `Candidate Vector ID`, `Candidate Rank Vector`, `TKPI Code`, `TKPI Name`, `TKPI Latin Name`, `TKPI Category`, `TKPI Processing`, `TKPI Origin`.
* **6. Snapshot Nilai Gizi TKPI Baku per 100g (16 Kolom):** `TKPI Energy kcal/100g`, `TKPI Protein g/100g`, `TKPI Fat g/100g`, `TKPI Carbs g/100g`, `TKPI Fiber g/100g`, `TKPI Water g/100g`, `TKPI Ash g/100g`, `TKPI Calcium mg/100g`, `TKPI Phosphorus mg/100g`, `TKPI Iron mg/100g`, `TKPI Sodium mg/100g`, `TKPI Potassium mg/100g`, `TKPI Copper mg/100g`, `TKPI Zinc mg/100g`, `TKPI Vit B1 mg/100g`, `TKPI BDD %`. *(Tersedia lengkap untuk SEMUA kandidat Top-K).*
* **7. Skor Semantik Vektor (1 Kolom):** `Raw Vector Score`.
* **8. Dekomposisi Skor Leksikal (8 Kolom):** `Exact Match`, `Exact Bonus`, `Substring Match`, `Substring Bonus`, `Matched Token Count`, `Matched Tokens`, `Token Bonus`, `Lexical Bonus Total`.
* **9. Kendala Kategori Kemenkes (3 Kolom):** `Category Match`, `Category Rule`, `Category Penalty`.
* **10. Kendala Faset Pengolahan (3 Kolom):** `Processing Match`, `Processing Rule`, `Processing Penalty`.
* **11. Hasil Hybrid RAG & Winner (6 Kolom):** `Final Hybrid Score`, `Final Hybrid Rank`, `Is Vector Top1`, `Is Hybrid Top1`, `Rerank Changed Winner`, `Is Selected`.
* **12. Nilai Nutrisi Aktual Terskala (15 Kolom):** `Actual Energy kcal`, `Actual Protein g`, `Actual Fat g`, `Actual Carbs g`, `Actual Fiber g`, `Actual Water g`, `Actual Ash g`, `Actual Calcium mg`, `Actual Phosphorus mg`, `Actual Iron mg`, `Actual Sodium mg`, `Actual Potassium mg`, `Actual Copper mg`, `Actual Zinc mg`, `Actual Vit B1 mg`. *(Kebijakan Ketat NULL: Hanya diisi untuk kandidat terpilih `Is Selected = TRUE`. Untuk kandidat tidak terpilih `Is Selected = FALSE`, seluruh 15 field bernilai `NULL` secara ketat untuk menjamin integritas data riset).*
* **13. Ground Truth & Anotasi Riset (9 Kolom):** `Ground Truth TKPI Code`, `Ground Truth TKPI Name`, `Ground Truth Category`, `Ground Truth Processing`, `Vector Correct`, `Hybrid Correct`, `Audited By`, `Audited At`, `Audit Notes`.
* **14. Evaluasi Kinerja & Profil Latensi (5 Kolom):** `Embedding Latency ms`, `Pinecone Latency ms`, `Reranking Latency ms`, `Component Total Latency ms`, `Scan Total Latency ms`.

---

# 10. RANCANGAN PENGUJIAN AKADEMIS & METRIK EVALUASI

### 10.1 Metrik Kuantitatif Information Retrieval & Hybrid RAG
Untuk pengujian empiris pada Bab IV Skripsi:
1. **Top-K Accuracy / Hit Rate at K ($HR@K$ / $\text{Recall}@K$):**
   $$HR@K = \frac{1}{N} \sum_{i=1}^N \mathbb{I}(\text{posisi}(c^*) \le K)$$
   Mengukur probabilitas kandidat TKPI yang benar berada dalam $K$ kandidat teratas ($K=1, 3, 5$).
2. **Mean Reciprocal Rank (MRR):**
   $$MRR = \frac{1}{N} \sum_{i=1}^N \frac{1}{\text{rank}_i}$$
   Mengukur seberapa tinggi posisi rata-rata kandidat TKPI yang benar dalam daftar rekomendasi.
3. **Normalized Discounted Cumulative Gain at K (NDCG@K):**
   $$\text{DCG}@K = \sum_{i=1}^K \frac{2^{\text{rel}_i} - 1}{\log_2(i + 1)}, \quad \text{NDCG}@K = \frac{\text{DCG}@K}{\text{IDCG}@K}$$
   Mengukur kualitas pemeringkatan dengan memberikan bobot lebih tinggi pada kandidat relevan di peringkat teratas.

### 10.2 Metrik Evaluasi Two-Tier Reranker vs Vektor Murni
Untuk membuktikan signifikansi kontribusi Two-Tier Heuristic Reranker:
1. **Rerank Winner Shift Rate ($\Delta_{\text{winner}}$):**
   $$\Delta_{\text{winner}} = \frac{1}{N_{\text{comp}}} \sum_{j=1}^{N_{\text{comp}}} \mathbb{I}(\text{is\_vector\_top1} \neq \text{is\_hybrid\_top1})$$
   Mengukur persentase kasus di mana reranker berhasil mengoreksi pemenang retrieval vektor murni akibat diskrepansi taksonomi atau bentuk pengolahan pangan.
2. **Category Discrepancy Elimination Rate:**
   $$\text{CDER} = 100\% - \left( \frac{N_{\text{mismatch\_hybrid}}}{N_{\text{total}}} \times 100\% \right)$$
   Mengukur efektivitas penalti $P_{\text{kategori}} = 0.60$ dalam mengeliminasi kandidat lintas kelompok pangan Kemenkes (target: $100\%$).
3. **Processing Facet Alignment Rate:**
   Mengukur efektivitas penalti $P_{\text{bentuk}} = 0.20$ dalam membedakan bahan mentah/segar vs bahan olahan pabrikan.

### 10.3 Metrik Presisi Nutrisi & Ground Truth Agreement
1. **Precision, Recall, dan F1-Score Anotasi:**
   $$\text{Precision} = \frac{TP}{TP + FP}, \quad \text{Recall} = \frac{TP}{TP + FN}, \quad F_1 = 2 \times \frac{\text{Precision} \times \text{Recall}}{\text{Precision} + \text{Recall}}$$
2. **Mean Absolute Percentage Error (MAPE) Nilai Gizi:**
   $$\text{MAPE} = \frac{1}{M} \sum_{j=1}^M \left| \frac{Y_{\text{ground\_truth}} - Y_{\text{prediksi}}}{Y_{\text{ground\_truth}}} \right| \times 100\%$$
   Dihitung untuk 16 parameter nutrisi TKPI (khususnya zat besi, seng, protein, dan kalori pencegah stunting).
3. **Analisis Profil Latensi Komputasi:**
   Mengukur efisiensi *end-to-end* sistem dengan dekomposisi waktu respon:
   $$T_{\text{total}} = T_{\text{vision}} + \sum_{j=1}^{M} \left( T_{\text{embedding}, j} + T_{\text{pinecone}, j} + T_{\text{rerank}, j} \right)$$

### 10.4 Matriks Pengujian Kasus Ekstrem & Anomali Pangan
| Skenario Uji | Masukan Masakan | Kandidat Vektor Naif | Hasil Two-Tier RAG Baru | Status Kelulusan Logika |
|---|---|---|---|---|
| **Eliminasi Lintas Kategori** | "Sayur Brokoli Rebus" | *Spaghetti* ($\mathcal{S}_{\text{vec}} = 0.55$) | Dikenai $\mathcal{P}_{\text{kategori}} = -0.60 \to$ Gugur. Terpilih: "Brokoli, segar" | **LULUS (100% Tereliminasi)** |
| **Pembedaan Faset Olahan** | "Kentang Rebus" | *Keripik Kentang* ($\mathcal{S}_{\text{vec}} = 0.82$) | Dikenai $\mathcal{P}_{\text{bentuk}} = -0.20 \to$ Terpilih: "Kentang, segar/rebus" | **LULUS (Faset Segar Terjaga)** |
| **Fermentasi Tradisional** | "Betok Wadi Masakan" | *Ikan Mas Goreng* | Terpilih: "Betok wadi, masakan (GP055)" | **LULUS (Exact TKPI Match)** |
| **Allergy Hard Boundary** | Foto Udang (Alergi: Udang) | Status Keputusan AI | Terkunci mutlak pada `HINDARI` | **LULUS (Medical Safety Active)** |
| **Non-Food Image Filter** | Foto Air Terjun / Ruangan | Ekstraksi Pangan | HTTP 400: *"Ini adalah gambar Air Terjun bukan makanan..."* | **LULUS (Early Exit Safety)** |

---

*Dokumentasi ini dirancang khusus agar model AI (LLM) dan peneliti dapat langsung memahami arsitektur, basis kode, formula matematis, skema audit trail, serta metodologi evaluasi sistem Gizilens secara komprehensif tanpa memerlukan berkas eksternal tambahan.*
