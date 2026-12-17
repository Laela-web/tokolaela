
<?php
session_start();

/* =====================================
   TOKO LAELA - WEBSITE TOKO ONLINE
   ===================================== */

$produk = [
    [
        "id" => 1,
        "nama" => "Rak Sepatu Besi 3 Tingkat",
        "kategori" => "TKR",
        "harga" => 155000,
        "gambar" => "rak",
        "deskripsi" => "Rak sepatu besi praktis untuk menyimpan sepatu."
    ],
    [
        "id" => 2,
        "nama" => "Rak Sepatu Besi 4 Tingkat",
        "kategori" => "TKR",
        "harga" => 200000,
        "gambar" => "rak",
        "deskripsi" => "Rak sepatu dengan kapasitas penyimpanan lebih banyak."
    ],
    [
        "id" => 3,
        "nama" => "Rak Sepatu Custom",
        "kategori" => "TKR",
        "harga" => 250000,
        "gambar" => "rak",
        "deskripsi" => "Rak sepatu dengan desain sesuai permintaan."
    ],
    [
        "id" => 4,
        "nama" => "Mesin Potong Rumput",
        "kategori" => "TITL",
        "harga" => 500000,
        "gambar" => "mesin",
        "deskripsi" => "Alat bantu perawatan rumput."
    ],
    [
        "id" => 5,
        "nama" => "Kaos Sablon Satu Sisi",
        "kategori" => "DKV",
        "harga" => 75000,
        "gambar" => "kaos",
        "deskripsi" => "Kaos dengan desain sablon satu sisi."
    ],
    [
        "id" => 6,
        "nama" => "Kaos Sablon Dua Sisi",
        "kategori" => "DKV",
        "harga" => 140000,
        "gambar" => "kaos",
        "deskripsi" => "Kaos sablon bagian depan dan belakang."
    ],
    [
        "id" => 7,
        "nama" => "Kaos Desain Custom",
        "kategori" => "DKV",
        "harga" => 100000,
        "gambar" => "kaos",
        "deskripsi" => "Kaos dengan desain sesuai keinginan."
    ]
];

function rupiah($angka) {
    return "Rp" . number_format($angka, 0, ',', '.');
}

/*
 * KONFIGURASI TOKO:
 * Simpan key Midtrans di environment server, jangan di JavaScript/frontend.
 * MIDTRANS_SERVER_KEY dan MIDTRANS_CLIENT_KEY didapat dari dashboard Midtrans.
 */
define('WHATSAPP_ADMIN', '628xxxxxxxxxx'); // GANTI dengan nomor WhatsApp admin
define('MIDTRANS_SERVER_KEY', getenv('MIDTRANS_SERVER_KEY') ?: '');
define('MIDTRANS_CLIENT_KEY', getenv('MIDTRANS_CLIENT_KEY') ?: '');
define('MIDTRANS_PRODUCTION', getenv('MIDTRANS_PRODUCTION') === 'true');

