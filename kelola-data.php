<?php
require_once __DIR__ . "/includes/auth.php";
require_role("petugas");
require_once __DIR__ . "/config/database.php";

$user = current_user();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

if (empty($_SESSION["csrf_kelola"])) {
    $_SESSION["csrf_kelola"] = bin2hex(random_bytes(32));
}

$token = $_SESSION["csrf_kelola"];
$jenis = $_GET["jenis"] ?? "buku";

if (!in_array($jenis, ["buku", "kategori"], true)) {
    $jenis = "buku";
}

$aksi = $_GET["aksi"] ?? "";
$id = (int) ($_GET["id"] ?? 0);
$cari = trim($_GET["cari"] ?? "");
$error = "";
$pesan = "";

if (isset($_GET["status"])) {
    $statusList = [
        "tambah" => "Data berhasil ditambahkan.",
        "edit"   => "Data berhasil diperbarui.",
        "hapus"  => "Data berhasil dihapus."
    ];

    $pesan = $statusList[$_GET["status"]] ?? "";
}

/* =====================================================
   PROSES SIMPAN DAN HAPUS
===================================================== */

try {
    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        if (!hash_equals($token, $_POST["csrf_token"] ?? "")) {
            throw new Exception("Sesi tidak valid. Muat ulang halaman.");
        }

        $jenisPost = $_POST["jenis"] ?? "buku";

        if (!in_array($jenisPost, ["buku", "kategori"], true)) {
            $jenisPost = "buku";
        }

        $aksiPost = $_POST["aksi"] ?? "";

        /* ---------- KATEGORI ---------- */
        if ($jenisPost === "kategori") {

            if ($aksiPost === "simpan_kategori") {
                $idKategori = (int) ($_POST["id_kategori"] ?? 0);
                $nama = trim($_POST["nama_kategori"] ?? "");

                if ($nama === "" || mb_strlen($nama) > 80) {
                    throw new Exception(
                        "Nama kategori wajib diisi, maksimal 80 karakter."
                    );
                }

                if ($idKategori > 0) {
                    $stmt = $pdo->prepare(
                        "UPDATE kategori
                         SET nama_kategori = ?
                         WHERE id_kategori = ?"
                    );

                    $stmt->execute([$nama, $idKategori]);

                    header(
                        "Location: kelola-data.php?jenis=kategori&status=edit"
                    );
                    exit;
                } else {
                    $stmt = $pdo->prepare(
                        "INSERT INTO kategori (nama_kategori) VALUES (?)"
                    );

                    $stmt->execute([$nama]);

                    header(
                        "Location: kelola-data.php?jenis=kategori&status=tambah"
                    );
                    exit;
                }
            }

            if ($aksiPost === "hapus_kategori") {
                $idKategori = (int) ($_POST["id_kategori"] ?? 0);

                $stmt = $pdo->prepare(
                    "DELETE FROM kategori WHERE id_kategori = ?"
                );

                $stmt->execute([$idKategori]);

                header(
                    "Location: kelola-data.php?jenis=kategori&status=hapus"
                );
                exit;
            }
        }

        /* ---------- BUKU ---------- */
        if ($jenisPost === "buku") {

            if ($aksiPost === "hapus_buku") {
                $idBuku = (int) ($_POST["id_buku"] ?? 0);

                $stmt = $pdo->prepare(
                    "DELETE FROM buku WHERE id_buku = ?"
                );

                $stmt->execute([$idBuku]);

                header(
                    "Location: kelola-data.php?jenis=buku&status=hapus"
                );
                exit;
            }

            if ($aksiPost === "simpan_buku") {
                $idBuku = (int) ($_POST["id_buku"] ?? 0);
                $kode = trim($_POST["kode_buku"] ?? "");
                $judul = trim($_POST["judul"] ?? "");
                $penulis = trim($_POST["penulis"] ?? "");
                $penerbit = trim($_POST["penerbit"] ?? "");
                $tahunInput = trim($_POST["tahun_terbit"] ?? "");
                $kategori = (int) ($_POST["id_kategori"] ?? 0);

                $stok = filter_var(
                    $_POST["stok_total"] ?? null,
                    FILTER_VALIDATE_INT
                );

                $cover = trim($_POST["cover"] ?? "");

                if (
                    $kode === "" ||
                    $judul === "" ||
                    $penulis === "" ||
                    $kategori < 1 ||
                    $stok === false ||
                    $stok < 0
                ) {
                    throw new Exception(
                        "Periksa kembali data wajib dan stok buku."
                    );
                }

                if (
                    mb_strlen($kode) > 30 ||
                    mb_strlen($judul) > 180 ||
                    mb_strlen($penulis) > 120 ||
                    mb_strlen($penerbit) > 120 ||
                    mb_strlen($cover) > 255
                ) {
                    throw new Exception(
                        "Ada isian yang terlalu panjang."
                    );
                }

                $tahun = null;

                if ($tahunInput !== "") {
                    $tahun = filter_var(
                        $tahunInput,
                        FILTER_VALIDATE_INT
                    );

                    if (
                        $tahun === false ||
                        $tahun < 1 ||
                        $tahun > 9999
                    ) {
                        throw new Exception("Tahun terbit tidak valid.");
                    }
                }

                $cek = $pdo->prepare(
                    "SELECT COUNT(*)
                     FROM kategori
                     WHERE id_kategori = ?"
                );

                $cek->execute([$kategori]);

                if (!$cek->fetchColumn()) {
                    throw new Exception("Kategori tidak ditemukan.");
                }

                if ($idBuku > 0) {
                    $cek = $pdo->prepare(
                        "SELECT stok_total, stok_tersedia
                         FROM buku
                         WHERE id_buku = ?"
                    );

                    $cek->execute([$idBuku]);
                    $lama = $cek->fetch(PDO::FETCH_ASSOC);

                    if (!$lama) {
                        throw new Exception("Buku tidak ditemukan.");
                    }

                    $dipinjam =
                        (int) $lama["stok_total"] -
                        (int) $lama["stok_tersedia"];

                    if ($stok < $dipinjam) {
                        throw new Exception(
                            "Stok total tidak boleh kurang dari jumlah buku yang dipinjam."
                        );
                    }

                    $tersedia = $stok - $dipinjam;

                    $stmt = $pdo->prepare(
                        "UPDATE buku SET
                            id_kategori = ?,
                            kode_buku = ?,
                            judul = ?,
                            penulis = ?,
                            penerbit = ?,
                            tahun_terbit = ?,
                            stok_total = ?,
                            stok_tersedia = ?,
                            cover = ?
                         WHERE id_buku = ?"
                    );

                    $stmt->execute([
                        $kategori,
                        $kode,
                        $judul,
                        $penulis,
                        $penerbit ?: null,
                        $tahun,
                        $stok,
                        $tersedia,
                        $cover ?: null,
                        $idBuku
                    ]);

                    header(
                        "Location: kelola-data.php?jenis=buku&status=edit"
                    );
                    exit;
                } else {
                    $stmt = $pdo->prepare(
                        "INSERT INTO buku (
                            id_kategori,
                            kode_buku,
                            judul,
                            penulis,
                            penerbit,
                            tahun_terbit,
                            stok_total,
                            stok_tersedia,
                            cover
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    );

                    $stmt->execute([
                        $kategori,
                        $kode,
                        $judul,
                        $penulis,
                        $penerbit ?: null,
                        $tahun,
                        $stok,
                        $stok,
                        $cover ?: null
                    ]);

                    header(
                        "Location: kelola-data.php?jenis=buku&status=tambah"
                    );
                    exit;
                }
            }
        }
    }
} catch (PDOException $e) {
    if ($jenis === "kategori") {
        $error = "Operasi gagal. Nama kategori mungkin sudah ada atau kategori masih digunakan buku.";
    } else {
        $error = "Operasi gagal. Periksa kode buku dan relasi transaksi.";
    }
} catch (Exception $e) {
    $error = $e->getMessage();
}

