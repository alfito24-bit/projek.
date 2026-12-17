<?php
require_once __DIR__ . '/includes/auth.php';
require_login();

try {
    require __DIR__ . '/config/database.php';

    $q = trim((string)($_GET['q'] ?? ''));
    $kategoriId = (int)($_GET['kategori'] ?? 0);

    $categories = $pdo->query(
        'SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori'
    )->fetchAll();

    $sql = 'SELECT b.*, k.nama_kategori
            FROM buku b
            JOIN kategori k ON k.id_kategori = b.id_kategori
            WHERE 1=1';

    $params = [];

    if ($q !== '') {
        $sql .= ' AND (
            b.judul LIKE :q1
            OR b.penulis LIKE :q2
            OR b.penerbit LIKE :q3
            OR k.nama_kategori LIKE :q4
        )';

        $like = '%' . $q . '%';

        $params = [
            'q1' => $like,
            'q2' => $like,
            'q3' => $like,
            'q4' => $like
        ];
    }

    if ($kategoriId > 0) {
        $sql .= ' AND b.id_kategori = :kategori';
        $params['kategori'] = $kategoriId;
    }

    $sql .= ' ORDER BY b.judul ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $books = $stmt->fetchAll();
} catch (Throwable $ex) {
    http_response_code(500);
    exit('Tidak dapat memuat katalog. Pastikan database sudah diimpor dan MySQL aktif di Laragon.');
}