function buatSnapToken($transaksi) {
    if (!MIDTRANS_SERVER_KEY || !MIDTRANS_CLIENT_KEY) {
        throw new Exception('Server Key dan Client Key Midtrans belum dikonfigurasi di server.');
    }

    $baseUrl = MIDTRANS_PRODUCTION
        ? 'https://app.midtrans.com/snap/v1/transactions'
        : 'https://app.sandbox.midtrans.com/snap/v1/transactions';

    $items = [];
    foreach ($transaksi['items'] as $item) {
        $items[] = [
            'id' => (string)$item['produk']['id'],
            'price' => (int)$item['produk']['harga'],
            'quantity' => (int)$item['jumlah'],
            'name' => substr($item['produk']['nama'], 0, 50)
        ];
    }

    $payload = [
        // Hanya tampilkan OVO, DANA, GoPay, dan QRIS.
        // Kartu debit/kredit serta Virtual Account tidak diaktifkan.
        'enabled_payments' => ['ovo', 'dana', 'gopay', 'other_qris'],
        'transaction_details' => [
            'order_id' => $transaksi['nomor'],
            'gross_amount' => (int)$transaksi['total']
        ],
        'item_details' => $items,
        'customer_details' => [
            'first_name' => $transaksi['nama'],
            'phone' => $transaksi['telepon'],
            'billing_address' => ['address' => $transaksi['alamat']],
            'shipping_address' => ['address' => $transaksi['alamat']]
        ]
    ];

    $ch = curl_init($baseUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Basic ' . base64_encode(MIDTRANS_SERVER_KEY . ':')
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 30
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($response === false) {
        throw new Exception('Gagal menghubungi Midtrans: ' . $curlError);
    }

    $result = json_decode($response, true);
    if ($httpCode < 200 || $httpCode >= 300 || empty($result['token'])) {
        $message = $result['error_messages'][0] ?? 'Respons Midtrans tidak valid.';
        throw new Exception('Midtrans: ' . $message);
    }

    return $result['token'];
}

function e($teks) {
    return htmlspecialchars((string)$teks, ENT_QUOTES, 'UTF-8');
}

/* PENYIMPANAN PESANAN AGAR BISA DILACAK SETELAH HALAMAN DITUTUP */
define('FILE_PESANAN', __DIR__ . '/pesanan_toko_laela.json');

function bacaSemuaPesanan() {
    if (!file_exists(FILE_PESANAN)) {
        return [];
    }

    $isi = file_get_contents(FILE_PESANAN);
    $data = json_decode($isi ?: '[]', true);
    return is_array($data) ? $data : [];
}

function simpanSemuaPesanan($pesanan) {
    $hasil = file_put_contents(
        FILE_PESANAN,
        json_encode($pesanan, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        LOCK_EX
    );

    if ($hasil === false) {
        throw new Exception('Pesanan tidak dapat disimpan. Pastikan folder website memiliki izin tulis.');
    }
}

function simpanPesanan($transaksi) {
    $semua = bacaSemuaPesanan();
    $semua[$transaksi['nomor']] = $transaksi;
    simpanSemuaPesanan($semua);
}

function ambilPesanan($nomor, $telepon) {
    $semua = bacaSemuaPesanan();
    $data = $semua[$nomor] ?? null;

    if (!$data) {
        return null;
    }

    $teleponInput = preg_replace('/\\D+/', '', $telepon);
    $teleponTersimpan = preg_replace('/\\D+/', '', $data['telepon'] ?? '');

    return hash_equals($teleponTersimpan, $teleponInput) ? $data : null;
}

function gambar($jenis) {
    if ($jenis === "rak") {
        return '<svg viewBox="0 0 300 210" aria-label="Ilustrasi rak sepatu">
        <ellipse cx="150" cy="190" rx="100" ry="9" fill="#ead9cc"/>
        <g stroke="#70464f" stroke-width="9" stroke-linecap="round" fill="none">
        <path d="M75 30V180M225 30V180M75 75H225M75 125H225M75 175H225"/>
        </g>
        <g fill="#d99b77">
        <path d="M95 59h55l15 12H95zM165 59h42l12 12h-54z"/>
        <path d="M95 109h55l15 12H95zM165 109h42l12 12h-54z"/>
        <path d="M95 159h55l15 12H95zM165 159h42l12 12h-54z"/>
        </g></svg>';
    }

    if ($jenis === "mesin") {
        return '<svg viewBox="0 0 300 210" aria-label="Ilustrasi mesin potong rumput">
        <ellipse cx="150" cy="190" rx="100" ry="9" fill="#ead9cc"/>
        <circle cx="95" cy="160" r="23" fill="#70464f"/>
        <circle cx="210" cy="160" r="23" fill="#70464f"/>
        <path d="M95 140L120 85H200L220 140Z" fill="#df8fa8" stroke="#70464f" stroke-width="5"/>
        <path d="M135 85L115 40H160L185 85" fill="none" stroke="#70464f" stroke-width="8" stroke-linecap="round"/>
        <path d="M115 40L100 22M160 40L180 22" stroke="#70464f" stroke-width="7" stroke-linecap="round"/>
        </svg>';
    }

    return '<svg viewBox="0 0 300 210" aria-label="Ilustrasi kaos sablon">
    <ellipse cx="150" cy="190" rx="90" ry="9" fill="#ead9cc"/>
    <path d="M105 30L60 55L80 100L105 90V175H195V90L220 100L240 55L195 30L175 48H125Z"
    fill="#f6cbd3" stroke="#70464f" stroke-width="6" stroke-linejoin="round"/>
    <path d="M125 30Q150 65 175 30" fill="none" stroke="#70464f" stroke-width="5"/>
    <rect x="130" y="90" width="40" height="35" rx="5" fill="#d4ad72"/>
    </svg>';
}

/* KERANJANG */
if (!isset($_SESSION['keranjang'])) {
    $_SESSION['keranjang'] = [];
}

if (isset($_GET['tambah'])) {
    $id = (int)$_GET['tambah'];

    foreach ($produk as $p) {
        if ($p['id'] === $id) {
            $_SESSION['keranjang'][$id] =
                ($_SESSION['keranjang'][$id] ?? 0) + 1;
            break;
        }
    }

    header("Location: index.php#katalog");
    exit;
}

if (isset($_GET['kurang'])) {
    $id = (int)$_GET['kurang'];

    if (isset($_SESSION['keranjang'][$id])) {
        $_SESSION['keranjang'][$id]--;

        if ($_SESSION['keranjang'][$id] <= 0) {
            unset($_SESSION['keranjang'][$id]);
        }
    }

    header("Location: index.php#keranjang");
    exit;
}

if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    unset($_SESSION['keranjang'][$id]);

    header("Location: index.php#keranjang");
    exit;
}

if (isset($_GET['kosongkan'])) {
    $_SESSION['keranjang'] = [];

    header("Location: index.php#keranjang");
    exit;
}

/* HITUNG KERANJANG */
$total = 0;
$totalItem = 0;
$isiKeranjang = [];

foreach ($produk as $p) {
    $jumlah = $_SESSION['keranjang'][$p['id']] ?? 0;

    if ($jumlah > 0) {
        $subtotal = $p['harga'] * $jumlah;
        $total += $subtotal;
        $totalItem += $jumlah;

        $isiKeranjang[] = [
            "produk" => $p,
            "jumlah" => $jumlah,
            "subtotal" => $subtotal
        ];
    }
}

/* LACAK DAN BATALKAN PESANAN */
$pesanError = "";
$pesanInfo = "";
$pesananDilacak = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['lacak_pesanan'])) {
    $nomorCari = strtoupper(trim($_POST['nomor_pesanan'] ?? ''));
    $teleponCari = trim($_POST['telepon_lacak'] ?? '');

    if ($nomorCari && $teleponCari) {
        $pesananDilacak = ambilPesanan($nomorCari, $teleponCari);
    }

    if (!$pesananDilacak) {
        $pesanError = 'Pesanan tidak ditemukan. Periksa nomor pesanan dan nomor telepon.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['batalkan_pesanan'])) {
    $nomorBatal = strtoupper(trim($_POST['nomor_batal'] ?? ''));
    $teleponBatal = trim($_POST['telepon_batal'] ?? '');
    $semuaPesanan = bacaSemuaPesanan();
    $dataBatal = ambilPesanan($nomorBatal, $teleponBatal);

    if (!$dataBatal) {
        $pesanError = 'Pesanan tidak ditemukan atau data telepon tidak cocok.';
    } elseif (in_array($dataBatal['status'], ['Dibatalkan', 'Pesanan selesai'], true)) {
        $pesanError = 'Pesanan ini tidak dapat dibatalkan.';
        $pesananDilacak = $dataBatal;
    } else {
        $dataBatal['status'] = 'Dibatalkan';
        $dataBatal['riwayat_status'][] = [
            'status' => 'Dibatalkan',
            'tanggal' => date('d-m-Y H:i:s')
        ];
        $semuaPesanan[$nomorBatal] = $dataBatal;
        simpanSemuaPesanan($semuaPesanan);
        $pesananDilacak = $dataBatal;
        $pesanInfo = 'Pesanan berhasil dibatalkan.';
    }
}

/* CHECKOUT */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['checkout'])) {
    $nama = trim($_POST['nama'] ?? '');
    $telepon = trim($_POST['telepon'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $metode = $_POST['metode'] ?? '';

    if (!$nama || !$telepon || !$alamat || !$metode || !$isiKeranjang) {
        $pesanError = "Lengkapi data pembelian dan keranjang terlebih dahulu.";
    } elseif (!in_array($metode, ['Midtrans', 'COD'], true)) {
        $pesanError = "Metode pembayaran tidak valid.";
    } else {
        $nomor = "TL-" . date("YmdHis") . "-" . random_int(100, 999);
        $tanggal = date("d-m-Y H:i:s");

        $transaksiBaru = [
            "nomor" => $nomor,
            "tanggal" => $tanggal,
            "nama" => $nama,
            "telepon" => $telepon,
            "alamat" => $alamat,
            "metode" => $metode,
            "status" => "Pesanan dibuat",
            "riwayat_status" => [
                [
                    "status" => "Pesanan dibuat",
                    "tanggal" => $tanggal
                ],
                [
                    "status" => "Menunggu konfirmasi admin",
                    "tanggal" => $tanggal
                ]
            ],
            "items" => $isiKeranjang,
            "total" => $total
        ];

        try {
            if ($metode === 'Midtrans') {
                $transaksiBaru['snap_token'] = buatSnapToken($transaksiBaru);
            }

            simpanPesanan($transaksiBaru);
            $_SESSION['transaksi'] = $transaksiBaru;
            $_SESSION['keranjang'] = [];

            header("Location: index.php?struk=1#struk");
            exit;
        } catch (Exception $e) {
            $pesanError = $e->getMessage();
        }
    }
}

$transaksi = $_SESSION['transaksi'] ?? null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Toko Laela - Toko Online</title>

<style>
:root {
    --pink:#df8fa8;
    --pink-muda:#f8e5e9;
    --cream:#fff8ef;
    --coklat:#70464f;
    --coklat-muda:#98777a;
    --putih:#fff;
    --shadow:0 7px 25px rgba(70,40,40,.09);
}

* {
    box-sizing:border-box;
    margin:0;
    padding:0;
}

html {
    scroll-behavior:smooth;
}

body {
    font-family:Arial,sans-serif;
    background:var(--cream);
    color:var(--coklat);
}

a {
    text-decoration:none;
    color:inherit;
}

.container {
    width:92%;
    max-width:1150px;
    margin:auto;
}

header {
    background:white;
    position:sticky;
    top:0;
    z-index:100;
    box-shadow:var(--shadow);
}

.navbar {
    min-height:75px;
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:20px;
}

.logo {
    font-size:23px;
    font-weight:900;
    color:var(--coklat);
}

.logo span {
    color:var(--pink);
}

.menu {
    display:flex;
    align-items:center;
    gap:22px;
    font-size:14px;
    font-weight:bold;
}

.menu a:hover {
    color:var(--pink);
}

.cart-link {
    background:var(--pink);
    color:white;
    padding:11px 17px;
    border-radius:25px;
}

.hero {
    padding:65px 0;
}

.hero-content {
    display:grid;
    grid-template-columns:1.1fr .9fr;
    align-items:center;
    gap:35px;
}

.hero-text small {
    background:var(--pink-muda);
    color:var(--pink);
    padding:9px 15px;
    border-radius:25px;
    font-weight:bold;
}

.hero h1 {
    font-size:48px;
    line-height:1.15;
    margin:25px 0;
}

.hero h1 span {
    color:var(--pink);
}

.hero p {
    color:var(--coklat-muda);
    line-height:1.8;
}

.btn {
    display:inline-block;
    background:var(--pink);
    color:white;
    border:0;
    padding:12px 20px;
    border-radius:25px;
    font-weight:bold;
    cursor:pointer;
}

.btn:hover {
    background:#c87692;
}

.btn-outline {
    background:white;
    color:var(--coklat);
    border:1px solid var(--pink);
}

.hero-art {
    background:var(--pink-muda);
    border-radius:35px;
    padding:20px;
}

.hero-art svg {
    width:100%;
    height:auto;
}

.section {
    padding:65px 0;
}

.section-title {
    text-align:center;
    margin-bottom:35px;
}

.section-title h2 {
    font-size:34px;
    margin-bottom:10px;
}

.section-title p {
    color:var(--coklat-muda);
}

.categories {
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:20px;
}

.category {
    padding:27px;
    background:white;
    border-radius:20px;
    box-shadow:var(--shadow);
    border:1px solid #f1dce0;
}

.category h3 {
    margin:10px 0;
}

.category p {
    color:var(--coklat-muda);
    font-size:14px;
}

.catalog {
    background:#fff0e9;
}

.search-box {
    display:flex;
    gap:12px;
    flex-wrap:wrap;
    justify-content:space-between;
    margin-bottom:25px;
}

.search-box input {
    padding:13px 18px;
    border:1px solid #e7cfd3;
    border-radius:25px;
    min-width:220px;
    flex:1;
    font-size:14px;
}

.filters {
    display:flex;
    gap:8px;
    flex-wrap:wrap;
}

.filters button {
    padding:10px 17px;
    border:1px solid var(--pink);
    background:white;
    color:var(--coklat);
    border-radius:25px;
    cursor:pointer;
}

.filters button.active {
    background:var(--pink);
    color:white;
}

.products {
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:22px;
}

.product {
    background:white;
    border-radius:20px;
    overflow:hidden;
    box-shadow:var(--shadow);
    transition:.2s;
}

.product:hover {
    transform:translateY(-5px);
}

.product-image {
    height:210px;
    display:grid;
    place-items:center;
    background:#fff7f1;
    padding:15px;
}

.product-image svg {
    width:100%;
    height:100%;
}

.product-info {
    padding:20px;
}

.product-info small {
    color:#c77d96;
    font-weight:bold;
}

.product-info h3 {
    margin:10px 0;
    font-size:18px;
}

.product-info p {
    color:var(--coklat-muda);
    font-size:13px;
    min-height:42px;
}

.price {
    font-size:20px;
    font-weight:900;
    margin:15px 0;
}

.product-buttons {
    display:flex;
    gap:8px;
}

.product-buttons .btn {
    flex:1;
    text-align:center;
    font-size:13px;
    padding:11px 8px;
}

.cart-section {
    background:white;
}

.cart-table {
    width:100%;
    border-collapse:collapse;
    background:white;
}

.cart-table th,
.cart-table td {
    padding:14px;
    border-bottom:1px solid #eee;
    text-align:left;
    font-size:14px;
}

.cart-table th {
    background:var(--pink-muda);
}

.cart-total {
    text-align:right;
    font-size:23px;
    font-weight:bold;
    margin:25px 0;
}

.checkout-box {
    background:#fff8ef;
    padding:25px;
    border-radius:20px;
    margin-top:30px;
    border:1px solid #f0dce0;
}

.checkout-box h3 {
    margin-bottom:15px;
}

.form-group {
    margin-bottom:15px;
}

.form-group label {
    display:block;
    margin-bottom:7px;
    font-weight:bold;
    font-size:14px;
}

.form-group input,
.form-group textarea,
.form-group select {
    width:100%;
    padding:13px;
    border:1px solid #e7cfd3;
    border-radius:10px;
    font:inherit;
    background:white;
}

.form-group textarea {
    min-height:85px;
}

.error {
    background:#ffe0e0;
    color:#9b3333;
    padding:12px;
    border-radius:10px;
    margin-bottom:15px;
}

.receipt {
    background:white;
    max-width:600px;
    margin:25px auto;
    padding:30px;
    border:1px dashed #a98b8b;
    box-shadow:var(--shadow);
}

.receipt h2,
.receipt h3 {
    text-align:center;
    margin-bottom:10px;
}

.receipt table {
    width:100%;
    border-collapse:collapse;
    margin:20px 0;
}

.receipt td {
    padding:9px 4px;
    border-bottom:1px dashed #ddd;
    font-size:14px;
}

.receipt .grand-total {
    font-size:22px;
    font-weight:bold;
    text-align:right;
}

.about {
    background:#fff0e9;
}

.about-box {
    max-width:800px;
    margin:auto;
    text-align:center;
    line-height:1.9;
}

footer {
    background:var(--coklat);
    color:white;
    padding:30px;
    text-align:center;
    line-height:1.8;
}

@media(max-width:800px) {
    .hero-content {
        grid-template-columns:1fr;
    }

    .menu {
        gap:10px;
        flex-wrap:wrap;
        font-size:12px;
    }

    .navbar {
        flex-direction:column;
        padding:15px 0;
    }

    .products,
    .categories {
        grid-template-columns:repeat(2,1fr);
    }
}

@media(max-width:550px) {
    .products,
    .categories {
        grid-template-columns:1fr;
    }

    .hero h1 {
        font-size:36px;
    }

    .cart-table {
        font-size:12px;
    }

    .cart-table th,
    .cart-table td {
        padding:8px 5px;
    }
}

.success-message {
    background:#e8f6ec;
    color:#246b3a;
    border:1px solid #b9e2c4;
    padding:13px 16px;
    border-radius:10px;
}
.status-order {
    display:inline-block;
    padding:5px 10px;
    border-radius:20px;
    background:#f8e5e9;
    color:#70464f;
    font-weight:bold;
}
.status-history {
    padding-left:22px;
    line-height:1.9;
}
.status-history small {
    color:#98777a;
}

@media print {
    body * {
        visibility:hidden;
    }

    #struk,
    #struk * {
        visibility:visible;
    }

    #struk {
        position:absolute;
        left:0;
        top:0;
        width:100%;
        box-shadow:none;
        border:0;
    }

    .no-print {
        display:none !important;
    }
}
</style>
</head>

