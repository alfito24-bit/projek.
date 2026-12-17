<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/includes/auth.php';
require_role('petugas');
$user = current_user();
try {
    require __DIR__ . '/config/database.php';
    $totalBuku = (int)$pdo->query('SELECT COALESCE(SUM(stok_total),0) FROM buku')->fetchColumn();
    $totalAnggota = (int)$pdo->query('SELECT COUNT(*) FROM anggota')->fetchColumn();
    $totalPinjam = (int)$pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status='dipinjam' AND tanggal_kembali IS NULL")->fetchColumn();
    $totalTerlambat = (int)$pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status='dipinjam' AND tanggal_kembali IS NULL AND tanggal_jatuh_tempo < CURDATE()")->fetchColumn();
    $recent = $pdo->query("SELECT p.tanggal_pinjam, p.tanggal_jatuh_tempo, p.tanggal_kembali, p.status, a.nisn, u.nama AS nama_anggota, b.judul FROM peminjaman p JOIN anggota a ON a.id_anggota=p.id_anggota JOIN users u ON u.id_user=a.id_user JOIN buku b ON b.id_buku=p.id_buku ORDER BY p.created_at DESC LIMIT 5")->fetchAll();
} catch (Throwable $ex) {
    http_response_code(500);
    exit('Database belum siap. Impor database.sql dan pastikan MySQL aktif di Laragon.');
}
?>
<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Dashboard Petugas</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>
    <div class="app">
        <aside class="sidebar">
            <div class="brand"><img src="assets/img/logo.png?<?= time() ?>" alt="Logo">
                <div>
                    <h1>PERPUSTAKAAN<br>CEFADA</h1>
                    <p>Sistem Manajemen Perpustakaan</p>
                </div>
            </div>
            <div class="tagline">“Cerdas Berliterasi,<br><span>Unggul Berprestasi”</span></div>
            <nav class="nav"><a class="active" href="dashboard-petugas.php"><span class="icon">⌂</span>Dashboard</a><a href="kelola-data.php"><span class="icon">▤</span>Kelola Data</a><a href="transaksi.php"><span class="icon">↔</span>Transaksi</a><a href="laporan.php"><span class="icon">▥</span>Laporan</a><a href="katalog.php"><span class="icon">▤</span>Katalog Buku</a>
                <div class="nav-sep"></div><a href="#" class="logout-trigger">
                    <span class="icon">⇥</span>Keluar
                </a>
            </nav>
        </aside>
        <main class="main">
            <header class="topbar">
                <form class="search" method="get" action="katalog.php"><input name="q" placeholder="Cari buku, anggota, atau transaksi..."><button class="sicon" type="submit" aria-label="Cari">⌕</button></form>
                <div class="profile">
                    <div class="avatar">👨‍💼</div>
                    <div><strong><?= e($user['nama']) ?></strong><span>Petugas</span></div>
                </div>
            </header>
            <section class="page">
                <div class="hero card">
                    <div>
                        <h2>Selamat datang, <?= e($user['nama']) ?>! 👋</h2>
                        <p>Kelola perpustakaan dengan lebih mudah dan terstruktur.</p>
                        <div class="quote">“Cerdas Berliterasi, Unggul Berprestasi”</div>
                    </div>
                    <div class="hero-illus"></div>
                </div>
                <div class="grid-4" style="margin-top:18px">
                    <div class="card stat">
                        <div class="bubble purple">📚</div>
                        <div><small>Total Eksemplar Buku</small><strong><?= $totalBuku ?></strong></div>
                    </div>
                    <div class="card stat">
                        <div class="bubble teal">👥</div>
                        <div><small>Total Anggota</small><strong><?= $totalAnggota ?></strong></div>
                    </div>
                    <div class="card stat">
                        <div class="bubble orange">↗</div>
                        <div><small>Sedang Dipinjam</small><strong><?= $totalPinjam ?></strong></div>
                    </div>
                    <div class="card stat">
                        <div class="bubble pink">!</div>
                        <div><small>Terlambat</small><strong><?= $totalTerlambat ?></strong></div>
                    </div>
                </div>
                <div class="section-title">Peminjaman Terbaru</div>
                <div class="card table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Nama Anggota</th>
                                <th>NISN</th>
                                <th>Judul Buku</th>
                                <th>Tanggal Pinjam</th>
                                <th>Jatuh Tempo</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody><?php if (!$recent): ?><tr>
                                    <td colspan="6" style="text-align:center;padding:26px">Belum ada transaksi peminjaman.</td>
                                </tr><?php endif; ?><?php foreach ($recent as $r): $status = loan_status($r);
                                                        $cls = $status === 'Dikembalikan' ? 'info' : ($status === 'Terlambat' ? 'bad' : 'ok'); ?><tr>
                                    <td><?= e($r['nama_anggota']) ?></td>
                                    <td><?= e($r['nisn']) ?></td>
                                    <td><?= e($r['judul']) ?></td>
                                    <td><?= e(format_tanggal($r['tanggal_pinjam'])) ?></td>
                                    <td><?= e(format_tanggal($r['tanggal_jatuh_tempo'])) ?></td>
                                    <td><span class="status <?= $cls ?>"><?= e($status) ?></span></td>
                                </tr><?php endforeach; ?></tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>
    <?php require __DIR__ . '/includes/logout-modal.php'; ?>
</body>

</html>