$user = current_user();
?>
<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Katalog Buku • Perpustakaan CEFADA</title>
    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        /* Perbaikan khusus halaman katalog */
        .catalog-page {
            min-width: 0;
            max-width: 100%;
        }

        .catalog-page .catalog-filter {
            width: 100%;
            min-width: 0;
        }

        .catalog-page .catalog-filter .input {
            flex: 1 1 240px;
            min-width: 0;
        }

        .catalog-page .catalog-filter .select {
            width: 200px;
            max-width: 100%;
            flex: 0 1 200px;
        }

        .catalog-page .book-grid {
            grid-template-columns: repeat(4, minmax(0, 1fr));
        }

        .catalog-page .book {
            min-width: 0;
        }

        .catalog-page .book-title,
        .catalog-page .book-author {
            overflow-wrap: anywhere;
        }

        .catalog-page .book-meta {
            flex-wrap: wrap;
            justify-content: flex-start;
        }

        .catalog-page .status {
            white-space: nowrap;
        }

        /* Tablet dan HP */
        @media (max-width: 860px) {
            body.catalog-page .app {
                display: block !important;
                width: 100%;
                overflow-x: hidden;
            }

            body.catalog-page .sidebar {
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

            body.catalog-page .brand {
                padding: 4px 4px 16px;
            }

            body.catalog-page .tagline {
                padding: 14px 4px 8px;
            }

            body.catalog-page .nav {
                display: flex !important;
                flex-direction: row !important;
                flex-wrap: nowrap !important;
                gap: 8px;
                overflow-x: auto;
                padding: 4px 0 10px;
                margin-top: 8px;
                -webkit-overflow-scrolling: touch;
            }

            body.catalog-page .nav a {
                flex: 0 0 auto;
                white-space: nowrap;
                padding: 11px 13px;
            }

            body.catalog-page .nav-sep {
                flex: 0 0 1px;
                width: 1px;
                height: auto;
                margin: 4px 2px;
            }

            body.catalog-page .main {
                width: 100% !important;
                min-width: 0;
                margin-left: 0 !important;
            }

            body.catalog-page .topbar {
                position: static;
                display: flex;
                flex-direction: row;
                flex-wrap: wrap;
                gap: 12px;
                width: 100%;
                height: auto;
                padding: 16px;
            }

            body.catalog-page .search {
                flex: 1 1 260px;
                width: auto;
                min-width: 0;
            }

            body.catalog-page .profile {
                flex: 0 0 auto;
            }

            body.catalog-page .page {
                width: 100%;
                min-width: 0;
                padding: 20px 16px;
            }

            body.catalog-page .book-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: 12px;
                padding: 12px;
            }

            body.catalog-page .cover {
                height: 165px;
            }

            body.catalog-page .toolbar {
                padding: 14px;
            }
        }

        /* Tampilan HP */
        @media (max-width: 560px) {
            body.catalog-page .topbar {
                flex-direction: column;
                align-items: stretch;
            }

            body.catalog-page .search {
                width: 100%;
                flex: 1 1 auto;
            }

            body.catalog-page .profile {
                align-self: flex-start;
            }

            body.catalog-page .profile>.avatar {
                display: grid !important;
                flex: 0 0 42px;
            }

            body.catalog-page .profile>div:last-child {
                display: block !important;
            }

            body.catalog-page .page-head h2 {
                font-size: 24px;
            }

            body.catalog-page .catalog-filter {
                display: flex;
                flex-direction: column;
                align-items: stretch;
                gap: 10px;
            }

            body.catalog-page .catalog-filter .input,
            body.catalog-page .catalog-filter .select,
            body.catalog-page .catalog-filter .btn {
                width: 100%;
                max-width: 100%;
                min-width: 0;
                flex: 1 1 auto;
            }

            body.catalog-page .book-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 10px;
                padding: 10px;
            }

            body.catalog-page .cover {
                height: 150px;
                padding: 8px;
            }

            body.catalog-page .book-body {
                padding: 10px;
            }

            body.catalog-page .book-title {
                font-size: 12px;
            }

            body.catalog-page .book-meta {
                align-items: flex-start;
                flex-direction: column;
                gap: 7px;
            }

            body.catalog-page .chip {
                max-width: 100%;
                overflow-wrap: anywhere;
            }

            body.catalog-page .status {
                white-space: normal;
            }

            body.catalog-page .breadcrumb {
                overflow-wrap: anywhere;
            }
        }

        @media (max-width: 360px) {
            body.catalog-page .page {
                padding: 14px 10px;
            }

            body.catalog-page .book-grid {
                gap: 8px;
                padding: 8px;
            }

            body.catalog-page .cover {
                height: 125px;
            }
        }

        /* =====================================
   PERBAIKAN CARD KATALOG BUKU
===================================== */

        body.catalog-page .book-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            align-items: stretch;
            gap: 18px;
            padding: 18px;
        }

        body.catalog-page .book {
            display: flex;
            flex-direction: column;
            width: 100%;
            min-width: 0;
            min-height: 390px;
            height: 100%;
            overflow: hidden;
            border: 1px solid #eee7f6;
            border-radius: 16px;
            background: #fff;
            transition: transform .2s ease, box-shadow .2s ease;
        }

        body.catalog-page .book:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 24px rgba(45, 30, 70, .09);
        }

        body.catalog-page .cover {
            display: flex;
            flex: 0 0 175px;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 175px;
            padding: 12px;
            overflow: hidden;
            background: linear-gradient(145deg, #f5efff, #e9defa);
        }

        body.catalog-page .cover img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        body.catalog-page .book-body {
            display: flex;
            flex: 1;
            flex-direction: column;
            min-width: 0;
            padding: 14px;
        }

        body.catalog-page .book-title {
            display: -webkit-box;
            min-height: 44px;
            max-height: 44px;
            margin: 0 0 7px;
            overflow: hidden;
            color: #302743;
            font-size: 14px;
            font-weight: 700;
            line-height: 1.55;
            overflow-wrap: anywhere;
            word-break: break-word;
            -webkit-box-orient: vertical;
            -webkit-line-clamp: 2;
        }

        body.catalog-page .book-author {
            display: -webkit-box;
            min-height: 36px;
            max-height: 36px;
            margin: 0 0 12px;
            overflow: hidden;
            color: #817895;
            font-size: 12px;
            line-height: 1.5;
            overflow-wrap: anywhere;
            word-break: break-word;
            -webkit-box-orient: vertical;
            -webkit-line-clamp: 2;
        }

        body.catalog-page .book-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
            min-height: 30px;
            margin-top: auto;
        }

        body.catalog-page .book-meta .chip {
            display: inline-block;
            max-width: 100%;
            padding: 5px 9px;
            overflow: hidden;
            border-radius: 20px;
            font-size: 10px;
            line-height: 1.5;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        body.catalog-page .book-meta .status {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 10px;
            line-height: 1.5;
            white-space: nowrap;
        }

        body.catalog-page .book-body>.small {
            margin-top: 12px !important;
            padding-top: 10px;
            border-top: 1px solid #f0ebf6;
            color: #817895;
            font-size: 11px;
            line-height: 1.5;
        }

        /* Tablet */
        @media (max-width: 1100px) {
            body.catalog-page .book-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        /* HP */
        @media (max-width: 560px) {
            body.catalog-page .book-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 11px;
                padding: 11px;
            }

            body.catalog-page .book {
                min-height: 350px;
            }

            body.catalog-page .cover {
                flex-basis: 145px;
                height: 145px;
                padding: 9px;
            }

            body.catalog-page .book-body {
                padding: 11px;
            }

            body.catalog-page .book-title {
                font-size: 12px;
            }

            body.catalog-page .book-author {
                font-size: 11px;
            }

            body.catalog-page .book-meta {
                align-items: flex-start;
                flex-direction: column;
                gap: 7px;
            }
        }

        @media (max-width: 360px) {
            body.catalog-page .book-grid {
                gap: 8px;
                padding: 8px;
            }

            body.catalog-page .book {
                min-height: 330px;
            }

            body.catalog-page .cover {
                flex-basis: 120px;
                height: 120px;
            }

            body.catalog-page .book-body {
                padding: 9px;
            }
        }
    </style>
</head>

<body class="catalog-page">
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
                <?php if ($user['role'] === 'petugas'): ?>
                    <a href="dashboard-petugas.php">
                        <span class="icon">⌂</span>Dashboard
                    </a>
                    <a href="kelola-data.php">
                        <span class="icon">▤</span>Kelola Data
                    </a>
                    <a href="transaksi.php">
                        <span class="icon">↔</span>Transaksi
                    </a>
                    <a href="laporan.php">
                        <span class="icon">▥</span>Laporan
                    </a>
                    <a class="active" href="katalog.php">
                        <span class="icon">▤</span>Katalog Buku
                    </a>
                <?php else: ?>
                    <a href="dashboard-anggota.php">
                        <span class="icon">⌂</span>Beranda
                    </a>
                    <a class="active" href="katalog.php">
                        <span class="icon">▤</span>Katalog Buku
                    </a>
                    <a href="riwayat.php">
                        <span class="icon">◷</span>Riwayat Peminjaman
                    </a>
                    <a href="#">
                        <span class="icon">♙</span>Profil Saya
                    </a>
                    <a href="#">
                        <span class="icon">ⓘ</span>Informasi
                    </a>
                <?php endif; ?>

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
                        value="<?= e($q) ?>"
                        placeholder="Cari buku, penulis, atau kategori..."
                        aria-label="Cari buku">
                    <button class="sicon" type="submit" aria-label="Cari">⌕</button>
                </form>

                <div class="profile">
                    <div class="avatar">
                        <?= $user['role'] === 'petugas' ? '👨‍💼' : '👨‍🎓' ?>
                    </div>
                    <div>
                        <strong><?= e($user['nama']) ?></strong>
                        <span><?= e(ucfirst($user['role'])) ?></span>
                    </div>
                </div>
            </header>

            <section class="page">
                <div class="page-head">
                    <div>
                        <h2>Katalog Buku</h2>
                        <div class="breadcrumb">
                            <a href="<?= $user['role'] === 'petugas' ? 'dashboard-petugas.php' : 'dashboard-anggota.php' ?>">
                                Beranda
                            </a>
                            &nbsp;›&nbsp;
                            <b>Katalog Buku</b>
                        </div>
                    </div>
                </div>

                <div class="card toolbar">
                    <form method="get" action="katalog.php" class="catalog-filter">
                        <input
                            class="input"
                            type="search"
                            name="q"
                            value="<?= e($q) ?>"
                            placeholder="Cari judul, penulis, atau penerbit..."
                            aria-label="Cari judul, penulis, atau penerbit">

                        <select class="select" name="kategori" aria-label="Pilih kategori">
                            <option value="0">Semua kategori</option>

                            <?php foreach ($categories as $category): ?>
                                <option
                                    value="<?= (int)$category['id_kategori'] ?>"
                                    <?= $kategoriId === (int)$category['id_kategori'] ? 'selected' : '' ?>>
                                    <?= e($category['nama_kategori']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <button class="btn primary" type="submit">Cari / Filter</button>
                        <a class="btn light" href="katalog.php">Reset</a>
                    </form>
                </div>

                <div class="card" style="margin-top:14px">
                    <div class="book-grid">
                        <?php if (!$books): ?>
                            <p style="grid-column:1/-1;padding:10px">
                                Belum ada buku yang cocok dengan pencarianmu.
                            </p>
                        <?php endif; ?>

                        <?php foreach ($books as $book): ?>
                            <?php $available = (int)$book['stok_tersedia'] > 0; ?>

                            <article class="book">
                                <div class="cover">
                                    <img
                                        src="<?= e($book['cover'] ?: 'assets/img/logo.png') ?>"
                                        alt="Cover <?= e($book['judul']) ?>"
                                        loading="lazy"
                                        onerror="this.onerror=null;this.src='assets/img/logo.png'">
                                </div>

                                <div class="book-body">
                                    <div class="book-title">
                                        <?= e($book['judul']) ?>
                                    </div>

                                    <div class="book-author">
                                        <?= e($book['penulis']) ?>
                                    </div>

                                    <div class="book-meta">
                                        <span class="chip">
                                            <?= e($book['nama_kategori']) ?>
                                        </span>

                                        <span class="status <?= $available ? 'ok' : 'warn' ?>">
                                            <?= $available ? 'Tersedia' : 'Stok habis' ?>
                                        </span>
                                    </div>

                                    <div class="small muted" style="margin-top:8px">
                                        Stok tersedia: <?= (int)$book['stok_tersedia'] ?>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        </main>
    </div>
<?php require __DIR__ . '/includes/logout-modal.php'; ?>
</body>

</html>