
<?php
require_once __DIR__ . "/includes/auth.php";
require_role("petugas");
require_once __DIR__ . "/config/database.php";

$user = current_user();

$bulan = filter_var(
    $_GET["bulan"] ?? date("n"),
    FILTER_VALIDATE_INT
);

$tahun = filter_var(
    $_GET["tahun"] ?? date("Y"),
    FILTER_VALIDATE_INT
);

if ($bulan === false || $bulan < 1 || $bulan > 12) {
    $bulan = (int) date("n");
}

if ($tahun === false || $tahun < 2000 || $tahun > 2100) {
    $tahun = (int) date("Y");
}

$bulan = (int) $bulan;
$tahun = (int) $tahun;

$jenis = $_GET["jenis"] ?? "peminjaman";
$jenisValid = ["peminjaman", "pengembalian", "buku", "anggota", "denda"];

if (!in_array($jenis, $jenisValid, true)) {
    $jenis = "peminjaman";
}

$periodeAwal = sprintf("%04d-%02d-01", $tahun, $bulan);
$periodeAkhir = date("Y-m-t", strtotime($periodeAwal));

$namaBulan = [
    1 => "Januari",
    2 => "Februari",
    3 => "Maret",
    4 => "April",
    5 => "Mei",
    6 => "Juni",
    7 => "Juli",
    8 => "Agustus",
    9 => "September",
    10 => "Oktober",
    11 => "November",
    12 => "Desember"
];

$namaPeriode = $namaBulan[$bulan] . " " . $tahun;

/* ==========================================
   RINGKASAN LAPORAN
========================================== */

// Total judul buku saat ini.
$totalBuku = (int) $pdo->query(
    "SELECT COUNT(*) FROM buku"
)->fetchColumn();

// Total transaksi peminjaman pada bulan terpilih.
$stmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM peminjaman
     WHERE tanggal_pinjam BETWEEN ? AND ?"
);
$stmt->execute([$periodeAwal, $periodeAkhir]);
$totalPinjam = (int) $stmt->fetchColumn();

// Total pengembalian pada bulan terpilih.
$stmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM peminjaman
     WHERE status = 'dikembalikan'
       AND tanggal_kembali BETWEEN ? AND ?"
);
$stmt->execute([$periodeAwal, $periodeAkhir]);
$totalKembali = (int) $stmt->fetchColumn();

// Total denda transaksi yang dikembalikan pada bulan terpilih.
$stmt = $pdo->prepare(
    "SELECT COALESCE(SUM(denda), 0)
     FROM peminjaman
     WHERE status = 'dikembalikan'
       AND tanggal_kembali BETWEEN ? AND ?"
);
$stmt->execute([$periodeAwal, $periodeAkhir]);
$totalDenda = (float) $stmt->fetchColumn();

/* ==========================================
   DATA GRAFIK DAN TABEL
========================================== */

$chartData = [];
$dataList = [];
$judulGrafik = "";
$judulTabel = "";

