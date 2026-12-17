<?php
require_once __DIR__ . "/includes/auth.php";
require_role("petugas");
require_once __DIR__ . "/config/database.php";

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$user = current_user();

if (empty($_SESSION["csrf_transaksi"])) {
    $_SESSION["csrf_transaksi"] = bin2hex(random_bytes(32));
}

$token = $_SESSION["csrf_transaksi"];

// Sesuaikan dengan aturan denda dari perpustakaan sekolah.
$dendaPerHari = 1000;

$error = "";
$pesan = "";
$cariKembali = trim($_GET["cari_kembali"] ?? "");

if (isset($_GET["status"])) {
    $daftarPesan = [
        "pinjam" => "Peminjaman buku berhasil disimpan.",
        "kembali" => "Pengembalian buku berhasil diproses."
    ];

    $pesan = $daftarPesan[$_GET["status"]] ?? "";
}

/* Format tanggal Indonesia tanpa membuat fungsi global baru. */
$formatTanggal = static function ($tanggal) {
    if (!$tanggal) {
        return "-";
    }

    $bulan = [
        1 => "Jan",
        "Feb",
        "Mar",
        "Apr",
        "Mei",
        "Jun",
        "Jul",
        "Agu",
        "Sep",
        "Okt",
        "Nov",
        "Des"
    ];

    $waktu = strtotime($tanggal);

    return date("d", $waktu) . " " .
        $bulan[(int) date("n", $waktu)] . " " .
        date("Y", $waktu);
};

$tanggalValid = static function ($tanggal) {
    if (
        !is_string($tanggal) ||
        !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $tanggal)
    ) {
        return false;
    }

    $hasil = DateTime::createFromFormat("!Y-m-d", $tanggal);

    return $hasil && $hasil->format("Y-m-d") === $tanggal;
};

/* =========================================
   PROSES PEMINJAMAN DAN PENGEMBALIAN
========================================= */