/* =====================================================
   AMBIL DATA DATABASE
===================================================== */

$kategoriList = $pdo->query(
    "SELECT id_kategori, nama_kategori
     FROM kategori
     ORDER BY nama_kategori"
)->fetchAll(PDO::FETCH_ASSOC);

$formBuku = [
    "id_buku"       => "",
    "id_kategori"   => "",
    "kode_buku"     => "",
    "judul"         => "",
    "penulis"       => "",
    "penerbit"      => "",
    "tahun_terbit"  => "",
    "stok_total"    => 0,
    "cover"         => ""
];

$formKategori = [
    "id_kategori"   => "",
    "nama_kategori" => ""
];

/* ---------- DATA UNTUK EDIT ---------- */

if ($aksi === "edit" && $id > 0) {
    if ($jenis === "kategori") {
        $stmt = $pdo->prepare(
            "SELECT *
             FROM kategori
             WHERE id_kategori = ?"
        );

        $stmt->execute([$id]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($data) {
            $formKategori = $data;
        } else {
            $error = "Kategori tidak ditemukan.";
            $aksi = "";
        }
    } else {
        $stmt = $pdo->prepare(
            "SELECT *
             FROM buku
             WHERE id_buku = ?"
        );

        $stmt->execute([$id]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($data) {
            $formBuku = $data;
        } else {
            $error = "Buku tidak ditemukan.";
            $aksi = "";
        }
    }
}

/* ---------- DAFTAR BUKU / KATEGORI ---------- */

if ($jenis === "kategori") {
    $sql = "SELECT k.*,
            (
                SELECT COUNT(*)
                FROM buku b
                WHERE b.id_kategori = k.id_kategori
            ) AS jumlah_buku
            FROM kategori k";

    $params = [];

    if ($cari !== "") {
        $sql .= " WHERE k.nama_kategori LIKE ?";
        $params[] = "%{$cari}%";
    }

    $sql .= " ORDER BY k.nama_kategori";
} else {
    $sql = "SELECT b.*, k.nama_kategori
            FROM buku b
            LEFT JOIN kategori k
            ON b.id_kategori = k.id_kategori";

    $params = [];

    if ($cari !== "") {
        $sql .= " WHERE b.judul LIKE ?
                  OR b.penulis LIKE ?
                  OR b.kode_buku LIKE ?";

        $kata = "%{$cari}%";
        $params = [$kata, $kata, $kata];
    }

    $sql .= " ORDER BY b.id_buku DESC";
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$dataList = $stmt->fetchAll(PDO::FETCH_ASSOC);

$tampilkanForm = in_array(
    $aksi,
    ["tambah", "edit"],
    true
);
?>

<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kelola Data - Perpustakaan CEFADA</title>
    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        /* Membuat modal selalu berada di tengah layar */
        .modal-overlay {
            position: fixed;
            inset: 0;
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: rgba(30, 20, 55, 0.48);
            backdrop-filter: blur(4px);
            overflow-y: auto;
        }

        .modal-card {
            width: 100%;
            max-width: 650px;
            max-height: 90vh;
            overflow-y: auto;
            margin: auto;
            padding: 30px;
            background: #fff;
            border: 1px solid #eee7ff;
            border-radius: 22px;
            box-shadow: 0 24px 70px rgba(45, 25, 90, .22);
            animation: modalMasuk .22s ease-out;
        }

        .modal-card h3 {
            margin: 0 0 8px;
            color: #24183f;
            font-size: 24px;
        }

        .modal-description {
            margin: 0 0 24px;
            color: #817895;
            font-size: 14px;
            line-height: 1.6;
        }

        .modal-card label {
            display: flex;
            flex-direction: column;
            gap: 9px;
            color: #403453;
            font-size: 14px;
            font-weight: 600;
        }

        .modal-card input,
        .modal-card select {
            box-sizing: border-box;
            width: 100%;
            min-height: 46px;
            padding: 11px 13px;
            border: 1px solid #e5def2;
            border-radius: 11px;
            background: #fdfcff;
            color: #24183f;
            font: inherit;
            font-weight: 400;
            outline: none;
            transition: border-color .2s, box-shadow .2s;
        }

        .modal-card input:focus,
        .modal-card select:focus {
            border-color: #8548e8;
            box-shadow: 0 0 0 3px rgba(133, 72, 232, .12);
        }

        .modal-card .modal-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 26px;
            padding-top: 20px;
            border-top: 1px solid #f0ebf7;
        }

        .modal-card .modal-actions .btn {
            min-height: 44px;
            padding: 11px 20px;
            border: 0;
            border-radius: 11px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
        }

        .modal-card .modal-actions .btn.primary {
            background: #8044e5;
            color: #fff;
        }

        .modal-card .modal-actions .btn.light {
            background: #f1edfa;
            color: #6940b5;
        }

        @keyframes modalMasuk {
            from {
                opacity: 0;
                transform: translateY(12px) scale(.98);
            }

            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        @media (max-width: 600px) {
            .modal-overlay {
                padding: 12px;
            }

            .modal-card {
                padding: 22px 18px;
                border-radius: 17px;
            }

            .modal-card h3 {
                font-size: 21px;
            }
        }
    </style>
</head>

<body>

    <div class="app">

        <aside class="sidebar">
            <div class="brand">
                <img src="assets/img/logo.png" alt="Logo CEFADA">
                <div>
                    <h1>PERPUSTAKAAN<br>CEFADA</h1>
                    <p>Sistem Manajemen Perpustakaan</p>
                </div>
            </div>

            <div class="tagline">
                “Cerdas Berliterasi,<br>
                <span>Unggul Berprestasi”</span>
            </div>

            <nav class="nav">
                <a href="dashboard-petugas.php">
                    <span class="icon">⌂</span>Dashboard
                </a>

                <a class="active" href="kelola-data.php">
                    <span class="icon">▤</span>Kelola Data
                </a>

                <a href="transaksi.php">
                    <span class="icon">↔</span>Transaksi
                </a>

                <a href="laporan.php">
                    <span class="icon">▥</span>Laporan
                </a>

                <a href="#">
                    <span class="icon">♙</span>Profil
                </a>

                <div class="nav-sep"></div>

                <a href="#" class="logout-trigger">
                    <span class="icon">⇥</span>Keluar
                </a>
            </nav>
        </aside>

        <main class="main">

            <header class="topbar">
                <div class="search">
                    <input
                        placeholder="Cari buku, anggota, atau kategori..."
                        value="<?= h($cari) ?>"
                        onkeydown="if(event.key==='Enter') location.href='kelola-data.php?jenis=<?= h($jenis) ?>&cari='+encodeURIComponent(this.value)">
                    <span class="sicon">⌕</span>
                </div>

                <div class="profile">
                    <div class="avatar">👨‍💼</div>
                    <div>
                        <strong><?= h($user["nama"] ?? "Petugas") ?></strong>
                        <span>Petugas</span>
                    </div>
                </div>
            </header>

            <section class="page">

                <div class="page-head">
                    <div>
                        <h2>
                            Kelola Data
                            <?= $jenis === "buku" ? "Buku" : "Kategori" ?>
                        </h2>
                        <p>Kelola koleksi dan kategori perpustakaan.</p>
                    </div>

                    <a
                        class="btn primary"
                        href="kelola-data.php?jenis=<?= h($jenis) ?>&aksi=tambah">
                        + Tambah
                        <?= $jenis === "buku" ? "Buku" : "Kategori" ?>
                    </a>
                </div>

                <!-- PILIH DATA -->
                <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:18px">
                    <a
                        class="btn <?= $jenis === 'buku' ? 'primary' : 'light' ?>"
                        href="kelola-data.php?jenis=buku">
                        📚 Buku
                    </a>

                    <a
                        class="btn <?= $jenis === 'kategori' ? 'primary' : 'light' ?>"
                        href="kelola-data.php?jenis=kategori">
                        ▤ Kategori
                    </a>
                    <a class="btn light" href="kelola-anggota.php">
                        ♙ Anggota
                    </a>
                </div>

                <?php if ($pesan || $error): ?>
                    <div
                        id="serverToast"
                        data-message="<?= h($error ?: $pesan) ?>"
                        data-type="<?= $error ? 'error' : 'success' ?>">
                    </div>
                <?php endif; ?>

                <!-- MODAL FORM KATEGORI -->
                <?php if ($tampilkanForm && $jenis === "kategori"): ?>

                    <div class="modal-overlay" id="modalOverlay">
                        <section
                            class="modal-card"
                            role="dialog"
                            aria-modal="true"
                            aria-labelledby="judulModalKategori">
                            <h3 id="judulModalKategori">
                                <?= $aksi === "edit" ? "Edit Kategori" : "Tambah Kategori" ?>
                            </h3>

                            <p class="modal-description">
                                Atur kategori agar koleksi buku perpustakaan
                                lebih mudah dikelompokkan.
                            </p>

                            <form
                                method="post"
                                action="kelola-data.php?jenis=kategori">
                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= h($token) ?>">

                                <input type="hidden" name="jenis" value="kategori">
                                <input type="hidden" name="aksi" value="simpan_kategori">

                                <input
                                    type="hidden"
                                    name="id_kategori"
                                    value="<?= h($formKategori["id_kategori"]) ?>">

                                <label>
                                    Nama Kategori *
                                    <input
                                        name="nama_kategori"
                                        maxlength="80"
                                        required
                                        value="<?= h($formKategori["nama_kategori"]) ?>"
                                        placeholder="Contoh: Kamus">
                                </label>

                                <div class="modal-actions">
                                    <a
                                        class="btn light"
                                        href="kelola-data.php?jenis=kategori">
                                        Batal
                                    </a>

                                    <button class="btn primary" type="submit">
                                        Simpan Kategori
                                    </button>
                                </div>
                            </form>
                        </section>
                    </div>

                    <!-- MODAL FORM BUKU -->
                <?php elseif ($tampilkanForm && $jenis === "buku"): ?>

                    <div class="modal-overlay" id="modalOverlay">
                        <section
                            class="modal-card"
                            role="dialog"
                            aria-modal="true"
                            aria-labelledby="judulModalBuku">
                            <h3 id="judulModalBuku">
                                <?= $aksi === "edit" ? "Edit Buku" : "Tambah Buku Baru" ?>
                            </h3>

                            <p class="modal-description">
                                Lengkapi informasi buku di bawah ini.
                                Kolom bertanda bintang wajib diisi.
                            </p>

                            <form
                                method="post"
                                action="kelola-data.php?jenis=buku">
                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= h($token) ?>">

                                <input type="hidden" name="jenis" value="buku">
                                <input type="hidden" name="aksi" value="simpan_buku">

                                <input
                                    type="hidden"
                                    name="id_buku"
                                    value="<?= h($formBuku["id_buku"]) ?>">

                                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-top:16px">

                                    <label>
                                        Kode Buku *
                                        <input
                                            name="kode_buku"
                                            maxlength="30"
                                            required
                                            value="<?= h($formBuku["kode_buku"]) ?>"
                                            placeholder="Contoh: BK011">
                                    </label>

                                    <label>
                                        Judul Buku *
                                        <input
                                            name="judul"
                                            maxlength="180"
                                            required
                                            value="<?= h($formBuku["judul"]) ?>"
                                            placeholder="Masukkan judul buku">
                                    </label>

                                    <label>
                                        Penulis *
                                        <input
                                            name="penulis"
                                            maxlength="120"
                                            required
                                            value="<?= h($formBuku["penulis"]) ?>"
                                            placeholder="Nama penulis">
                                    </label>

                                    <label>
                                        Penerbit
                                        <input
                                            name="penerbit"
                                            maxlength="120"
                                            value="<?= h($formBuku["penerbit"]) ?>"
                                            placeholder="Nama penerbit">
                                    </label>

                                    <label>
                                        Tahun Terbit
                                        <input
                                            type="number"
                                            name="tahun_terbit"
                                            min="1"
                                            max="9999"
                                            value="<?= h($formBuku["tahun_terbit"]) ?>"
                                            placeholder="Contoh: 2024">
                                    </label>

                                    <label>
                                        Kategori *
                                        <select name="id_kategori" required>
                                            <option value="">Pilih kategori</option>

                                            <?php foreach ($kategoriList as $kat): ?>
                                                <option
                                                    value="<?= (int)$kat["id_kategori"] ?>"
                                                    <?= (string)$formBuku["id_kategori"] === (string)$kat["id_kategori"] ? "selected" : "" ?>>
                                                    <?= h($kat["nama_kategori"]) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>

                                    <label>
                                        Stok Total *
                                        <input
                                            type="number"
                                            name="stok_total"
                                            min="0"
                                            required
                                            value="<?= h($formBuku["stok_total"]) ?>">
                                    </label>

                                    <label>
                                        Nama File / URL Cover
                                        <input
                                            name="cover"
                                            maxlength="255"
                                            value="<?= h($formBuku["cover"]) ?>"
                                            placeholder="Opsional">
                                    </label>

                                </div>

                                <div class="modal-actions">
                                    <a
                                        class="btn light"
                                        href="kelola-data.php?jenis=buku">
                                        Batal
                                    </a>

                                    <button class="btn primary" type="submit">
                                        Simpan Buku
                                    </button>
                                </div>
                            </form>
                        </section>
                    </div>

                <?php endif; ?>

                <!-- TABEL DATA -->
                <div class="card">

                    <form method="get" action="kelola-data.php" class="toolbar">
                        <input
                            type="hidden"
                            name="jenis"
                            value="<?= h($jenis) ?>">

                        <div class="grow">
                            <input
                                class="input"
                                name="cari"
                                value="<?= h($cari) ?>"
                                placeholder="<?= $jenis === "buku"
                                                    ? "Cari judul, penulis, atau kode buku..."
                                                    : "Cari nama kategori..." ?>">
                        </div>

                        <button class="btn primary" type="submit">Cari</button>

                        <a
                            class="btn light"
                            href="kelola-data.php?jenis=<?= h($jenis) ?>">
                            Reset
                        </a>
                    </form>

                    <div class="table-wrap">
                        <table>
                            <thead>
                                <?php if ($jenis === "kategori"): ?>
                                    <tr>
                                        <th>No</th>
                                        <th>Nama Kategori</th>
                                        <th>Jumlah Buku</th>
                                        <th>Aksi</th>
                                    </tr>
                                <?php else: ?>
                                    <tr>
                                        <th>No</th>
                                        <th>Cover</th>
                                        <th>Judul / Kode</th>
                                        <th>Penulis</th>
                                        <th>Kategori</th>
                                        <th>Stok</th>
                                        <th>Aksi</th>
                                    </tr>
                                <?php endif; ?>
                            </thead>

                            <tbody>
                                <?php if (!$dataList): ?>
                                    <tr>
                                        <td
                                            colspan="<?= $jenis === "kategori" ? 4 : 7 ?>"
                                            style="text-align:center;padding:24px">
                                            Data belum tersedia.
                                        </td>
                                    </tr>
                                <?php else: ?>

                                    <?php foreach ($dataList as $i => $row): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>

                                            <?php if ($jenis === "kategori"): ?>

                                                <td>
                                                    <?= h($row["nama_kategori"]) ?>
                                                </td>

                                                <td>
                                                    <?= (int)$row["jumlah_buku"] ?> buku
                                                </td>

                                                <td>


                                                    <form
                                                        method="post"
                                                        action="kelola-data.php?jenis=kategori"
                                                        style="display:inline"
                                                        onsubmit="return confirm('Hapus kategori ini? Kategori yang masih digunakan buku tidak dapat dihapus.')">
                                                        <input
                                                            type="hidden"
                                                            name="csrf_token"
                                                            value="<?= h($token) ?>">

                                                        <input type="hidden" name="jenis" value="kategori">
                                                        <input type="hidden" name="aksi" value="hapus_kategori">

                                                        <input
                                                            type="hidden"
                                                            name="id_kategori"
                                                            value="<?= (int)$row["id_kategori"] ?>">

                                                        <button class="btn danger" type="submit">
                                                            Hapus
                                                        </button>
                                                    </form>
                                                </td>

                                            <?php else: ?>

                                                <td>📘</td>

                                                <td>
                                                    <strong><?= h($row["judul"]) ?></strong>
                                                    <br>
                                                    <small><?= h($row["kode_buku"]) ?></small>
                                                </td>

                                                <td><?= h($row["penulis"]) ?></td>

                                                <td><?= h($row["nama_kategori"] ?? "-") ?></td>

                                                <td>
                                                    <?= (int)$row["stok_tersedia"] ?>
                                                    /
                                                    <?= (int)$row["stok_total"] ?>
                                                </td>

                                                <td>
                                                    <a
                                                        class="btn light"
                                                        href="kelola-data.php?jenis=buku&aksi=edit&id=<?= (int)$row["id_buku"] ?>">
                                                        Edit
                                                    </a>

                                                    <form
                                                        method="post"
                                                        action="kelola-data.php?jenis=buku"
                                                        style="display:inline"
                                                        onsubmit="return confirm('Yakin hapus buku ini?')">
                                                        <input
                                                            type="hidden"
                                                            name="csrf_token"
                                                            value="<?= h($token) ?>">

                                                        <input type="hidden" name="jenis" value="buku">
                                                        <input type="hidden" name="aksi" value="hapus_buku">

                                                        <input
                                                            type="hidden"
                                                            name="id_buku"
                                                            value="<?= (int)$row["id_buku"] ?>">

                                                        <button class="btn danger" type="submit">
                                                            Hapus
                                                        </button>
                                                    </form>
                                                </td>

                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>

                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </section>
        </main>
    </div>

    <script src="assets/js/app.js"></script>

    <script>
        (() => {
            const overlay = document.getElementById("modalOverlay");

            if (!overlay) {
                return;
            }

            const closeUrl = <?= json_encode("kelola-data.php?jenis=" . $jenis) ?>;

            // Klik area gelap untuk menutup modal.
            overlay.addEventListener("click", function(event) {
                if (event.target === overlay) {
                    window.location.href = closeUrl;
                }
            });

            // Tekan Escape untuk menutup modal.
            document.addEventListener("keydown", function(event) {
                if (event.key === "Escape") {
                    window.location.href = closeUrl;
                }
            });
        })();
    </script>

<?php require __DIR__ . '/includes/logout-modal.php'; ?>
</body>

</html>