if ($jenis === "peminjaman") {
    $judulGrafik = "Jumlah Peminjaman per Tanggal";
    $judulTabel = "Data Peminjaman";

    $stmt = $pdo->prepare(
        "SELECT DATE_FORMAT(tanggal_pinjam, '%d-%m-%Y') AS label,
                COUNT(*) AS total
         FROM peminjaman
         WHERE tanggal_pinjam BETWEEN ? AND ?
         GROUP BY tanggal_pinjam
         ORDER BY tanggal_pinjam"
    );
    $stmt->execute([$periodeAwal, $periodeAkhir]);
    $chartData = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare(
        "SELECT p.*, a.nisn, u.nama AS nama_anggota,
                b.judul, b.kode_buku,
                p.tanggal_pinjam AS tanggal_laporan
         FROM peminjaman p
         JOIN anggota a ON a.id_anggota = p.id_anggota
         JOIN users u ON u.id_user = a.id_user
         JOIN buku b ON b.id_buku = p.id_buku
         WHERE p.tanggal_pinjam BETWEEN ? AND ?
         ORDER BY p.tanggal_pinjam DESC, p.id_peminjaman DESC"
    );
    $stmt->execute([$periodeAwal, $periodeAkhir]);
    $dataList = $stmt->fetchAll(PDO::FETCH_ASSOC);

} elseif ($jenis === "pengembalian") {
    $judulGrafik = "Jumlah Pengembalian per Tanggal";
    $judulTabel = "Data Pengembalian";

    $stmt = $pdo->prepare(
        "SELECT DATE_FORMAT(tanggal_kembali, '%d-%m-%Y') AS label,
                COUNT(*) AS total
         FROM peminjaman
         WHERE status = 'dikembalikan'
           AND tanggal_kembali BETWEEN ? AND ?
         GROUP BY tanggal_kembali
         ORDER BY tanggal_kembali"
    );
    $stmt->execute([$periodeAwal, $periodeAkhir]);
    $chartData = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare(
        "SELECT p.*, a.nisn, u.nama AS nama_anggota,
                b.judul, b.kode_buku,
                p.tanggal_kembali AS tanggal_laporan
         FROM peminjaman p
         JOIN anggota a ON a.id_anggota = p.id_anggota
         JOIN users u ON u.id_user = a.id_user
         JOIN buku b ON b.id_buku = p.id_buku
         WHERE p.status = 'dikembalikan'
           AND p.tanggal_kembali BETWEEN ? AND ?
         ORDER BY p.tanggal_kembali DESC, p.id_peminjaman DESC"
    );
    $stmt->execute([$periodeAwal, $periodeAkhir]);
    $dataList = $stmt->fetchAll(PDO::FETCH_ASSOC);

} elseif ($jenis === "denda") {
    $judulGrafik = "Total Denda per Tanggal";
    $judulTabel = "Data Denda";

    $stmt = $pdo->prepare(
        "SELECT DATE_FORMAT(tanggal_kembali, '%d-%m-%Y') AS label,
                SUM(denda) AS total
         FROM peminjaman
         WHERE status = 'dikembalikan'
           AND denda > 0
           AND tanggal_kembali BETWEEN ? AND ?
         GROUP BY tanggal_kembali
         ORDER BY tanggal_kembali"
    );
    $stmt->execute([$periodeAwal, $periodeAkhir]);
    $chartData = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare(
        "SELECT p.*, a.nisn, u.nama AS nama_anggota,
                b.judul, b.kode_buku,
                p.tanggal_kembali AS tanggal_laporan
         FROM peminjaman p
         JOIN anggota a ON a.id_anggota = p.id_anggota
         JOIN users u ON u.id_user = a.id_user
         JOIN buku b ON b.id_buku = p.id_buku
         WHERE p.status = 'dikembalikan'
           AND p.denda > 0
           AND p.tanggal_kembali BETWEEN ? AND ?
         ORDER BY p.tanggal_kembali DESC, p.id_peminjaman DESC"
    );
    $stmt->execute([$periodeAwal, $periodeAkhir]);
    $dataList = $stmt->fetchAll(PDO::FETCH_ASSOC);

} elseif ($jenis === "buku") {
    $judulGrafik = "Jumlah Buku per Kategori";
    $judulTabel = "Data Koleksi Buku";

    $stmt = $pdo->query(
        "SELECT k.nama_kategori AS label,
                COUNT(b.id_buku) AS total
         FROM kategori k
         LEFT JOIN buku b ON b.id_kategori = k.id_kategori
         GROUP BY k.id_kategori, k.nama_kategori
         ORDER BY total DESC"
    );
    $chartData = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->query(
        "SELECT b.*, k.nama_kategori
         FROM buku b
         LEFT JOIN kategori k ON k.id_kategori = b.id_kategori
         ORDER BY b.judul"
    );
    $dataList = $stmt->fetchAll(PDO::FETCH_ASSOC);

} else {
    $judulGrafik = "Jumlah Anggota per Kelas";
    $judulTabel = "Data Anggota";

    $stmt = $pdo->query(
        "SELECT a.kelas AS label, COUNT(*) AS total
         FROM anggota a
         GROUP BY a.kelas
         ORDER BY total DESC"
    );
    $chartData = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->query(
        "SELECT a.*, u.nama
         FROM anggota a
         JOIN users u ON u.id_user = a.id_user
         ORDER BY u.nama"
    );
    $dataList = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

if (count($chartData) > 12 &&
    in_array($jenis, ["peminjaman", "pengembalian", "denda"], true)) {
    $chartData = array_slice($chartData, -12);
}

$nilaiGrafik = array_map(
    static fn($item) => (float) $item["total"],
    $chartData
);

$maksGrafik = count($nilaiGrafik) > 0
    ? max($nilaiGrafik)
    : 0;

$totalBaris = count($dataList);
$hariIni = date("Y-m-d");
?>

<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Laporan Perpustakaan</title>
    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        .report-filter {
            display: flex;
            align-items: end;
            flex-wrap: wrap;
            gap: 12px;
            padding: 0 0 20px;
        }

        .report-filter label {
            display: flex;
            flex-direction: column;
            gap: 7px;
            color: #514467;
            font-size: 13px;
            font-weight: 600;
        }

        .report-filter select {
            min-height: 42px;
            box-sizing: border-box;
        }

        .report-chart {
            display: flex;
            flex-direction: column;
            gap: 15px;
            margin-top: 22px;
        }

        .report-chart-row {
            display: grid;
            grid-template-columns: minmax(100px, 150px) minmax(80px, 1fr) 100px;
            gap: 12px;
            align-items: center;
        }

        .report-chart-label {
            overflow-wrap: anywhere;
            color: #55466d;
            font-size: 13px;
        }

        .report-chart-track {
            height: 16px;
            overflow: hidden;
            border-radius: 20px;
            background: #f0ebf8;
        }

        .report-chart-bar {
            height: 100%;
            border-radius: 20px;
            background: linear-gradient(90deg, #9364e7, #7040c7);
            transition: width .3s ease;
        }

        .report-chart-value {
            color: #493365;
            text-align: right;
            font-size: 13px;
            font-weight: 700;
            overflow-wrap: anywhere;
        }

        .report-empty {
            padding: 30px 15px;
            margin-top: 18px;
            text-align: center;
            border: 1px dashed #d9cfeb;
            border-radius: 14px;
            background: #fcfbff;
            color: #817895;
        }

        .report-table-title {
            margin: 28px 0 14px;
        }

        .report-table-title p {
            color: #817895;
            font-size: 13px;
        }

        .report-number {
            white-space: nowrap;
        }

        .report-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        @media(max-width:650px) {
            .report-chart-row {
                grid-template-columns: 90px minmax(50px, 1fr) 80px;
                gap: 7px;
            }

            .report-chart-label,
            .report-chart-value {
                font-size: 11px;
            }
        }

        @media print {
            .sidebar,
            .topbar,
            .report-filter,
            .report-actions {
                display: none !important;
            }

            .main {
                margin: 0 !important;
                width: 100% !important;
            }

            .page {
                padding: 0 !important;
            }

            body {
                background: #fff !important;
            }

            .card {
                box-shadow: none !important;
                border: 1px solid #ddd !important;
                break-inside: avoid;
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
            <a href="dashboard-petugas.php"><span class="icon">⌂</span>Dashboard</a>
            <a href="kelola-data.php"><span class="icon">▤</span>Kelola Data</a>
            <a href="transaksi.php"><span class="icon">↔</span>Transaksi</a>
            <a class="active" href="laporan.php"><span class="icon">▥</span>Laporan</a>
            <a href="#"><span class="icon">♙</span>Profil</a>
            <div class="nav-sep"></div>
            <a href="#" class="logout-trigger"><span class="icon">⇥</span>Keluar</a>
        </nav>
    </aside>

    <main  class="main">
        <header class="topbar">
            <div class="search">
                <input placeholder="Laporan Perpustakaan" readonly>
                <span class="sicon">⌕</span>
            </div>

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
                    <h2>Laporan Perpustakaan</h2>
                    <p>Rekapitulasi perpustakaan bulan <?= e($namaPeriode) ?>.</p>
                </div>

                <div class="report-actions">
                    <button class="btn primary" type="button"
                            onclick="window.print()">
                        Cetak / Simpan PDF
                    </button>
                </div>
            </div>

            <!-- KARTU RINGKASAN -->
            <div class="grid-4">
                <div class="card stat">
                    <div class="bubble purple">📚</div>
                    <div>
                        <small>Total Buku Saat Ini</small>
                        <strong><?= number_format($totalBuku, 0, ",", ".") ?></strong>
                    </div>
                </div>

                <div class="card stat">
                    <div class="bubble teal">↗</div>
                    <div>
                        <small>Total Pinjam Bulan Ini</small>
                        <strong><?= number_format($totalPinjam, 0, ",", ".") ?></strong>
                    </div>
                </div>

                <div class="card stat">
                    <div class="bubble orange">↩</div>
                    <div>
                        <small>Total Kembali Bulan Ini</small>
                        <strong><?= number_format($totalKembali, 0, ",", ".") ?></strong>
                    </div>
                </div>

                <div class="card stat">
                    <div class="bubble pink">Rp</div>
                    <div>
                        <small>Total Denda Bulan Ini</small>
                        <strong style="font-size:20px">
                            <?= rupiah($totalDenda) ?>
                        </strong>
                    </div>
                </div>
            </div>

            <!-- FILTER BULAN DAN TAHUN -->
            <div class="card" style="margin-top:18px;padding:20px">
                <form class="report-filter" method="get" action="laporan.php">
                    <label>
                        Jenis Laporan
                        <select class="select" name="jenis">
                            <option value="peminjaman"
                                <?= $jenis === "peminjaman" ? "selected" : "" ?>>
                                Peminjaman
                            </option>
                            <option value="pengembalian"
                                <?= $jenis === "pengembalian" ? "selected" : "" ?>>
                                Pengembalian
                            </option>
                            <option value="buku"
                                <?= $jenis === "buku" ? "selected" : "" ?>>
                                Buku
                            </option>
                            <option value="anggota"
                                <?= $jenis === "anggota" ? "selected" : "" ?>>
                                Anggota
                            </option>
                            <option value="denda"
                                <?= $jenis === "denda" ? "selected" : "" ?>>
                                Denda
                            </option>
                        </select>
                    </label>

                    <label>
                        Bulan
                        <select class="select" name="bulan">
                            <?php foreach ($namaBulan as $nomor => $nama): ?>
                                <option value="<?= $nomor ?>"
                                    <?= $bulan === $nomor ? "selected" : "" ?>>
                                    <?= e($nama) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label>
                        Tahun
                        <select class="select" name="tahun">
                            <?php for ($th = (int)date("Y") - 5;
                                       $th <= (int)date("Y") + 1;
                                       $th++): ?>
                                <option value="<?= $th ?>"
                                    <?= $tahun === $th ? "selected" : "" ?>>
                                    <?= $th ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </label>

                    <button class="btn primary" type="submit">
                        Tampilkan
                    </button>
                </form>

                <div style="color:#817895;font-size:13px">
                    Periode:
                    <strong><?= e($namaPeriode) ?></strong>
                </div>

                <!-- GRAFIK -->
                <div style="margin-top:24px">
                    <h3 style="margin-bottom:5px">
                        <?= e($judulGrafik) ?>
                    </h3>

                    <p style="color:#817895;font-size:13px">
                        <?php if (in_array($jenis, ["buku", "anggota"], true)): ?>
                            Menampilkan kondisi data terkini.
                        <?php else: ?>
                            Data transaksi untuk bulan <?= e($namaPeriode) ?>.
                        <?php endif; ?>
                    </p>
                </div>

                <?php if (!$chartData): ?>
                    <div class="report-empty">
                        <div style="font-size:42px;margin-bottom:8px">📊</div>
                        <strong>Belum ada data untuk ditampilkan</strong>
                        <p style="font-size:13px;margin-top:6px">
                            Data grafik akan muncul otomatis setelah data
                            yang sesuai tersedia di database.
                        </p>
                    </div>
                <?php else: ?>
                    <div class="report-chart">
                        <?php foreach ($chartData as $bar): ?>
                            <?php
                            $nilai = (float) $bar["total"];
                            $persen = $maksGrafik > 0
                                ? ($nilai / $maksGrafik) * 100
                                : 0;
                            ?>
                            <div class="report-chart-row">
                                <div class="report-chart-label">
                                    <?= e($bar["label"]) ?>
                                </div>

                                <div class="report-chart-track">
                                    <div class="report-chart-bar"
                                         style="width:<?= min(100, $persen) ?>%">
                                    </div>
                                </div>

                                <div class="report-chart-value">
                                    <?php if ($jenis === "denda"): ?>
                                        <?= rupiah($nilai) ?>
                                    <?php else: ?>
                                        <?= number_format($nilai, 0, ",", ".") ?>
                                        <?= in_array($jenis, ["buku", "anggota"], true)
                                            ? "data" : "transaksi" ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- TABEL LAPORAN -->
            <div class="report-table-title">
                <h3><?= e($judulTabel) ?></h3>
                <p>
                    Jumlah data:
                    <?= number_format($totalBaris, 0, ",", ".") ?>
                </p>
            </div>

            <div class="card table-wrap">
                <table>
                    <thead>
                    <?php if (in_array($jenis, ["peminjaman", "pengembalian", "denda"], true)): ?>
                        <tr>
                            <th>ID</th>
                            <th>Tanggal</th>
                            <th>Nama Anggota</th>
                            <th>NISN</th>
                            <th>Buku</th>
                            <th>Status</th>
                            <th>Denda</th>
                        </tr>
                    <?php elseif ($jenis === "buku"): ?>
                        <tr>
                            <th>No</th>
                            <th>Kode Buku</th>
                            <th>Judul Buku</th>
                            <th>Penulis</th>
                            <th>Kategori</th>
                            <th>Stok Total</th>
                            <th>Stok Tersedia</th>
                        </tr>
                    <?php else: ?>
                        <tr>
                            <th>No</th>
                            <th>Nama Anggota</th>
                            <th>NISN</th>
                            <th>Kelas</th>
                            <th>Jenis Kelamin</th>
                            <th>No. HP</th>
                        </tr>
                    <?php endif; ?>
                    </thead>

                    <tbody>
                    <?php if (!$dataList): ?>
                        <tr>
                            <td colspan="7"
                                style="text-align:center;padding:24px">
                                Tidak ada data untuk ditampilkan.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($dataList as $i => $row): ?>
                            <tr>
                                <?php if (in_array($jenis, ["peminjaman", "pengembalian", "denda"], true)): ?>
                                    <td>#<?= (int)$row["id_peminjaman"] ?></td>
                                    <td><?= e($row["tanggal_laporan"]) ?></td>
                                    <td><?= e($row["nama_anggota"]) ?></td>
                                    <td><?= e($row["nisn"]) ?></td>
                                    <td>
                                        <?= e($row["judul"]) ?>
                                        <br>
                                        <small><?= e($row["kode_buku"]) ?></small>
                                    </td>
                                    <td>
                                        <?php if ($row["status"] === "dikembalikan"): ?>
                                            <span class="status ok">Dikembalikan</span>
                                        <?php elseif ($row["tanggal_jatuh_tempo"] < $hariIni): ?>
                                            <span class="status warn">Terlambat</span>
                                        <?php else: ?>
                                            <span class="status info">Dipinjam</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="report-number">
                                        <?= rupiah($row["denda"]) ?>
                                    </td>

                                <?php elseif ($jenis === "buku"): ?>
                                    <td><?= $i + 1 ?></td>
                                    <td><?= e($row["kode_buku"]) ?></td>
                                    <td><?= e($row["judul"]) ?></td>
                                    <td><?= e($row["penulis"]) ?></td>
                                    <td><?= e($row["nama_kategori"] ?? "-") ?></td>
                                    <td><?= (int)$row["stok_total"] ?></td>
                                    <td><?= (int)$row["stok_tersedia"] ?></td>

                                <?php else: ?>
                                    <td><?= $i + 1 ?></td>
                                    <td><?= e($row["nama"]) ?></td>
                                    <td><?= e($row["nisn"]) ?></td>
                                    <td><?= e($row["kelas"]) ?></td>
                                    <td><?= e($row["jenis_kelamin"] ?? "-") ?></td>
                                    <td><?= e($row["no_hp"] ?? "-") ?></td>
                                <?php endif; ?>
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
<?php require __DIR__ . '/includes/logout-modal.php'; ?>
</body>
</html>  
