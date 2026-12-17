<?php
require_once __DIR__ . '/includes/auth.php';
require_role('anggota');
require_once __DIR__ . '/config/database.php';

$user = current_user();

$idUser = (int) ($user['id_user'] ?? 0);
$idAnggota = (int) ($user['id_anggota'] ?? 0);
$namaUser = $user['nama'] ?? 'Anggota';
$cari = trim($_GET['q'] ?? '');

$activeLoans = 0;
$dueSoon = 0;
$overdueLoans = 0;
$fineTotal = 0;
$totalBuku = 0;
$totalTersedia = 0;

$books = [];
$pinjamanAktif = [];
$anggota = null;
$dbError = false;

$hariIni = date('Y-m-d');

/* Format tanggal lokal tanpa deklarasi fungsi global baru. */
$formatTanggal = static function ($tanggal) {
    if (!$tanggal) {
        return '-';
    }

    $bulan = [
        1 => 'Jan',
        'Feb',
        'Mar',
        'Apr',
        'Mei',
        'Jun',
        'Jul',
        'Agu',
        'Sep',
        'Okt',
        'Nov',
        'Des'
    ];

    $waktu = strtotime($tanggal);

    return date('d', $waktu) . ' ' .
        $bulan[(int) date('n', $waktu)] . ' ' .
        date('Y', $waktu);
};

try {
    /*
     * Ambil data anggota berdasarkan akun login.
     * Jika helper login sudah menyimpan id_anggota,
     * nilainya tetap bisa dipakai sebagai cadangan.
     */
    if ($idUser > 0) {
        $stmt = $pdo->prepare(
            "SELECT a.*, u.nama, u.username
             FROM anggota a
             INNER JOIN users u ON u.id_user = a.id_user
             WHERE a.id_user = ?
             LIMIT 1"
        );

        $stmt->execute([$idUser]);
        $anggota = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($anggota) {
            $idAnggota = (int) $anggota['id_anggota'];
            $namaUser = $anggota['nama'];
        }
    }

    // Statistik khusus anggota yang sedang login.
    if ($idAnggota > 0) {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM peminjaman
             WHERE id_anggota = ?
               AND status = 'dipinjam'
               AND tanggal_kembali IS NULL"
        );

        $stmt->execute([$idAnggota]);
        $activeLoans = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM peminjaman
             WHERE id_anggota = ?
               AND status = 'dipinjam'
               AND tanggal_kembali IS NULL
               AND tanggal_jatuh_tempo BETWEEN CURDATE()
                   AND DATE_ADD(CURDATE(), INTERVAL 3 DAY)"
        );

        $stmt->execute([$idAnggota]);
        $dueSoon = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM peminjaman
             WHERE id_anggota = ?
               AND status = 'dipinjam'
               AND tanggal_kembali IS NULL
               AND tanggal_jatuh_tempo < CURDATE()"
        );

        $stmt->execute([$idAnggota]);
        $overdueLoans = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare(
            "SELECT COALESCE(SUM(denda), 0)
             FROM peminjaman
             WHERE id_anggota = ?"
        );

        $stmt->execute([$idAnggota]);
        $fineTotal = (float) $stmt->fetchColumn();

        // Daftar pinjaman aktif milik anggota.
        $stmt = $pdo->prepare(
            "SELECT p.*, b.judul, b.kode_buku
             FROM peminjaman p
             INNER JOIN buku b ON b.id_buku = p.id_buku
             WHERE p.id_anggota = ?
               AND p.status = 'dipinjam'
               AND p.tanggal_kembali IS NULL
             ORDER BY p.tanggal_jatuh_tempo ASC
             LIMIT 5"
        );

        $stmt->execute([$idAnggota]);
        $pinjamanAktif = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Statistik koleksi seluruh perpustakaan.
    $totalBuku = (int) $pdo->query(
        "SELECT COUNT(*) FROM buku"
    )->fetchColumn();

    $totalTersedia = (int) $pdo->query(
        "SELECT COALESCE(SUM(stok_tersedia), 0) FROM buku"
    )->fetchColumn();

    // Pencarian katalog buku.
    $sqlBuku = "
        SELECT b.*, k.nama_kategori
        FROM buku b
        LEFT JOIN kategori k
            ON k.id_kategori = b.id_kategori
    ";

    $params = [];

    if ($cari !== '') {
        $sqlBuku .= "
            WHERE b.judul LIKE ?
               OR b.penulis LIKE ?
               OR b.kode_buku LIKE ?
               OR k.nama_kategori LIKE ?
        ";

        $kata = '%' . $cari . '%';
        $params = [$kata, $kata, $kata, $kata];
    }

    $sqlBuku .= " ORDER BY b.judul ASC LIMIT 8";

    $stmt = $pdo->prepare($sqlBuku);
    $stmt->execute($params);
    $books = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $ex) {
    $dbError = true;

    // Jangan tampilkan detail error database ke halaman anggota.
    error_log('Dashboard anggota: ' . $ex->getMessage());
}
?>