try {
    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        if (!hash_equals(
            $token,
            $_POST["csrf_token"] ?? ""
        )) {
            throw new Exception(
                "Sesi tidak valid. Muat ulang halaman."
            );
        }

        $aksi = $_POST["aksi"] ?? "";

        /* -------- PEMINJAMAN -------- */
        if ($aksi === "pinjam") {
            $nisn = trim($_POST["nisn"] ?? "");
            $idBuku = (int) ($_POST["id_buku"] ?? 0);
            $tanggalPinjam = $_POST["tanggal_pinjam"] ?? "";
            $tanggalTempo = $_POST["tanggal_jatuh_tempo"] ?? "";

            if (!preg_match('/^[0-9]{10}$/', $nisn)) {
                throw new Exception(
                    "NISN harus terdiri dari tepat 10 angka."
                );
            }

            if (
                !$tanggalValid($tanggalPinjam) ||
                !$tanggalValid($tanggalTempo)
            ) {
                throw new Exception("Tanggal peminjaman tidak valid.");
            }

            if ($tanggalTempo < $tanggalPinjam) {
                throw new Exception(
                    "Tanggal jatuh tempo tidak boleh sebelum tanggal pinjam."
                );
            }

            if ($idBuku < 1) {
                throw new Exception("Silakan pilih buku.");
            }

            $pdo->beginTransaction();

            // Pastikan anggota terdaftar dan akunnya aktif.
            $stmt = $pdo->prepare(
                "SELECT a.id_anggota
                 FROM anggota a
                 INNER JOIN users u ON u.id_user = a.id_user
                 WHERE a.nisn = ?
                   AND u.role = 'anggota'
                   AND u.is_active = 1
                 FOR UPDATE"
            );

            $stmt->execute([$nisn]);
            $anggota = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$anggota) {
                throw new Exception(
                    "Anggota tidak ditemukan atau akunnya tidak aktif."
                );
            }

            // Periksa stok buku.
            $stmt = $pdo->prepare(
                "SELECT id_buku, judul, stok_tersedia
                 FROM buku
                 WHERE id_buku = ?
                 FOR UPDATE"
            );

            $stmt->execute([$idBuku]);
            $buku = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$buku) {
                throw new Exception("Buku tidak ditemukan.");
            }

            if ((int) $buku["stok_tersedia"] < 1) {
                throw new Exception(
                    "Stok buku habis atau sedang dipinjam."
                );
            }

            $idPetugas = isset($user["id_user"])
                ? (int) $user["id_user"]
                : null;

            // Kurangi stok tersedia satu buku.
            $stmt = $pdo->prepare(
                "UPDATE buku
                 SET stok_tersedia = stok_tersedia - 1
                 WHERE id_buku = ? AND stok_tersedia > 0"
            );

            $stmt->execute([$idBuku]);

            if ($stmt->rowCount() !== 1) {
                throw new Exception(
                    "Stok buku berubah. Silakan coba lagi."
                );
            }

            // Simpan transaksi.
            $stmt = $pdo->prepare(
                "INSERT INTO peminjaman (
                    id_anggota,
                    id_buku,
                    id_petugas,
                    tanggal_pinjam,
                    tanggal_jatuh_tempo,
                    denda,
                    status
                ) VALUES (?, ?, ?, ?, ?, 0, 'dipinjam')"
            );

            $stmt->execute([
                $anggota["id_anggota"],
                $idBuku,
                $idPetugas,
                $tanggalPinjam,
                $tanggalTempo
            ]);

            $pdo->commit();

            header("Location: transaksi.php?status=pinjam");
            exit;
        }

        /* -------- PENGEMBALIAN -------- */
        if ($aksi === "kembali") {
            $idPeminjaman = (int) (
                $_POST["id_peminjaman"] ?? 0
            );

            $tanggalKembali = $_POST["tanggal_kembali"] ?? "";

            if ($idPeminjaman < 1) {
                throw new Exception("Transaksi tidak valid.");
            }

            if (!$tanggalValid($tanggalKembali)) {
                throw new Exception(
                    "Tanggal pengembalian tidak valid."
                );
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT id_peminjaman, id_buku,
                        tanggal_pinjam, tanggal_jatuh_tempo, status
                 FROM peminjaman
                 WHERE id_peminjaman = ?
                 FOR UPDATE"
            );

            $stmt->execute([$idPeminjaman]);
            $transaksi = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$transaksi) {
                throw new Exception("Transaksi tidak ditemukan.");
            }

            if ($transaksi["status"] !== "dipinjam") {
                throw new Exception(
                    "Buku ini sudah dikembalikan sebelumnya."
                );
            }

            if ($tanggalKembali < $transaksi["tanggal_pinjam"]) {
                throw new Exception(
                    "Tanggal kembali tidak boleh sebelum tanggal pinjam."
                );
            }

            // Hitung denda berdasarkan tanggal yang dipilih.
            $tempo = new DateTimeImmutable(
                $transaksi["tanggal_jatuh_tempo"]
            );

            $kembali = new DateTimeImmutable($tanggalKembali);
            $hariTerlambat = 0;

            if ($kembali > $tempo) {
                $hariTerlambat = (int) $tempo->diff($kembali)->days;
            }

            $denda = $hariTerlambat * $dendaPerHari;

            $stmt = $pdo->prepare(
                "UPDATE peminjaman
                 SET tanggal_kembali = ?,
                     denda = ?,
                     status = 'dikembalikan'
                 WHERE id_peminjaman = ?
                   AND status = 'dipinjam'"
            );

            $stmt->execute([
                $tanggalKembali,
                $denda,
                $idPeminjaman
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new Exception(
                    "Status transaksi gagal diperbarui."
                );
            }

            // Tambahkan stok kembali.
            $stmt = $pdo->prepare(
                "UPDATE buku
                 SET stok_tersedia = stok_tersedia + 1
                 WHERE id_buku = ?"
            );

            $stmt->execute([$transaksi["id_buku"]]);

            $pdo->commit();

            header("Location: transaksi.php?status=kembali");
            exit;
        }

        throw new Exception("Aksi transaksi tidak dikenali.");
    }
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($e->getCode() === "23000") {
        $error = "Transaksi gagal karena data atau relasi tidak valid.";
    } else {
        $error = "Transaksi gagal disimpan. Periksa konfigurasi database.";
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $error = $e->getMessage();
}

/* =========================================
   AMBIL DATA UNTUK HALAMAN TRANSAKSI
========================================= */

// Pilihan buku yang stoknya masih tersedia.
$daftarBuku = $pdo->query(
    "SELECT id_buku, kode_buku, judul, stok_tersedia
     FROM buku
     WHERE stok_tersedia > 0
     ORDER BY judul"
)->fetchAll(PDO::FETCH_ASSOC);

