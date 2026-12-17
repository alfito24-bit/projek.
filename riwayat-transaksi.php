<?php
require_once __DIR__ . "/includes/auth.php";
require_role("petugas");
require_once __DIR__ . "/config/database.php";

$user = current_user();

$perPage = 10;
$page = filter_var(
    $_GET["page"] ?? 1,
    FILTER_VALIDATE_INT
);

if ($page === false || $page === null || $page < 1) {
    $page = 1;
}

$cari = trim($_GET["cari"] ?? "");

/* Format tanggal Indonesia. */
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

/* Kondisi pencarian. */
$join = "
    FROM peminjaman p
    INNER JOIN anggota a ON a.id_anggota = p.id_anggota
    INNER JOIN users u ON u.id_user = a.id_user
    INNER JOIN buku b ON b.id_buku = p.id_buku
";

$where = "";
$params = [];

if ($cari !== "") {
    $where = "
        WHERE u.nama LIKE ?
           OR a.nisn LIKE ?
           OR b.judul LIKE ?
           OR CAST(p.id_peminjaman AS CHAR) LIKE ?
    ";

    $kata = "%" . $cari . "%";
    $params = [$kata, $kata, $kata, $kata];
}

/* Hitung jumlah transaksi. */
$stmt = $pdo->prepare(
    "SELECT COUNT(*) " . $join . $where
);
$stmt->execute($params);

$totalData = (int) $stmt->fetchColumn();

$totalHalaman = max(
    1,
    (int) ceil($totalData / $perPage)
);

if ($page > $totalHalaman) {
    $page = $totalHalaman;
}

$offset = ($page - 1) * $perPage;

/* Ambil 10 transaksi sesuai halaman. */
$sql = "
    SELECT p.*, a.nisn, u.nama AS nama_anggota,
           b.judul, b.kode_buku
    " . $join . $where . "
    ORDER BY p.id_peminjaman DESC
    LIMIT " . (int) $perPage . "
    OFFSET " . (int) $offset;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$riwayat = $stmt->fetchAll(PDO::FETCH_ASSOC);

$mulai = $totalData > 0 ? $offset + 1 : 0;
$sampai = min($offset + $perPage, $totalData);

$hariIni = date("Y-m-d");
?>