<body>

<header>
<div class="container navbar">
    <a href="#beranda" class="logo">TOKO <span>LAELA.</span></a>

    <nav class="menu">
        <a href="#beranda">Beranda</a>
        <a href="#kategori">Kategori</a>
        <a href="#katalog">Produk</a>
        <a href="#tentang">Tentang</a>
        <a href="#lacak">Lacak Pesanan</a>
        <a href="#keranjang" class="cart-link">
            Keranjang (<?= $totalItem ?>)
        </a>
    </nav>
</div>
</header>

<!-- BERANDA -->
<section class="hero" id="beranda">
<div class="container hero-content">
    <div class="hero-text">
        <small>SELAMAT DATANG DI TOKO LAELA</small>

        <h1>Belanja Produk Pilihan <span>Lebih Mudah!</span></h1>

        <p>
            Temukan rak sepatu besi, mesin potong rumput,
            dan kaos sablon dengan mudah melalui Toko Laela.
            Pilih produk favoritmu dan lakukan pemesanan secara online.
        </p>

        <br>

        <a href="#katalog" class="btn">Belanja Sekarang →</a>
    </div>

    <div class="hero-art">
        <?= gambar("rak") ?>
        <?= gambar("mesin") ?>
        <?= gambar("kaos") ?>
    </div>