// Peminjaman yang belum dikembalikan.
$sqlAktif = "
    SELECT p.*, a.nisn, u.nama AS nama_anggota,
           b.judul, b.kode_buku
    FROM peminjaman p
    INNER JOIN anggota a ON a.id_anggota = p.id_anggota
    INNER JOIN users u ON u.id_user = a.id_user
    INNER JOIN buku b ON b.id_buku = p.id_buku
    WHERE p.status = 'dipinjam'
";

$paramsAktif = [];

if ($cariKembali !== "") {
    $sqlAktif .= "
        AND (
            u.nama LIKE ?
            OR a.nisn LIKE ?
            OR b.judul LIKE ?
            OR CAST(p.id_peminjaman AS CHAR) LIKE ?
        )
    ";

    $kata = "%" . $cariKembali . "%";
    $paramsAktif = [$kata, $kata, $kata, $kata];
}

$sqlAktif .= " ORDER BY p.tanggal_jatuh_tempo ASC";

$stmt = $pdo->prepare($sqlAktif);
$stmt->execute($paramsAktif);
$pinjamanAktif = $stmt->fetchAll(PDO::FETCH_ASSOC);

$hariIni = date("Y-m-d");
$defaultTempo = date("Y-m-d", strtotime("+14 days"));
?>