<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#7543c5">

    <title>Dashboard Anggota | Perpustakaan CEFADA</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        /* =====================================
           DASHBOARD ANGGOTA CEFADA
        ===================================== */

        .member-dashboard {
            min-width: 0;
            width: 100%;
        }

        .member-dashboard * {
            box-sizing: border-box;
        }

        .member-dashboard a {
            -webkit-tap-highlight-color: transparent;
        }

        .member-dashboard .member-hero {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 24px;
            overflow: hidden;
            padding: 32px;
            border-radius: 22px;
            background: linear-gradient(120deg, #4d2b75, #8956d8);
            color: #fff;
            box-shadow: 0 12px 28px rgba(75, 42, 117, .14);
        }

        .member-dashboard .member-hero::after {
            content: "";
            position: absolute;
            width: 210px;
            height: 210px;
            top: -105px;
            right: 100px;
            border: 28px solid rgba(255, 255, 255, .07);
            border-radius: 50%;
            pointer-events: none;
        }

        .member-dashboard .member-hero-content {
            position: relative;
            z-index: 1;
            min-width: 0;
        }

        .member-dashboard .member-eyebrow {
            margin-bottom: 12px;
            color: #e7d9ff;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1.2px;
            text-transform: uppercase;
        }

        .member-dashboard .member-hero h2 {
            margin: 0 0 12px;
            color: #fff;
            font-size: clamp(23px, 3vw, 32px);
            line-height: 1.3;
        }

        .member-dashboard .member-hero p {
            max-width: 540px;
            margin: 0;
            color: #f1eaff;
            font-size: 14px;
            line-height: 1.8;
        }

        .member-dashboard .member-tagline {
            display: inline-flex;
            margin-top: 20px;
            padding: 9px 13px;
            border: 1px solid rgba(255, 255, 255, .24);
            border-radius: 30px;
            background: rgba(255, 255, 255, .10);
            color: #fff;
            font-size: 12px;
        }

        .member-dashboard .member-hero-art {
            position: relative;
            z-index: 1;
            display: grid;
            place-items: center;
            flex-shrink: 0;
            width: 115px;
            height: 115px;
            border: 1px solid rgba(255, 255, 255, .2);
            border-radius: 28px;
            background: rgba(255, 255, 255, .12);
            font-size: 57px;
        }

        /* Statistik */

        .member-dashboard .member-stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin: 22px 0 30px;
        }

        .member-dashboard .member-stat {
            min-width: 0;
            padding: 20px;
            border: 1px solid #eee7f6;
            border-radius: 17px;
            background: #fff;
            box-shadow: 0 5px 17px rgba(45, 30, 70, .035);
        }

        .member-dashboard .member-stat-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        .member-dashboard .member-stat-label {
            color: #817895;
            font-size: 12px;
            line-height: 1.5;
        }

        .member-dashboard .member-stat-icon {
            display: grid;
            place-items: center;
            flex-shrink: 0;
            width: 43px;
            height: 43px;
            border-radius: 14px;
            background: #f0e8ff;
            font-size: 21px;
        }

        .member-dashboard .stat-purple .member-stat-icon {
            background: #f0e8ff;
        }

        .member-dashboard .stat-teal .member-stat-icon {
            background: #e1f5f0;
        }

        .member-dashboard .stat-orange .member-stat-icon {
            background: #fff0dc;
        }

        .member-dashboard .stat-red .member-stat-icon {
            background: #ffebeb;
        }

        .member-dashboard .member-stat strong {
            display: block;
            margin-top: 13px;
            color: #302743;
            font-size: clamp(22px, 2vw, 29px);
            overflow-wrap: anywhere;
        }

        .member-dashboard .member-stat-desc {
            display: block;
            margin-top: 6px;
            color: #9a91a7;
            font-size: 11px;
            line-height: 1.5;
        }

        /* Judul bagian */

        .member-dashboard .member-section {
            margin-top: 30px;
            scroll-margin-top: 20px;
        }

        .member-dashboard .member-section-head {
            display: flex;
            justify-content: space-between;
            align-items: end;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 16px;
        }

        .member-dashboard .member-section-head h3 {
            margin: 0 0 6px;
            color: #302743;
            font-size: 20px;
        }

        .member-dashboard .member-section-head p {
            margin: 0;
            color: #817895;
            font-size: 13px;
            line-height: 1.7;
        }

        .member-dashboard .member-text-link {
            color: #7543c5;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
        }

        .member-dashboard .member-text-link:hover {
            text-decoration: underline;
        }

        /* Form pencarian */

        .member-dashboard .member-search {
            display: flex;
            align-items: center;
            gap: 9px;
            width: 100%;
            max-width: 440px;
        }

        .member-dashboard .member-search input {
            min-width: 0;
            width: 100%;
            min-height: 43px;
            padding: 10px 13px;
            border: 1px solid #e5def2;
            border-radius: 11px;
            background: #fff;
            outline: none;
        }

        .member-dashboard .member-search input:focus {
            border-color: #8956d8;
            box-shadow: 0 0 0 3px rgba(117, 67, 197, .10);
        }

        .member-dashboard .member-search button {
            min-height: 43px;
            flex-shrink: 0;
        }

        /* Kartu katalog */

        .member-dashboard .member-book-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }

        .member-dashboard .member-book {
            display: flex;
            flex-direction: column;
            min-width: 0;
            padding: 13px;
            border: 1px solid #eee7f6;
            border-radius: 17px;
            background: #fff;
            transition: border-color .2s, box-shadow .2s, transform .2s;
        }

        .member-dashboard .member-book:hover {
            transform: translateY(-3px);
            border-color: #d9c6f8;
            box-shadow: 0 10px 24px rgba(52, 30, 82, .07);
        }

        .member-dashboard .member-book-cover {
            display: grid;
            place-items: center;
            height: 155px;
            overflow: hidden;
            border-radius: 12px;
            background: linear-gradient(145deg, #f4eeff, #e7dcf9);
        }

        .member-dashboard .member-book-cover img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .member-dashboard .member-cover-placeholder {
            font-size: 48px;
        }

        .member-dashboard .member-book-body {
            display: flex;
            flex: 1;
            flex-direction: column;
            min-width: 0;
            padding: 12px 2px 2px;
        }

        .member-dashboard .member-chip {
            display: inline-flex;
            align-self: flex-start;
            max-width: 100%;
            padding: 5px 9px;
            overflow: hidden;
            border-radius: 20px;
            background: #f1eaff;
            color: #6940a4;
            font-size: 10px;
            font-weight: 700;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .member-dashboard .member-book h4 {
            display: -webkit-box;
            overflow: hidden;
            margin: 10px 0 6px;
            color: #302743;
            font-size: 14px;
            line-height: 1.55;
            overflow-wrap: anywhere;
            -webkit-box-orient: vertical;
            -webkit-line-clamp: 2;
        }

        .member-dashboard .member-book-author {
            display: -webkit-box;
            overflow: hidden;
            margin: 0;
            color: #817895;
            font-size: 12px;
            line-height: 1.6;
            overflow-wrap: anywhere;
            -webkit-box-orient: vertical;
            -webkit-line-clamp: 2;
        }

        .member-dashboard .member-book-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 7px;
            flex-wrap: wrap;
            margin-top: auto;
            padding-top: 13px;
        }

        .member-dashboard .member-stock {
            font-size: 11px;
            font-weight: 700;
        }

        .member-dashboard .member-stock.available {
            color: #277245;
        }

        .member-dashboard .member-stock.empty {
            color: #b44339;
        }

        .member-dashboard .member-stock-count {
            color: #817895;
            font-size: 11px;
        }

        /* Panel dan tabel */

        .member-dashboard .member-panel {
            width: 100%;
            min-width: 0;
            overflow: hidden;
            border: 1px solid #eee7f6;
            border-radius: 17px;
            background: #fff;
        }

        .member-dashboard .member-table-wrap {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        .member-dashboard .member-table {
            width: 100%;
            min-width: 620px;
            border-collapse: collapse;
        }

        .member-dashboard .member-table th,
        .member-dashboard .member-table td {
            padding: 14px 16px;
            border-bottom: 1px solid #f0ebf6;
            text-align: left;
            vertical-align: middle;
            font-size: 12px;
        }

        .member-dashboard .member-table th {
            background: #faf8fd;
            color: #786c8b;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .member-dashboard .member-table td {
            color: #40364f;
            line-height: 1.6;
        }

        .member-dashboard .member-table tr:last-child td {
            border-bottom: 0;
        }

        .member-dashboard .member-table small {
            color: #92879f;
        }

        .member-dashboard .member-status {
            display: inline-flex;
            align-items: center;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
        }

        .member-dashboard .member-status.status-active {
            background: #f0e8ff;
            color: #6940a4;
        }

        .member-dashboard .member-status.status-returned {
            background: #e6f6ec;
            color: #267044;
        }

        .member-dashboard .member-status.status-late {
            background: #fff0d9;
            color: #9b5818;
        }

        .member-dashboard .member-empty {
            padding: 30px 15px !important;
            color: #817895 !important;
            text-align: center !important;
            line-height: 1.8 !important;
        }

        /* Profil dan informasi */

        .member-dashboard .member-profile {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 20px;
            border: 1px solid #eee7f6;
            border-radius: 17px;
            background: #fff;
        }

        .member-dashboard .member-avatar {
            display: grid;
            place-items: center;
            flex-shrink: 0;
            width: 54px;
            height: 54px;
            border-radius: 17px;
            background: #f0e8ff;
            font-size: 27px;
        }

        .member-dashboard .member-profile-name {
            color: #302743;
            font-size: 15px;
            font-weight: 700;
        }

        .member-dashboard .member-profile-detail {
            margin-top: 6px;
            color: #817895;
            font-size: 12px;
            line-height: 1.8;
            overflow-wrap: anywhere;
        }

        .member-dashboard .member-info {
            padding: 17px 19px;
            border: 1px solid #e6dcfa;
            border-radius: 14px;
            background: #f7f3ff;
            color: #594477;
            font-size: 13px;
            line-height: 1.8;
        }

        .member-dashboard .member-alert {
            padding: 16px;
            margin-bottom: 18px;
            border: 1px solid #f1d4ce;
            border-radius: 12px;
            background: #fff4f2;
            color: #9c362b;
            font-size: 13px;
            line-height: 1.7;
        }

        .member-dashboard .member-footer {
            padding: 26px 0 12px;
            color: #9288a2;
            text-align: center;
            font-size: 11px;
            line-height: 1.8;
        }

        /* =====================================
           TABLET
        ===================================== */

        @media (max-width: 1150px) {
            .member-dashboard .member-stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .member-dashboard .member-book-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        /* =====================================
           HP
        ===================================== */

        @media (max-width: 768px) {
            .app {
                display: block !important;
                min-height: 100vh;
            }

            .sidebar {
                position: relative !important;
                top: auto !important;
                left: auto !important;
                width: 100% !important;
                height: auto !important;
                min-height: 0 !important;
                padding: 14px 14px 10px !important;
                overflow: visible !important;
                z-index: 20;
            }

            .sidebar .brand {
                margin-bottom: 10px;
            }

            .sidebar .brand img {
                width: 43px;
                height: 43px;
                object-fit: contain;
            }

            .sidebar .brand h1 {
                font-size: 14px;
                line-height: 1.4;
            }

            .sidebar .brand p {
                font-size: 10px;
            }

            .sidebar .tagline {
                display: none !important;
            }

            .sidebar .nav {
                display: flex !important;
                flex-direction: row !important;
                flex-wrap: nowrap !important;
                gap: 7px;
                margin-top: 10px;
                padding: 3px 0 7px;
                overflow-x: auto;
                overflow-y: hidden;
                scrollbar-width: thin;
                -webkit-overflow-scrolling: touch;
            }

            .sidebar .nav a {
                display: inline-flex !important;
                flex: 0 0 auto;
                align-items: center;
                gap: 6px;
                padding: 10px 12px !important;
                border-radius: 10px;
                font-size: 12px;
                white-space: nowrap;
            }

            .sidebar .nav .nav-sep {
                display: none !important;
            }

            .main {
                width: 100% !important;
                min-width: 0 !important;
                margin: 0 !important;
            }

            .topbar {
                position: relative !important;
                display: flex;
                align-items: center;
                flex-wrap: wrap;
                gap: 12px;
                padding: 14px 16px !important;
            }

            .topbar .search {
                flex: 1 1 100%;
                width: 100%;
                max-width: none;
                min-width: 0;
            }

            .topbar .profile {
                margin-left: auto;
            }

            .page {
                width: 100%;
                min-width: 0;
                padding: 16px !important;
            }

            .member-dashboard .member-hero {
                position: relative;
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 24px;
                overflow: hidden;
                min-height: 220px;
                padding: 34px;
                border-radius: 22px;
                background: linear-gradient(120deg, #432263, #7543c5 65%, #9870dc);
                color: #fff;
                box-shadow: 0 12px 28px rgba(75, 42, 117, .16);
            }

            .member-dashboard .member-hero-art {
                position: relative;
                z-index: 1;
                display: grid;
                place-items: center;
                flex-shrink: 0;
                width: 120px;
                height: 120px;
                border: 1px solid rgba(255, 255, 255, .25);
                border-radius: 28px;
                background: rgba(255, 255, 255, .13);
                font-size: 58px;
            }

            .member-dashboard .member-hero-art {
                width: 63px;
                height: 63px;
                border-radius: 17px;
                font-size: 33px;
            }

            .member-dashboard .member-hero h2 {
                font-size: 23px;
            }

            .member-dashboard .member-hero p {
                font-size: 13px;
            }

            .member-dashboard .member-tagline {
                margin-top: 15px;
                font-size: 10px;
            }

            .member-dashboard .member-stats {
                gap: 11px;
                margin: 16px 0 26px;
            }

            .member-dashboard .member-stat {
                padding: 15px;
                border-radius: 14px;
            }

            .member-dashboard .member-stat-icon {
                width: 35px;
                height: 35px;
                border-radius: 11px;
                font-size: 17px;
            }

            .member-dashboard .member-stat strong {
                font-size: 23px;
            }

            .member-dashboard .member-book-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 11px;
            }

            .member-dashboard .member-book {
                padding: 10px;
                border-radius: 14px;
            }

            .member-dashboard .member-book-cover {
                height: 135px;
            }

            .member-dashboard .member-book h4 {
                font-size: 13px;
            }

            .member-dashboard .member-section {
                margin-top: 25px;
            }

            .member-dashboard .member-section-head {
                align-items: stretch;
                flex-direction: column;
                gap: 12px;
            }

            .member-dashboard .member-section-head h3 {
                font-size: 18px;
            }

            .member-dashboard .member-search {
                max-width: none;
            }

            .member-dashboard .member-profile {
                padding: 15px;
            }

            .member-dashboard .member-table th,
            .member-dashboard .member-table td {
                padding: 12px;
            }
        }

        @media (max-width: 380px) {
            .member-dashboard .member-hero-art {
                display: none;
            }

            .member-dashboard .member-stats {
                gap: 9px;
            }

            .member-dashboard .member-stat {
                padding: 12px;
            }

            .member-dashboard .member-stat strong {
                font-size: 21px;
            }

            .member-dashboard .member-book-cover {
                height: 120px;
            }

            .sidebar .brand p {
                max-width: 180px;
            }
        }

        .member-dashboard .member-stat {
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .member-dashboard .member-stat:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 25px rgba(45, 30, 70, .09);
        }

        .member-dashboard .member-stat-icon {
            transition: transform .2s ease;
        }

        .member-dashboard .member-stat:hover .member-stat-icon {
            transform: scale(1.08);
        }

        /* =====================================
   PERBAIKAN CARD KATALOG BUKU
===================================== */

        .member-dashboard .member-book-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 18px;
            align-items: stretch;
        }

        .member-dashboard .member-book {
            display: flex;
            flex-direction: column;
            min-width: 0;
            min-height: 370px;
            height: 100%;
            padding: 13px;
            overflow: hidden;
            border: 1px solid #eee7f6;
            border-radius: 17px;
            background: #fff;
        }

        .member-dashboard .member-book-cover {
            flex: 0 0 155px;
            width: 100%;
            height: 155px;
            overflow: hidden;
            border-radius: 12px;
            background: #f1eaff;
        }

        .member-dashboard .member-book-cover img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .member-dashboard .member-book-body {
            display: flex;
            flex-direction: column;
            flex: 1;
            min-width: 0;
            padding: 13px 2px 2px;
        }

        .member-dashboard .member-chip {
            display: inline-block;
            align-self: flex-start;
            max-width: 100%;
            margin-bottom: 8px;
            padding: 5px 10px;
            overflow: hidden;
            border-radius: 20px;
            background: #f1eaff;
            color: #6940a4;
            font-size: 10px;
            line-height: 1.4;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .member-dashboard .member-book h4 {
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

        .member-dashboard .member-book-author {
            display: -webkit-box;
            min-height: 36px;
            max-height: 36px;
            margin: 0;
            overflow: hidden;
            color: #817895;
            font-size: 12px;
            line-height: 1.5;
            overflow-wrap: anywhere;
            word-break: break-word;
            -webkit-box-orient: vertical;
            -webkit-line-clamp: 2;
        }

        .member-dashboard .member-book-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 6px;
            min-height: 35px;
            margin-top: auto;
            padding-top: 12px;
            border-top: 1px solid #f1edf5;
        }

        .member-dashboard .member-stock,
        .member-dashboard .member-stock-count {
            font-size: 11px;
            line-height: 1.5;
        }

        /* Tablet */
        @media (max-width: 1150px) {
            .member-dashboard .member-book-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        /* HP */
        @media (max-width: 768px) {
            .member-dashboard .member-book-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 12px;
            }

            .member-dashboard .member-book {
                min-height: 350px;
                padding: 10px;
            }

            .member-dashboard .member-book-cover {
                flex-basis: 135px;
                height: 135px;
            }

            .member-dashboard .member-book h4 {
                font-size: 13px;
            }
        }

        @media (max-width: 380px) {
            .member-dashboard .member-book {
                min-height: 330px;
            }

            .member-dashboard .member-book-cover {
                flex-basis: 120px;
                height: 120px;
            }

            .member-dashboard .member-stock,
            .member-dashboard .member-stock-count {
                font-size: 10px;
            }
        }
    </style>
</head>

<body>
    <div class="app">

        <!-- SIDEBAR -->
        <aside class="sidebar">
            <div class="brand">
                <img src="assets/img/logo.png?<?= time() ?>" alt="Logo Perpustakaan CEFADA">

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
                <a class="active" href="dashboard-anggota.php">
                    <span class="icon">⌂</span>Beranda
                </a>

                <a href="katalog.php">
                    <span class="icon">▤</span>Katalog Buku
                </a>

                <a href="riwayat.php">
                    <span class="icon">◷</span>Riwayat Peminjaman
                </a>

                <a href="#profil">
                    <span class="icon">♙</span>Profil Saya
                </a>

                <a href="#informasi">
                    <span class="icon">ⓘ</span>Informasi
                </a>

                <div class="nav-sep"></div>

                <a href="#" class="logout-trigger">
                    <span class="icon">⇥</span>Keluar
                </a>
            </nav>
        </aside>

        <main class="main">

            <!-- HEADER -->
            <header class="topbar">
                <form class="search" method="get" action="katalog.php">
                    <input
                        name="q"
                        placeholder="Cari buku, penulis, atau kategori..."
                        value="<?= e($cari) ?>"
                        aria-label="Cari buku">

                    <button class="sicon" type="submit" aria-label="Cari">
                        ⌕
                    </button>
                </form>

                <div class="profile">
                    <div class="avatar">👨‍🎓</div>

                    <div>
                        <strong><?= e($namaUser) ?></strong>
                        <span>Anggota</span>
                    </div>
                </div>
            </header>

            <section class="page member-dashboard">

                <?php if ($dbError): ?>
                    <div class="member-alert">
                        <strong>Data belum bisa dimuat.</strong><br>
                        Periksa koneksi MySQL di Laragon dan konfigurasi database,
                        lalu muat ulang halaman.
                    </div>
                <?php endif; ?>

                <?php if (!$dbError && !$anggota): ?>
                    <div class="member-alert">
                        <strong>Data anggota belum ditemukan.</strong><br>
                        Akun login ini belum terhubung dengan data anggota.
                        Silakan hubungi petugas perpustakaan untuk memeriksanya.
                    </div>
                <?php endif; ?>

                <!-- HERO -->
                <section class="member-hero">
                    <div class="member-hero-content">


                        <h2>Halo, <?= e($namaUser) ?>! 👋</h2>

                        <p>
                            Selamat datang di Perpustakaan CEFADA.
                            Temukan bacaan baru, pantau peminjamanmu,
                            dan jangan lupa mengembalikan buku tepat waktu.
                        </p>

                        <div class="member-tagline">
                            Cerdas Berliterasi, Unggul Berprestasi
                        </div>
                    </div>

                </section>

                <!-- STATISTIK -->
                <div class="member-stats">
                    <article class="member-stat stat-purple">
                        <div class="member-stat-top">
                            <span class="member-stat-label">Buku Dipinjam</span>
                            <div class="member-stat-icon">📖</div>
                        </div>

                        <strong><?= number_format($activeLoans, 0, ',', '.') ?></strong>

                        <span class="member-stat-desc">
                            Belum dikembalikan
                        </span>
                    </article>

                    <article class="member-stat stat-teal">
                        <div class="member-stat-top">
                            <span class="member-stat-label">Jatuh Tempo 3 Hari</span>
                            <div class="member-stat-icon">⏰</div>
                        </div>

                        <strong><?= number_format($dueSoon, 0, ',', '.') ?></strong>

                        <span class="member-stat-desc">
                            Segera dikembalikan
                        </span>
                    </article>

                    <article class="member-stat stat-red">
                        <div class="member-stat-top">
                            <span class="member-stat-label">Terlambat</span>
                            <div class="member-stat-icon">!</div>
                        </div>

                        <strong><?= number_format($overdueLoans, 0, ',', '.') ?></strong>

                        <span class="member-stat-desc">
                            Lewat tanggal jatuh tempo
                        </span>
                    </article>

                    <article class="member-stat stat-orange">
                        <div class="member-stat-top">
                            <span class="member-stat-label">Denda Tercatat</span>
                            <div class="member-stat-icon">Rp</div>
                        </div>

                        <strong style="font-size:clamp(18px, 2vw, 25px)">
                            Rp <?= number_format($fineTotal, 0, ',', '.') ?>
                        </strong>

                        <span class="member-stat-desc">
                            Total denda dalam riwayat
                        </span>
                    </article>
                </div>

                <!-- KATALOG BUKU -->
                <section class="member-section" id="katalog">
                    <div class="member-section-head">
                        <div>
                            <h3>Jelajahi Koleksi Buku</h3>

                            <p>

                                Terdapat <?= number_format($totalBuku, 0, ',', '.') ?>
                                koleksi buku dengan
                                <?= number_format($totalTersedia, 0, ',', '.') ?>
                                eksemplar yang tersedia untuk dipinjam.

                            </p>
                        </div>

                        <a class="member-text-link" href="katalog.php">
                            Lihat Semua Katalog →
                        </a>
                    </div>

                    <form class="member-search" method="get"
                        action="dashboard-anggota.php">
                        <input
                            type="search"
                            name="q"
                            value="<?= e($cari) ?>"
                            placeholder="Cari judul, penulis, atau kategori..."
                            aria-label="Cari koleksi buku">

                        <button class="btn primary" type="submit">
                            Cari
                        </button>
                    </form>

                    <div style="height:15px"></div>

                    <?php if (!$books): ?>
                        <div class="member-panel">
                            <div class="member-empty">
                                <div style="font-size:38px;margin-bottom:8px">📚</div>

                                <strong>
                                    <?= $cari !== ''
                                        ? 'Buku tidak ditemukan'
                                        : 'Belum ada koleksi buku' ?>
                                </strong>

                                <p>
                                    <?= $cari !== ''
                                        ? 'Coba gunakan kata pencarian yang berbeda.'
                                        : 'Koleksi buku akan tampil setelah data tersedia.' ?>
                                </p>

                                <?php if ($cari !== ''): ?>
                                    <a class="member-text-link"
                                        href="dashboard-anggota.php">
                                        Hapus pencarian
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php else: ?>

                        <div class="member-book-grid">
                            <?php foreach ($books as $book): ?>
                                <?php
                                $available = (int) $book['stok_tersedia'] > 0;
                                $cover = trim((string) ($book['cover'] ?? ''));
                                ?>

                                <article class="member-book">
                                    <div class="member-book-cover">
                                        <?php if ($cover !== ''): ?>
                                            <img
                                                src="<?= e($cover) ?>"
                                                alt="Cover <?= e($book['judul']) ?>"
                                                loading="lazy"
                                                onerror="this.onerror=null;this.style.display='none';this.nextElementSibling.style.display='block';">

                                            <span class="member-cover-placeholder"
                                                style="display:none">
                                                📚
                                            </span>
                                        <?php else: ?>
                                            <span class="member-cover-placeholder">
                                                📚
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="member-book-body">
                                        <span class="member-chip">
                                            <?= e($book['nama_kategori'] ?? 'Umum') ?>
                                        </span>

                                        <h4><?= e($book['judul']) ?></h4>

                                        <p class="member-book-author">
                                            <?= e($book['penulis']) ?>
                                        </p>

                                        <div class="member-book-footer">
                                            <?php if ($available): ?>
                                                <span class="member-stock available">
                                                    ● Tersedia
                                                </span>
                                            <?php else: ?>
                                                <span class="member-stock empty">
                                                    ● Stok habis
                                                </span>
                                            <?php endif; ?>

                                            <span class="member-stock-count">
                                                <?= (int) $book['stok_tersedia'] ?> stok
                                            </span>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>

                        <div style="margin-top:15px;color:#817895;font-size:12px">
                            Menampilkan maksimal 8 buku.
                            <?php if ($cari !== ''): ?>
                                <a class="member-text-link"
                                    href="dashboard-anggota.php">
                                    Hapus pencarian
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <!-- PEMINJAMAN AKTIF -->
                <section class="member-section" id="peminjaman">
                    <div class="member-section-head">
                        <div>
                            <h3>Peminjaman Saya</h3>

                            <p>
                                Pantau buku yang belum dikembalikan dan tanggal
                                jatuh temponya.
                            </p>
                        </div>

                        <a class="member-text-link" href="riwayat.php">
                            Lihat Riwayat →
                        </a>
                    </div>

                    <div class="member-panel member-table-wrap">
                        <table class="member-table">
                            <thead>
                                <tr>
                                    <th>Buku</th>
                                    <th>Tanggal Pinjam</th>
                                    <th>Jatuh Tempo</th>
                                    <th>Status</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php if (!$pinjamanAktif): ?>
                                    <tr>
                                        <td colspan="4" class="member-empty">
                                            Belum ada peminjaman aktif.
                                            <br>
                                            Buku yang dipinjam nantinya akan muncul di sini.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($pinjamanAktif as $pinjam): ?>
                                        <?php
                                        $terlambat =
                                            $pinjam['tanggal_jatuh_tempo'] < $hariIni;

                                        $tempoDekat =
                                            !$terlambat &&
                                            $pinjam['tanggal_jatuh_tempo'] <=
                                            date('Y-m-d', strtotime('+3 days'));
                                        ?>

                                        <tr>
                                            <td>
                                                <strong><?= e($pinjam['judul']) ?></strong>
                                                <br>
                                                <small><?= e($pinjam['kode_buku']) ?></small>
                                            </td>

                                            <td>
                                                <?= $formatTanggal($pinjam['tanggal_pinjam']) ?>
                                            </td>

                                            <td>
                                                <?= $formatTanggal($pinjam['tanggal_jatuh_tempo']) ?>
                                            </td>

                                            <td>
                                                <?php if ($terlambat): ?>
                                                    <span class="member-status status-late">
                                                        Terlambat
                                                    </span>
                                                <?php elseif ($tempoDekat): ?>
                                                    <span class="member-status status-late">
                                                        Segera Jatuh Tempo
                                                    </span>
                                                <?php else: ?>
                                                    <span class="member-status status-active">
                                                        Dipinjam
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- PROFIL -->
                <section class="member-section" id="profil">
                    <div class="member-section-head">
                        <div>
                            <h3>Profil Saya</h3>
                            <p>Informasi akun anggota perpustakaan.</p>
                        </div>
                    </div>

                    <div class="member-profile">
                        <div class="member-avatar">👨‍🎓</div>

                        <div>
                            <div class="member-profile-name">
                                <?= e($namaUser) ?>
                            </div>

                            <div class="member-profile-detail">
                                NISN:
                                <?= e($anggota['nisn'] ?? '-') ?>
                                <br>

                                Kelas:
                                <?= e($anggota['kelas'] ?? '-') ?>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- INFORMASI -->
                <section class="member-section" id="informasi">
                    <div class="member-section-head">
                        <div>
                            <h3>Informasi Perpustakaan</h3>
                            <p>Hal yang perlu diperhatikan saat meminjam buku.</p>
                        </div>
                    </div>

                    <div class="member-info">
                        <strong>📌 Pengingat untuk anggota</strong>
                        <br>
                        Peminjaman dan pengembalian dicatat oleh petugas
                        perpustakaan. Periksa tanggal jatuh tempo secara berkala
                        dan kembalikan buku sesuai ketentuan sekolah.
                        Status peminjaman dan denda yang tercatat dapat dilihat
                        melalui menu Riwayat Peminjaman.
                    </div>
                </section>

                <footer class="member-footer">
                    <strong>Perpustakaan CEFADA</strong>
                    <br>
                    Cerdas Berliterasi, Unggul Berprestasi
                </footer>

            </section>
        </main>
    </div>

<?php require __DIR__ . '/includes/logout-modal.php'; ?>
</body>

</html>