</div>
</section>

<!-- KATEGORI -->
<section class="section" id="kategori">
<div class="container">
    <div class="section-title">
        <h2>Kategori Produk</h2>
        <p>Pilih kategori produk yang kamu butuhkan.</p>
    </div>

    <div class="categories">
        <a href="#katalog" class="category" onclick="pilihKategori('TKR')">
            <h3>Rak Sepatu Besi</h3>
            <p>Produk bidang TKR.</p>
        </a>

        <a href="#katalog" class="category" onclick="pilihKategori('TITL')">
            <h3>Mesin Potong Rumput</h3>
            <p>Produk bidang TITL.</p>
        </a>

        <a href="#katalog" class="category" onclick="pilihKategori('DKV')">
            <h3>Kaos Sablon</h3>
            <p>Produk bidang DKV.</p>
        </a>
    </div>
</div>
</section>

<!-- KATALOG -->
<section class="section catalog" id="katalog">
<div class="container">

    <div class="section-title">
        <h2>Produk Toko Laela</h2>
        <p>Silakan pilih produk yang ingin dibeli.</p>
    </div>

    <div class="search-box">
        <input type="text" id="search" placeholder="Cari produk...">

        <div class="filters">
            <button class="active" onclick="pilihKategori('SEMUA')">Semua</button>
            <button onclick="pilihKategori('TKR')">TKR</button>
            <button onclick="pilihKategori('TITL')">TITL</button>
            <button onclick="pilihKategori('DKV')">DKV</button>
        </div>
    </div>

    <div class="products" id="productList">

    <?php foreach ($produk as $p): ?>
    <div class="product"
         data-nama="<?= e(strtolower($p['nama'])) ?>"
         data-kategori="<?= e($p['kategori']) ?>">

        <div class="product-image">
            <?= gambar($p['gambar']) ?>
        </div>

        <div class="product-info">
            <small><?= e($p['kategori']) ?></small>

            <h3><?= e($p['nama']) ?></h3>

            <p><?= e($p['deskripsi']) ?></p>

            <div class="price"><?= rupiah($p['harga']) ?></div>

            <div class="product-buttons">
                <a class="btn"
                   href="?tambah=<?= $p['id'] ?>">
                   + Keranjang
                </a>

                <a class="btn btn-outline"
                   href="?tambah=<?= $p['id'] ?>#keranjang">
                   Beli
                </a>
            </div>
        </div>
    </div>
    <?php endforeach; ?>

    </div>