<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Transaksi Perpustakaan</title>
    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        .transaction-note {
            padding: 12px 14px;
            margin: 12px 0;
            border-radius: 10px;
            background: #f3edff;
            color: #65429c;
            font-size: 13px;
            line-height: 1.6;
        }

        .transaction-alert {
            padding: 14px 18px;
            border-radius: 12px;
            margin-bottom: 18px;
            background: #eaf7ed;
            color: #21683b;
        }

        .transaction-error {
            padding: 14px 18px;
            border-radius: 12px;
            margin-bottom: 18px;
            background: #fff0f0;
            color: #a52222;
        }

        .transaction-field {
            display: flex;
            flex-direction: column;
            gap: 7px;
            margin-bottom: 14px;
        }

        .transaction-field label {
            font-size: 13px;
            font-weight: 600;
        }

        .transaction-field input,
        .transaction-field select {
            width: 100%;
            box-sizing: border-box;
        }

        .transaction-stat {
            display: flex;
            gap: 14px;
            flex-wrap: wrap;
            margin: 18px 0;
        }

        .transaction-stat-item {
            flex: 1;
            min-width: 150px;
            padding: 16px;
            border: 1px solid #eee7f8;
            border-radius: 14px;
            background: #fff;
        }

        .transaction-stat-item span {
            display: block;
            color: #82768e;
            font-size: 13px;
            margin-bottom: 6px;
        }

        .transaction-stat-item strong {
            font-size: 22px;
            color: #382255;
        }

        .transaction-actions {
            display: flex;
            gap: 8px;
            align-items: center;
            flex-wrap: wrap;
        }

        .transaction-actions input[type="date"] {
            min-width: 130px;
            padding: 8px;
            border: 1px solid #e5def2;
            border-radius: 8px;
        }

        .section-title {
            margin: 28px 0 14px;
        }

        .history-link {
            white-space: nowrap;
            text-decoration: none;
        }

        @media(max-width:700px) {
            .transaction-actions input[type="date"] {
                width: 100%;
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
                <a href="kelola-data.php">
                    <span class="icon">▤</span>Kelola Data
                </a>
                <a class="active" href="transaksi.php">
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
                <form class="search" method="get" action="transaksi.php">
                    <input
                        name="cari_kembali"
                        placeholder="Cari transaksi atau anggota..."
                        value="<?= e($cariKembali) ?>">
                    <button type="submit"
                        class="sicon"
                        style="border:0;background:transparent;cursor:pointer">
                        ⌕
                    </button>
                </form>

                <div class="profile">
                    <div class="avatar">👨‍💼</div>
                    <div>
                        <strong><?= e($user["nama"] ?? "Petugas") ?></strong>
                        <span>Petugas</span>
                    </div>
                </div>
            </header>

            <section class="page">

                <div class="page-head">
                    <div>
                        <h2>Transaksi Perpustakaan</h2>
                        <p>Kelola proses peminjaman, pengembalian, dan denda.</p>
                    </div>

                    <a class="btn light history-link"
                        href="riwayat-transaksi.php">
                        Riwayat Transaksi →
                    </a>
                </div>

                <?php if ($pesan): ?>
                    <div class="transaction-alert">
                        <?= e($pesan) ?>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="transaction-error">
                        <?= e($error) ?>
                    </div>
                <?php endif; ?>

                <div class="transaction-stat">
                    <div class="transaction-stat-item">
                        <span>Transaksi Aktif</span>
                        <strong><?= count($pinjamanAktif) ?></strong>
                    </div>

                    <div class="transaction-stat-item">
                        <span>Denda per Hari</span>
                        <strong><?= rupiah($dendaPerHari) ?></strong>
                    </div>
                </div>

                <div class="grid-2">

                    <!-- FORM PEMINJAMAN -->
                    <div class="card" style="padding:20px">
                        <h3 style="margin-top:0">Peminjaman Buku</h3>

                        <p style="color:#817895;font-size:13px">
                            Masukkan NISN anggota dan pilih buku yang tersedia.
                        </p>

                        <form method="post" action="transaksi.php">
                            <input type="hidden"
                                name="csrf_token"
                                value="<?= e($token) ?>">
                            <input type="hidden" name="aksi" value="pinjam">

                            <div class="transaction-field">
                                <label for="nisn">NISN Anggota</label>
                                <input
                                    class="input"
                                    type="text"
                                    id="nisn"
                                    name="nisn"
                                    inputmode="numeric"
                                    pattern="[0-9]{10}"
                                    maxlength="10"
                                    oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0,10)"
                                    placeholder="Masukkan NISN 10 digit"
                                    required>
                            </div>

                            <div class="transaction-field">
                                <label for="id_buku">Pilih Buku</label>

                                <select class="input" id="id_buku"
                                    name="id_buku" required>
                                    <option value="">Pilih buku yang tersedia</option>

                                    <?php foreach ($daftarBuku as $b): ?>
                                        <option value="<?= (int)$b["id_buku"] ?>">
                                            <?= e($b["judul"]) ?>
                                            (<?= e($b["kode_buku"]) ?> — stok
                                            <?= (int)$b["stok_tersedia"] ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>

                                <?php if (!$daftarBuku): ?>
                                    <small style="color:#b42318">
                                        Tidak ada stok buku yang tersedia.
                                    </small>
                                <?php endif; ?>
                            </div>

                            <div class="grid-2" style="gap:12px">
                                <div class="transaction-field">
                                    <label for="tanggal_pinjam">Tanggal Pinjam</label>
                                    <input
                                        class="input"
                                        type="date"
                                        id="tanggal_pinjam"
                                        name="tanggal_pinjam"
                                        value="<?= e($hariIni) ?>"
                                        required>
                                </div>

                                <div class="transaction-field">
                                    <label for="tanggal_jatuh_tempo">Jatuh Tempo</label>
                                    <input
                                        class="input"
                                        type="date"
                                        id="tanggal_jatuh_tempo"
                                        name="tanggal_jatuh_tempo"
                                        value="<?= e($defaultTempo) ?>"
                                        min="<?= e($hariIni) ?>"
                                        required>
                                </div>
                            </div>

                            <div class="transaction-note">
                                Setelah peminjaman berhasil, stok tersedia
                                otomatis berkurang satu. Jatuh tempo awal
                                diatur 14 hari setelah tanggal pinjam.
                            </div>

                            <button
                                class="btn primary"
                                style="margin-top:8px;width:100%"
                                type="submit"
                                <?= !$daftarBuku ? "disabled" : "" ?>>
                                Proses Peminjaman
                            </button>
                        </form>
                    </div>

                    <!-- PENCARIAN PENGEMBALIAN -->
                    <div class="card" style="padding:20px">
                        <h3 style="margin-top:0">Pengembalian Buku</h3>

                        <p style="color:#817895;font-size:13px">
                            Cari transaksi yang masih dipinjam untuk memproses
                            pengembaliannya.
                        </p>

                        <form method="get" action="transaksi.php">
                            <div class="transaction-field">
                                <label for="cari_kembali">
                                    NISN, nama, judul buku, atau ID transaksi
                                </label>

                                <input
                                    class="input"
                                    id="cari_kembali"
                                    name="cari_kembali"
                                    value="<?= e($cariKembali) ?>"
                                    placeholder="Contoh: 0098765432 atau Laskar Pelangi">
                            </div>

                            <button class="btn primary"
                                style="width:100%"
                                type="submit">
                                Cari Transaksi Aktif
                            </button>
                        </form>

                        <div class="transaction-note">
                            Pilih tanggal kembali pada tabel Peminjaman Aktif
                            di bawah. Stok dan denda akan diperbarui otomatis.
                        </div>
                    </div>
                </div>

                <!-- PEMINJAMAN AKTIF -->
                <div class="section-title">
                    <h3>Peminjaman Aktif</h3>
                    <p style="color:#817895;font-size:13px">
                        Buku yang saat ini masih dipinjam anggota.
                    </p>
                </div>

                <div class="card table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Anggota</th>
                                <th>Buku</th>
                                <th>Tanggal Pinjam</th>
                                <th>Jatuh Tempo</th>
                                <th>Status</th>
                                <th>Pengembalian</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (!$pinjamanAktif): ?>
                                <tr>
                                    <td colspan="7"
                                        style="text-align:center;padding:24px">
                                        Tidak ada transaksi aktif yang cocok.
                                    </td>
                                </tr>
                            <?php else: ?>

                                <?php foreach ($pinjamanAktif as $p): ?>
                                    <?php
                                    $terlambat =
                                        $p["tanggal_jatuh_tempo"] < $hariIni;

                                    $hariTelatAktif = 0;

                                    if ($terlambat) {
                                        $tempoAktif = new DateTimeImmutable(
                                            $p["tanggal_jatuh_tempo"]
                                        );

                                        $sekarangAktif = new DateTimeImmutable($hariIni);

                                        $hariTelatAktif = (int)
                                        $tempoAktif->diff($sekarangAktif)->days;
                                    }

                                    $perkiraanDenda =
                                        $hariTelatAktif * $dendaPerHari;
                                    ?>

                                    <tr>
                                        <td>#<?= (int)$p["id_peminjaman"] ?></td>

                                        <td>
                                            <strong><?= e($p["nama_anggota"]) ?></strong>
                                            <br>
                                            <small><?= e($p["nisn"]) ?></small>
                                        </td>

                                        <td>
                                            <?= e($p["judul"]) ?>
                                            <br>
                                            <small><?= e($p["kode_buku"]) ?></small>
                                        </td>

                                        <td><?= $formatTanggal($p["tanggal_pinjam"]) ?></td>

                                        <td><?= $formatTanggal($p["tanggal_jatuh_tempo"]) ?></td>

                                        <td>
                                            <?php if ($terlambat): ?>
                                                <span class="status warn">Terlambat</span>
                                                <br>
                                                <small>
                                                    <?= $hariTelatAktif ?> hari ·
                                                    <?= rupiah($perkiraanDenda) ?>
                                                </small>
                                            <?php else: ?>
                                                <span class="status ok">Dipinjam</span>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <form
                                                method="post"
                                                action="transaksi.php"
                                                onsubmit="return confirm('Proses pengembalian buku ini? Stok akan bertambah dan denda dihitung otomatis.')">
                                                <input type="hidden"
                                                    name="csrf_token"
                                                    value="<?= e($token) ?>">
                                                <input type="hidden"
                                                    name="aksi"
                                                    value="kembali">
                                                <input type="hidden"
                                                    name="id_peminjaman"
                                                    value="<?= (int)$p["id_peminjaman"] ?>">

                                                <div class="transaction-actions">
                                                    <input
                                                        type="date"
                                                        name="tanggal_kembali"
                                                        value="<?= e($hariIni) ?>"
                                                        min="<?= e($p["tanggal_pinjam"]) ?>"
                                                        required>

                                                    <button class="btn teal" type="submit">
                                                        Kembalikan
                                                    </button>
                                                </div>
                                            </form>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            </section>
        </main>
    </div>

    <script src="assets/js/app.js"></script>

    <script>
        const inputPinjam = document.getElementById("tanggal_pinjam");
        const inputTempo = document.getElementById("tanggal_jatuh_tempo");

        if (inputPinjam && inputTempo) {
            inputPinjam.addEventListener("change", function() {
                const tanggal = new Date(this.value + "T00:00:00");

                if (Number.isNaN(tanggal.getTime())) return;

                tanggal.setDate(tanggal.getDate() + 14);

                const tahun = tanggal.getFullYear();
                const bulan = String(tanggal.getMonth() + 1).padStart(2, "0");
                const hari = String(tanggal.getDate()).padStart(2, "0");

                inputTempo.min = this.value;
                inputTempo.value = `${tahun}-${bulan}-${hari}`;
            });
        }
    </script>

<?php require __DIR__ . '/includes/logout-modal.php'; ?>
</body>

</html>