<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Riwayat Transaksi - Perpustakaan CEFADA</title>
    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        .history-summary {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin: 20px 0 14px;
            color: #817895;
            font-size: 14px;
        }

        .history-search {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }

        .history-search .grow {
            flex: 1;
            min-width: 180px;
        }

        .history-search input {
            box-sizing: border-box;
            width: 100%;
        }

        .history-pagination {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 22px 12px 8px;
        }

        .history-pagination a,
        .history-pagination span {
            display: inline-flex;
            min-width: 38px;
            height: 38px;
            box-sizing: border-box;
            align-items: center;
            justify-content: center;
            padding: 0 10px;
            border: 1px solid #e7def5;
            border-radius: 10px;
            background: #fff;
            color: #65429c;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
        }

        .history-pagination .current {
            border-color: #8044e5;
            background: #8044e5;
            color: #fff;
        }

        .history-pagination .disabled {
            color: #aaa1b5;
            background: #f8f6fb;
            border-color: #eeeaf3;
        }

        .history-pagination a:hover {
            border-color: #8044e5;
        }

        .history-status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .history-status.dipinjam {
            color: #7450ad;
            background: #f0e8ff;
        }

        .history-status.kembali {
            color: #267044;
            background: #e7f6ec;
        }

        .history-status.terlambat {
            color: #9a5816;
            background: #fff0d9;
        }

        @media(max-width:650px) {
            .history-pagination {
                gap: 5px;
            }

            .history-pagination a,
            .history-pagination span {
                min-width: 34px;
                height: 34px;
                padding: 0 7px;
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
                <form class="search"
                    method="get"
                    action="riwayat-transaksi.php">
                    <input
                        name="cari"
                        placeholder="Cari transaksi atau anggota..."
                        value="<?= e($cari) ?>">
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
                        <h2>Riwayat Transaksi</h2>
                        <p>Daftar peminjaman dan pengembalian buku perpustakaan.</p>
                    </div>

                    <a class="btn light" href="transaksi.php">
                        ← Kembali ke Transaksi
                    </a>
                </div>

                <div class="history-summary">
                    <span>
                        Menampilkan <strong><?= $mulai ?>–<?= $sampai ?></strong>
                        dari <strong><?= $totalData ?></strong> transaksi
                    </span>

                    <span>
                        Halaman <?= $page ?> dari <?= $totalHalaman ?>
                    </span>
                </div>

                <div class="card">
                    <form method="get"
                        action="riwayat-transaksi.php"
                        class="history-search">
                        <div class="grow">
                            <input
                                class="input"
                                name="cari"
                                value="<?= e($cari) ?>"
                                placeholder="Cari nama, NISN, judul buku, atau ID...">
                        </div>

                        <button class="btn primary" type="submit">Cari</button>

                        <a class="btn light"
                            href="riwayat-transaksi.php">
                            Reset
                        </a>
                    </form>

                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Nama Anggota</th>
                                    <th>Buku</th>
                                    <th>Tanggal Pinjam</th>
                                    <th>Jatuh Tempo</th>
                                    <th>Tanggal Kembali</th>
                                    <th>Status</th>
                                    <th>Denda</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php if (!$riwayat): ?>
                                    <tr>
                                        <td colspan="8"
                                            style="text-align:center;padding:26px">
                                            Tidak ada riwayat transaksi yang ditemukan.
                                        </td>
                                    </tr>
                                <?php else: ?>

                                    <?php foreach ($riwayat as $r): ?>
                                        <?php
                                        $terlambat =
                                            $r["status"] === "dipinjam" &&
                                            $r["tanggal_jatuh_tempo"] < $hariIni;
                                        ?>

                                        <tr>
                                            <td>#<?= (int)$r["id_peminjaman"] ?></td>

                                            <td>
                                                <strong><?= e($r["nama_anggota"]) ?></strong>
                                                <br>
                                                <small><?= e($r["nisn"]) ?></small>
                                            </td>

                                            <td>
                                                <?= e($r["judul"]) ?>
                                                <br>
                                                <small><?= e($r["kode_buku"]) ?></small>
                                            </td>

                                            <td>
                                                <?= $formatTanggal($r["tanggal_pinjam"]) ?>
                                            </td>

                                            <td>
                                                <?= $formatTanggal($r["tanggal_jatuh_tempo"]) ?>
                                            </td>

                                            <td>
                                                <?= $formatTanggal($r["tanggal_kembali"]) ?>
                                            </td>

                                            <td>
                                                <?php if ($r["status"] === "dikembalikan"): ?>
                                                    <span class="history-status kembali">
                                                        Dikembalikan
                                                    </span>
                                                <?php elseif ($terlambat): ?>
                                                    <span class="history-status terlambat">
                                                        Terlambat
                                                    </span>
                                                <?php else: ?>
                                                    <span class="history-status dipinjam">
                                                        Dipinjam
                                                    </span>
                                                <?php endif; ?>
                                            </td>

                                            <td><?= rupiah($r["denda"]) ?></td>
                                        </tr>
                                    <?php endforeach; ?>

                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- PAGINATION -->
                    <nav class="history-pagination"
                        aria-label="Navigasi halaman">

                        <?php if ($page > 1): ?>
                            <a href="?<?= e(http_build_query([
                                            "page" => $page - 1,
                                            "cari" => $cari
                                        ])) ?>">
                                ‹ Sebelumnya
                            </a>
                        <?php else: ?>
                            <span class="disabled">‹ Sebelumnya</span>
                        <?php endif; ?>

                        <?php
                        $awalHalaman = max(1, $page - 2);
                        $akhirHalaman = min($totalHalaman, $page + 2);

                        for (
                            $nomor = $awalHalaman;
                            $nomor <= $akhirHalaman;
                            $nomor++
                        ):
                        ?>
                            <?php if ($nomor === $page): ?>
                                <span class="current" aria-current="page">
                                    <?= $nomor ?>
                                </span>
                            <?php else: ?>
                                <a href="?<?= e(http_build_query([
                                                "page" => $nomor,
                                                "cari" => $cari
                                            ])) ?>">
                                    <?= $nomor ?>
                                </a>
                            <?php endif; ?>
                        <?php endfor; ?>

                        <?php if ($page < $totalHalaman): ?>
                            <a href="?<?= e(http_build_query([
                                            "page" => $page + 1,
                                            "cari" => $cari
                                        ])) ?>">
                                Selanjutnya ›
                            </a>
                        <?php else: ?>
                            <span class="disabled">Selanjutnya ›</span>
                        <?php endif; ?>

                    </nav>
                </div>
            </section>
        </main>
    </div>

    <script src="assets/js/app.js"></script>
<?php require __DIR__ . '/includes/logout-modal.php'; ?>
</body>

</html>