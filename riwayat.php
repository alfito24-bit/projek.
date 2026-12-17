<?php
require_once __DIR__ . '/includes/auth.php';
require_role('anggota');

$user = current_user();
$idAnggota = (int)($user['id_anggota'] ?? 0);

try {
    require __DIR__ . '/config/database.php';

    $stmt = $pdo->prepare(
        'SELECT p.*, b.judul, b.penulis, b.cover
         FROM peminjaman p
         JOIN buku b ON b.id_buku = p.id_buku
         WHERE p.id_anggota = :id
         ORDER BY p.tanggal_pinjam DESC, p.id_peminjaman DESC'
    );

    $stmt->execute(['id' => $idAnggota]);
    $loans = $stmt->fetchAll();

    $total = count($loans);
    $active = 0;
    $returned = 0;
    $fine = 0.0;

    foreach ($loans as $loan) {
        if (loan_status($loan) === 'Dikembalikan') {
            $returned++;
        } else {
            $active++;
        }

        $fine += (float)$loan['denda'];
    }
} catch (Throwable $ex) {
    http_response_code(500);
    exit('Database belum siap. Impor database.sql dan pastikan MySQL aktif di Laragon.');
}
?>
<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Riwayat Peminjaman • Perpustakaan CEFADA</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        /* Perbaikan khusus halaman riwayat */
        .riwayat-page {
            min-width: 0;
            max-width: 100%;
        }

        .riwayat-page .history-stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }

        .riwayat-page .history-card {
            margin-top: 18px;
            min-width: 0;
            overflow: hidden;
        }

        .riwayat-page .table-wrap {
            width: 100%;
            max-width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        .riwayat-page table {
            width: 100%;
            min-width: 850px;
        }

        .riwayat-page .history-heading p {
            color: var(--muted);
            line-height: 1.6;
        }

        .riwayat-page .table-hint {
            display: none;
            padding: 12px 16px 0;
            margin: 0;
            color: var(--muted);
            font-size: 11px;
        }

        /* Tablet */
        @media (max-width: 860px) {
            body.riwayat-page .app {
                display: block !important;
                width: 100%;
                overflow-x: hidden;
            }

            body.riwayat-page .sidebar {
                position: relative !important;
                top: auto;
                right: auto;
                bottom: auto;
                left: auto;
                width: 100% !important;
                height: auto !important;
                min-height: 0;
                padding: 18px 14px;
            }

            body.riwayat-page .brand {
                padding: 4px 4px 16px;
            }

            body.riwayat-page .tagline {
                padding: 14px 4px 8px;
            }

            body.riwayat-page .nav {
                display: flex !important;
                flex-direction: row !important;
                flex-wrap: nowrap !important;
                gap: 8px;
                margin-top: 8px;
                padding: 4px 0 10px;
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }

            body.riwayat-page .nav a {
                flex: 0 0 auto;
                white-space: nowrap;
                padding: 11px 13px;
            }

            body.riwayat-page .nav-sep {
                flex: 0 0 1px;
                width: 1px;
                height: auto;
                margin: 4px 2px;
            }

            body.riwayat-page .main {
                width: 100% !important;
                min-width: 0;
                margin-left: 0 !important;
            }

            body.riwayat-page .topbar {
                position: static;
                display: flex;
                flex-wrap: wrap;
                gap: 12px;
                width: 100%;
                height: auto;
                padding: 16px;
            }

            body.riwayat-page .search {
                flex: 1 1 260px;
                width: auto;
                min-width: 0;
            }

            body.riwayat-page .page {
                width: 100%;
                min-width: 0;
                padding: 20px 16px;
            }

            body.riwayat-page .history-stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 12px;
            }

            body.riwayat-page .stat {
                min-width: 0;
                padding: 15px;
            }

            body.riwayat-page .stat strong {
                overflow-wrap: anywhere;
            }
        }

        /* HP */
        @media (max-width: 560px) {
            body.riwayat-page .topbar {
                flex-direction: column;
                align-items: stretch;
            }

            body.riwayat-page .search {
                width: 100%;
                flex: 1 1 auto;
            }

            body.riwayat-page .profile {
                align-self: flex-start;
            }

            body.riwayat-page .profile>.avatar {
                display: grid !important;
                flex: 0 0 42px;
            }

            body.riwayat-page .profile>div:last-child {
                display: block !important;
            }

            body.riwayat-page .page {
                padding: 16px 12px;
            }

            body.riwayat-page .page-head {
                display: block;
                margin-bottom: 16px;
            }

            body.riwayat-page .page-head h2 {
                font-size: 23px;
                line-height: 1.3;
            }

            body.riwayat-page .page-head p {
                font-size: 12px;
            }

            body.riwayat-page .history-stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 10px;
            }

            body.riwayat-page .stat {
                display: flex;
                align-items: center;
                gap: 9px;
                padding: 12px 10px;
            }

            body.riwayat-page .stat .bubble {
                flex: 0 0 38px;
                width: 38px;
                height: 38px;
                font-size: 18px;
                border-radius: 12px;
            }

            body.riwayat-page .stat small {
                font-size: 10px;
                line-height: 1.4;
            }

            body.riwayat-page .stat strong {
                font-size: 16px;
            }

            body.riwayat-page .history-card {
                margin-top: 14px;
                border-radius: 14px;
            }

            body.riwayat-page .table-hint {
                display: block;
            }

            body.riwayat-page .table-wrap {
                padding-top: 8px;
            }

            body.riwayat-page table {
                min-width: 850px;
            }

            body.riwayat-page th,
            body.riwayat-page td {
                padding: 12px;
                font-size: 11px;
                white-space: nowrap;
            }

            body.riwayat-page .notice {
                font-size: 11px;
                line-height: 1.7;
                padding: 13px;
            }
        }

        @media (max-width: 350px) {
            body.riwayat-page .history-stats {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body class="riwayat-page">
    <div class="app">

        <aside class="sidebar">
            <div class="brand">
                <img src="assets/img/logo.png" alt="Logo">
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
                <a href="dashboard-anggota.php">
                    <span class="icon">⌂</span>Beranda
                </a>

                <a href="katalog.php">
                    <span class="icon">▤</span>Katalog Buku
                </a>

                <a class="active" href="riwayat.php">
                    <span class="icon">◷</span>Riwayat Peminjaman
                </a>

                <a href="#">
                    <span class="icon">♙</span>Profil Saya
                </a>

                <a href="#">
                    <span class="icon">ⓘ</span>Informasi
                </a>

                <div class="nav-sep"></div>

                <a href="#" class="logout-trigger">
                    <span class="icon">⇥</span>Keluar
                </a>
            </nav>
        </aside>

        <main class="main">
            <header class="topbar">
                <form class="search" method="get" action="katalog.php">
                    <input
                        type="search"
                        name="q"
                        placeholder="Cari buku, penulis, atau kategori..."
                        aria-label="Cari buku">
                    <button class="sicon" type="submit" aria-label="Cari">⌕</button>
                </form>

                <div class="profile">
                    <div class="avatar">👨‍🎓</div>
                    <div>
                        <strong><?= e($user['nama']) ?></strong>
                        <span>Anggota</span>
                    </div>
                </div>
            </header>

            <section class="page">
                <div class="page-head history-heading">
                    <div>
                        <h2>Riwayat Peminjaman</h2>
                        <p>Lihat buku yang pernah kamu pinjam beserta status dan dendanya.</p>
                    </div>
                </div>

                <div class="history-stats">
                    <div class="card stat">
                        <div class="bubble purple">📚</div>
                        <div>
                            <small>Total Peminjaman</small>
                            <strong><?= $total ?></strong>
                        </div>
                    </div>

                    <div class="card stat">
                        <div class="bubble teal">✓</div>
                        <div>
                            <small>Belum Dikembalikan</small>
                            <strong><?= $active ?></strong>
                        </div>
                    </div>

                    <div class="card stat">
                        <div class="bubble orange">↩</div>
                        <div>
                            <small>Sudah Dikembalikan</small>
                            <strong><?= $returned ?></strong>
                        </div>
                    </div>

                    <div class="card stat">
                        <div class="bubble pink">!</div>
                        <div>
                            <small>Total Denda Tercatat</small>
                            <strong><?= e(rupiah($fine)) ?></strong>
                        </div>
                    </div>
                </div>

                <div class="card history-card">
                    <p class="table-hint">
                        Geser tabel ke kiri atau kanan untuk melihat semua kolom.
                    </p>

                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Judul Buku</th>
                                    <th>Penulis</th>
                                    <th>Tanggal Pinjam</th>
                                    <th>Jatuh Tempo</th>
                                    <th>Tanggal Kembali</th>
                                    <th>Status</th>
                                    <th>Denda</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php if (!$loans): ?>
                                    <tr>
                                        <td colspan="8" style="text-align:center;padding:28px">
                                            Belum ada riwayat peminjaman.
                                        </td>
                                    </tr>
                                <?php endif; ?>

                                <?php foreach ($loans as $i => $loan): ?>
                                    <?php
                                    $status = loan_status($loan);

                                    $statusClass = $status === 'Dikembalikan'
                                        ? 'info'
                                        : ($status === 'Terlambat' ? 'bad' : 'ok');
                                    ?>

                                    <tr>
                                        <td><?= $i + 1 ?></td>
                                        <td><?= e($loan['judul']) ?></td>
                                        <td><?= e($loan['penulis']) ?></td>
                                        <td><?= e(format_tanggal($loan['tanggal_pinjam'])) ?></td>
                                        <td><?= e(format_tanggal($loan['tanggal_jatuh_tempo'])) ?></td>
                                        <td><?= e(format_tanggal($loan['tanggal_kembali'])) ?></td>
                                        <td>
                                            <span class="status <?= $statusClass ?>">
                                                <?= e($status) ?>
                                            </span>
                                        </td>
                                        <td><?= e(rupiah($loan['denda'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="notice" style="margin-top:18px">
                    <b>Informasi denda:</b>
                    nominal denda yang tampil adalah data yang tercatat pada transaksi.
                    Besaran denda mengikuti ketentuan perpustakaan sekolah.
                </div>
            </section>
        </main>
    </div>
<?php require __DIR__ . '/includes/logout-modal.php'; ?>
</body>

</html>