</div>
</section>

<!-- KERANJANG -->
<section class="section cart-section" id="keranjang">
<div class="container">

    <div class="section-title">
        <h2>Keranjang Belanja</h2>
        <p>Periksa produk sebelum melakukan checkout.</p>
    </div>

    <?php if (count($isiKeranjang) > 0): ?>

    <div style="overflow-x:auto">
    <table class="cart-table">
        <thead>
            <tr>
                <th>Produk</th>
                <th>Harga</th>
                <th>Jumlah</th>
                <th>Subtotal</th>
                <th>Aksi</th>
            </tr>
        </thead>

        <tbody>
        <?php foreach ($isiKeranjang as $item): ?>
            <tr>
                <td><?= e($item['produk']['nama']) ?></td>
                <td><?= rupiah($item['produk']['harga']) ?></td>

                <td>
                    <a href="?kurang=<?= $item['produk']['id'] ?>">−</a>
                    <?= $item['jumlah'] ?>
                    <a href="?tambah=<?= $item['produk']['id'] ?>">+</a>
                </td>

                <td><?= rupiah($item['subtotal']) ?></td>

                <td>
                    <a href="?hapus=<?= $item['produk']['id'] ?>"
                       onclick="return confirm('Hapus produk ini?')">
                       Hapus
                    </a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <div class="cart-total">
        Total Belanja: <?= rupiah($total) ?>
    </div>

    <a class="btn btn-outline" href="?kosongkan=1">
        Kosongkan Keranjang
    </a>

    <div class="checkout-box">
        <h3>Checkout Pembelian</h3>

        <?php if ($pesanError): ?>
            <div class="error"><?= e($pesanError) ?></div>
        <?php endif; ?>

        <form method="POST" action="#keranjang">

            <div class="form-group">
                <label>Nama Lengkap</label>
                <input type="text" name="nama" required
                       placeholder="Masukkan nama lengkap">
            </div>

            <div class="form-group">
                <label>Nomor Telepon</label>
                <input type="tel" name="telepon" required
                       placeholder="Masukkan nomor telepon">
            </div>

            <div class="form-group">
                <label>Alamat Pengiriman</label>
                <textarea name="alamat" required
                          placeholder="Masukkan alamat lengkap"></textarea>
            </div>

            <div class="form-group">
                <label>Metode Pembayaran</label>
                <select name="metode" required>
                    <option value="">Pilih metode pembayaran</option>
                    <option value="Midtrans">E-Wallet (OVO, DANA, GoPay) + QRIS</option>
                    <option value="COD">Cash On Delivery (COD)</option>
                </select>
            </div>

            <h3>Total: <?= rupiah($total) ?></h3>

            <br>

            <button type="submit" name="checkout" value="1" class="btn">
                Buat Pesanan & Struk
            </button>

        </form>
    </div>

    <?php else: ?>

        <div style="text-align:center;padding:35px">
            <h3>Keranjang masih kosong</h3>
            <p>Silakan pilih produk terlebih dahulu.</p>
            <br>
            <a href="#katalog" class="btn">Mulai Belanja</a>
        </div>

    <?php endif; ?>

</div>
</section>

<!-- LACAK PESANAN -->
<section class="section" id="lacak">
<div class="container">
    <div class="section-title">
        <h2>Lacak Pesanan</h2>
        <p>Masukkan nomor pesanan dan nomor telepon yang digunakan saat checkout.</p>
    </div>

    <?php if ($pesanError): ?>
        <div class="error" style="max-width:650px;margin:0 auto 18px"><?= e($pesanError) ?></div>
    <?php endif; ?>
    <?php if ($pesanInfo): ?>
        <div class="success-message" style="max-width:650px;margin:0 auto 18px"><?= e($pesanInfo) ?></div>
    <?php endif; ?>

    <div class="checkout-box" style="max-width:650px;margin:0 auto">
        <form method="POST" action="#lacak">
            <div class="form-group">
                <label>Nomor Pesanan</label>
                <input type="text" name="nomor_pesanan" required placeholder="Contoh: TL-20261217080000-123">
            </div>
            <div class="form-group">
                <label>Nomor Telepon</label>
                <input type="tel" name="telepon_lacak" required placeholder="Nomor telepon saat checkout">
            </div>
            <button type="submit" name="lacak_pesanan" value="1" class="btn">Lacak Pesanan</button>
        </form>
    </div>

    <?php if ($pesananDilacak): ?>
        <div class="receipt" style="max-width:650px;margin:24px auto">
            <h3>Detail Pesanan</h3>
            <p><strong>No. Pesanan:</strong> <?= e($pesananDilacak['nomor']) ?></p>
            <p><strong>Tanggal:</strong> <?= e($pesananDilacak['tanggal']) ?></p>
            <p><strong>Nama:</strong> <?= e($pesananDilacak['nama']) ?></p>
            <p><strong>Status:</strong> <span class="status-order"><?= e($pesananDilacak['status']) ?></span></p>
            <p><strong>Total:</strong> <?= rupiah($pesananDilacak['total']) ?></p>

            <h4>Riwayat Status</h4>
            <ol class="status-history">
                <?php foreach (($pesananDilacak['riwayat_status'] ?? []) as $riwayat): ?>
                    <li><?= e($riwayat['status']) ?> <small>(<?= e($riwayat['tanggal']) ?>)</small></li>
                <?php endforeach; ?>
            </ol>

            <?php if (!in_array($pesananDilacak['status'], ['Dibatalkan', 'Pesanan selesai'], true)): ?>
                <form method="POST" action="#lacak" onsubmit="return confirm('Yakin ingin membatalkan pesanan ini?')">
                    <input type="hidden" name="nomor_batal" value="<?= e($pesananDilacak['nomor']) ?>">
                    <input type="hidden" name="telepon_batal" value="<?= e($pesananDilacak['telepon']) ?>">
                    <button type="submit" name="batalkan_pesanan" value="1" class="btn btn-outline">Batalkan Pesanan</button>
                </form>
            <?php endif; ?>

            <?php
            $pesanKonfirmasi = "Halo Admin Toko Laela, saya ingin konfirmasi pesanan."
                . "\\nNomor pesanan: " . $pesananDilacak['nomor']
                . "\\nNama: " . $pesananDilacak['nama']
                . "\\nTelepon: " . $pesananDilacak['telepon']
                . "\\nMohon konfirmasi pesanan saya.";
            $linkKonfirmasi = "https://wa.me/" . WHATSAPP_ADMIN . "?text=" . rawurlencode($pesanKonfirmasi);
            ?>
            <p style="margin-top:16px">
                <a class="btn" target="_blank" rel="noopener" href="<?= e($linkKonfirmasi) ?>">Konfirmasi Pesanan via WhatsApp</a>
            </p>
        </div>
    <?php endif; ?>
</div>
</section>

<!-- STRUK -->
<?php if (isset($_GET['struk']) && $transaksi): ?>

<section class="section" id="struk">
<div class="container">

    <div class="section-title">
        <h2>Transaksi Berhasil Dibuat</h2>
        <p>Berikut adalah bukti pesanan dari Toko Laela.</p>
    </div>

    <div class="receipt">

        <h2>TOKO LAELA</h2>
        <h3>STRUK TRANSAKSI</h3>

        <hr>

        <p>No. Transaksi: <?= e($transaksi['nomor']) ?></p>
        <p>Tanggal: <?= e($transaksi['tanggal']) ?></p>
        <p>Nama: <?= e($transaksi['nama']) ?></p>
        <p>Telepon: <?= e($transaksi['telepon']) ?></p>
        <p>Alamat: <?= e($transaksi['alamat']) ?></p>

        <hr>

        <table>
            <thead>
                <tr>
                    <th>Produk</th>
                    <th>Jumlah</th>
                    <th>Subtotal</th>
                </tr>
            </thead>

            <tbody>
            <?php foreach ($transaksi['items'] as $item): ?>
                <tr>
                    <td><?= e($item['produk']['nama']) ?></td>
                    <td><?= $item['jumlah'] ?></td>
                    <td><?= rupiah($item['subtotal']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <div class="grand-total">
            Total: <?= rupiah($transaksi['total']) ?>
        </div>

        <hr>

        <p>Metode: <?= e($transaksi['metode']) ?></p>
        <p>Status: <?= e($transaksi['status']) ?></p>
        <p>Untuk melacak atau membatalkan pesanan, buka menu <strong>Lacak Pesanan</strong> dan masukkan nomor pesanan serta nomor telepon.</p>

        <?php
        $pesanWA = "Halo Admin Toko Laela, saya ingin konfirmasi pesanan."
            . "\\nNo. Pesanan: " . $transaksi['nomor']
            . "\\nNama: " . $transaksi['nama']
            . "\\nTotal: " . rupiah($transaksi['total'])
            . "\\nMetode: " . $transaksi['metode']
            . "\\nDaftar pesanan:";
        foreach ($transaksi['items'] as $baris) {
            $pesanWA .= "\\n- " . $baris['produk']['nama'] . " x" . $baris['jumlah']
                . " = " . rupiah($baris['subtotal']);
        }
        $pesanWA .= "\\nAlamat: " . $transaksi['alamat'];
        $linkWA = "https://wa.me/" . WHATSAPP_ADMIN . "?text=" . rawurlencode($pesanWA);
        ?>

        <?php if ($transaksi['metode'] === 'Midtrans' && !empty($transaksi['snap_token'])): ?>
            <p style="margin:18px 0 10px;font-weight:bold">Silakan selesaikan pembayaran melalui Midtrans:</p>
            <button type="button" class="btn" id="bayar-midtrans">Bayar Sekarang</button>
            <p style="font-size:12px;margin-top:8px;color:#98777a">
                Metode pembayaran: OVO, DANA, GoPay, dan QRIS. Virtual Account serta kartu debit/kredit tidak disertakan.
            </p>
        <?php endif; ?>

        <p style="text-align:center;margin-top:18px">
            <a class="btn btn-outline" target="_blank" rel="noopener"
               href="<?= e($linkWA) ?>">Hubungi Admin via WhatsApp</a>
        </p>

        <hr>

        <p style="text-align:center">
            Terima kasih sudah berbelanja di Toko Laela.
            <br>
            Simpan struk ini sebagai bukti transaksi.
        </p>

    </div>

    <div style="text-align:center" class="no-print">
        <button class="btn" onclick="window.print()">
            Cetak Struk
        </button>

        <a class="btn btn-outline" href="index.php">
            Kembali ke Toko
        </a>
    </div>

    <?php if ($transaksi['metode'] === 'Midtrans' && !empty($transaksi['snap_token'])): ?>
        <?php
        $snapJsUrl = MIDTRANS_PRODUCTION
            ? 'https://app.midtrans.com/snap/snap.js'
            : 'https://app.sandbox.midtrans.com/snap/snap.js';
        ?>
        <script src="<?= e($snapJsUrl) ?>"
                data-client-key="<?= e(MIDTRANS_CLIENT_KEY) ?>"></script>
        <script>
        document.getElementById('bayar-midtrans').addEventListener('click', function () {
            if (!window.snap) {
                alert('Layanan pembayaran belum siap. Periksa Client Key Midtrans.');
                return;
            }

            window.snap.pay(<?= json_encode($transaksi['snap_token']) ?>, {
                onSuccess: function () {
                    alert('Pembayaran berhasil. Terima kasih telah berbelanja!');
                    window.location.href = <?= json_encode($linkWA) ?>;
                },
                onPending: function () {
                    alert('Pembayaran menunggu penyelesaian. Silakan ikuti instruksi pembayaran.');
                    window.open(<?= json_encode($linkWA) ?>, '_blank');
                },
                onError: function () {
                    alert('Pembayaran gagal. Silakan coba kembali atau hubungi admin.');
                },
                onClose: function () {
                    alert('Popup pembayaran ditutup. Pesanan tetap tersimpan; Anda dapat mencoba bayar kembali.');
                }
            });
        });
        </script>
    <?php endif; ?>

</div>
</section>

<?php endif; ?>

<!-- TENTANG -->
<section class="section about" id="tentang">
<div class="container about-box">
    <h2>Tentang Toko Laela</h2>

    <p>
        Toko Laela merupakan website toko online yang menggabungkan
        produk dari beberapa bidang keahlian, yaitu TKR, TITL, dan DKV.
        Website ini dikembangkan sebagai media pemasaran digital,
        katalog produk, dan pemesanan secara online.
    </p>


    </p>
</div>
</section>

<footer>
    <h2>TOKO LAELA</h2>
    <p>Belanja Mudah, Produk Berkualitas.</p>
    <p>© <?= date('Y') ?> Toko Laela. Semua Hak Dilindungi.</p>
</footer>

<script>
let kategoriAktif = "SEMUA";

function pilihKategori(kategori) {
    kategoriAktif = kategori;

    document.querySelectorAll(".filters button").forEach(button => {
        button.classList.toggle(
            "active",
            button.textContent.trim() === kategori
        );
    });

    filterProduk();
}

function filterProduk() {
    const kata = document.getElementById("search").value.toLowerCase();

    document.querySelectorAll(".product").forEach(product => {
        const nama = product.dataset.nama;
        const kategori = product.dataset.kategori;

        const cocokNama = nama.includes(kata);
        const cocokKategori =
            kategoriAktif === "SEMUA" ||
            kategori === kategoriAktif;

        product.style.display =
            cocokNama && cocokKategori ? "block" : "none";
    });
}

document.getElementById("search").addEventListener("input", filterProduk);
</script>

</body>
</html>
