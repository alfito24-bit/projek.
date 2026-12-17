<?php
require_once __DIR__ . "/includes/auth.php";
require_role("petugas");
require_once __DIR__ . "/config/database.php";

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$user = current_user();

function h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

if (empty($_SESSION["csrf_anggota"])) {
    $_SESSION["csrf_anggota"] = bin2hex(random_bytes(32));
}

$token = $_SESSION["csrf_anggota"];
$aksi = $_GET["aksi"] ?? "";
$id = (int) ($_GET["id"] ?? 0);
$cari = trim($_GET["cari"] ?? "");
$error = "";
$pesan = "";

$form = [
    "id_anggota" => "",
    "nama" => "",
    "nisn" => "",
    "kelas" => "",
    "jenis_kelamin" => "",
    "alamat" => "",
    "no_hp" => ""
];

if (isset($_GET["status"])) {
    $statusList = [
        "tambah" => "Anggota dan akun login berhasil dibuat.",
        "edit" => "Data anggota berhasil diperbarui.",
        "hapus" => "Anggota berhasil dihapus."
    ];

    $pesan = $statusList[$_GET["status"]] ?? "";
}

/* =========================
   SIMPAN, EDIT, DAN HAPUS
========================= */

try {
    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        if (!hash_equals($token, $_POST["csrf_token"] ?? "")) {
            throw new Exception("Sesi tidak valid. Muat ulang halaman.");
        }

        $aksiPost = $_POST["aksi"] ?? "";

        /* HAPUS ANGGOTA */
        if ($aksiPost === "hapus") {
            $idHapus = (int) ($_POST["id_anggota"] ?? 0);

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT id_user FROM anggota WHERE id_anggota = ?"
            );
            $stmt->execute([$idHapus]);
            $anggota = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$anggota) {
                throw new Exception("Anggota tidak ditemukan.");
            }

            $stmt = $pdo->prepare(
                "DELETE FROM anggota WHERE id_anggota = ?"
            );
            $stmt->execute([$idHapus]);

            $stmt = $pdo->prepare(
                "DELETE FROM users
                 WHERE id_user = ? AND role = 'anggota'"
            );
            $stmt->execute([$anggota["id_user"]]);

            $pdo->commit();

            header("Location: kelola-anggota.php?status=hapus");
            exit;
        }

        /* TAMBAH ATAU EDIT */
        if ($aksiPost === "simpan") {
            $idAnggota = (int) ($_POST["id_anggota"] ?? 0);

            $form = [
                "id_anggota" => $idAnggota,
                "nama" => trim($_POST["nama"] ?? ""),
                "nisn" => trim($_POST["nisn"] ?? ""),
                "kelas" => trim($_POST["kelas"] ?? ""),
                "jenis_kelamin" => trim($_POST["jenis_kelamin"] ?? ""),
                "alamat" => trim($_POST["alamat"] ?? ""),
                "no_hp" => trim($_POST["no_hp"] ?? "")
            ];

            $aksi = $idAnggota > 0 ? "edit" : "tambah";

            if ($form["nama"] === "" || mb_strlen($form["nama"]) > 120) {
                throw new Exception("Nama wajib diisi, maksimal 120 karakter.");
            }

            if (!preg_match('/^[0-9]{10}$/', $form["nisn"])) {
                throw new Exception("NISN harus terdiri dari tepat 10 angka.");
            }

            if ($form["kelas"] === "" || mb_strlen($form["kelas"]) > 40) {
                throw new Exception("Kelas wajib diisi, maksimal 40 karakter.");
            }

            if (
                mb_strlen($form["jenis_kelamin"]) > 15 ||
                mb_strlen($form["alamat"]) > 255 ||
                mb_strlen($form["no_hp"]) > 25
            ) {
                throw new Exception("Ada data yang melebihi batas karakter.");
            }

            $jk = $form["jenis_kelamin"];
            if ($jk !== "" && !in_array($jk, ["Laki-laki", "Perempuan"], true)) {
                throw new Exception("Pilihan jenis kelamin tidak valid.");
            }

            $pdo->beginTransaction();

            if ($idAnggota > 0) {
                /* EDIT ANGGOTA */
                $stmt = $pdo->prepare(
                    "SELECT a.id_user, a.nisn
                     FROM anggota a
                     WHERE a.id_anggota = ?"
                );
                $stmt->execute([$idAnggota]);
                $lama = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$lama) {
                    throw new Exception("Anggota tidak ditemukan.");
                }

                $nisnBerubah = $lama["nisn"] !== $form["nisn"];

                if ($nisnBerubah) {
                    /*
                     * Username tetap sama dengan NISN.
                     * Bila NISN berubah, password awal direset
                     * menjadi NISN baru.
                     */
                    $stmt = $pdo->prepare(
                        "UPDATE users
                         SET nama = ?, username = ?, password_hash = ?
                         WHERE id_user = ? AND role = 'anggota'"
                    );

                    $stmt->execute([
                        $form["nama"],
                        $form["nisn"],
                        password_hash($form["nisn"], PASSWORD_DEFAULT),
                        $lama["id_user"]
                    ]);
                } else {
                    $stmt = $pdo->prepare(
                        "UPDATE users
                         SET nama = ?, username = ?
                         WHERE id_user = ? AND role = 'anggota'"
                    );

                    $stmt->execute([
                        $form["nama"],
                        $form["nisn"],
                        $lama["id_user"]
                    ]);
                }

                $stmt = $pdo->prepare(
                    "UPDATE anggota
                     SET nisn = ?, kelas = ?, jenis_kelamin = ?,
                         alamat = ?, no_hp = ?
                     WHERE id_anggota = ?"
                );

                $stmt->execute([
                    $form["nisn"],
                    $form["kelas"],
                    $jk ?: null,
                    $form["alamat"] ?: null,
                    $form["no_hp"] ?: null,
                    $idAnggota
                ]);

                $pdo->commit();

                header("Location: kelola-anggota.php?status=edit");
                exit;
            } else {
                /* BUAT AKUN LOGIN */
                $stmt = $pdo->prepare(
                    "INSERT INTO users
                     (nama, username, password_hash, role, is_active)
                     VALUES (?, ?, ?, 'anggota', 1)"
                );

                $stmt->execute([
                    $form["nama"],
                    $form["nisn"],
                    password_hash($form["nisn"], PASSWORD_DEFAULT)
                ]);

                $idUser = $pdo->lastInsertId();

                /* BUAT DATA ANGGOTA */
                $stmt = $pdo->prepare(
                    "INSERT INTO anggota
                     (id_user, nisn, kelas, jenis_kelamin, alamat, no_hp)
                     VALUES (?, ?, ?, ?, ?, ?)"
                );

                $stmt->execute([
                    $idUser,
                    $form["nisn"],
                    $form["kelas"],
                    $jk ?: null,
                    $form["alamat"] ?: null,
                    $form["no_hp"] ?: null
                ]);

                $pdo->commit();

                header("Location: kelola-anggota.php?status=tambah");
                exit;
            }
        }
    }
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $form = array_merge($form, [
            "nama" => trim($_POST["nama"] ?? ""),
            "nisn" => trim($_POST["nisn"] ?? ""),
            "kelas" => trim($_POST["kelas"] ?? ""),
            "jenis_kelamin" => trim($_POST["jenis_kelamin"] ?? ""),
            "alamat" => trim($_POST["alamat"] ?? ""),
            "no_hp" => trim($_POST["no_hp"] ?? "")
        ]);

        $idForm = (int) ($_POST["id_anggota"] ?? 0);
        $aksi = $idForm > 0 ? "edit" : "tambah";
    }

    if ($e->getCode() === "23000") {
        $error = "NISN atau username sudah terdaftar, atau anggota masih memiliki riwayat transaksi sehingga tidak bisa dihapus.";
    } else {
        $error = "Operasi database gagal. Periksa kembali data anggota.";
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $error = $e->getMessage();
}

/* AMBIL DATA UNTUK EDIT */
if (
    $aksi === "edit" && $id > 0 &&
    $_SERVER["REQUEST_METHOD"] !== "POST"
) {

    $stmt = $pdo->prepare(
        "SELECT a.*, u.nama
         FROM anggota a
         JOIN users u ON a.id_user = u.id_user
         WHERE a.id_anggota = ?"
    );

    $stmt->execute([$id]);
    $data = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($data) {
        $form = $data;
    } else {
        $error = "Anggota tidak ditemukan.";
        $aksi = "";
    }
}

/* DAFTAR ANGGOTA */
$sql = "SELECT a.*, u.nama
        FROM anggota a
        JOIN users u ON a.id_user = u.id_user";

$params = [];

if ($cari !== "") {
    $sql .= " WHERE u.nama LIKE ?
              OR a.nisn LIKE ?
              OR a.kelas LIKE ?";

    $kata = "%{$cari}%";
    $params = [$kata, $kata, $kata];
}

$sql .= " ORDER BY u.nama";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$anggotaList = $stmt->fetchAll(PDO::FETCH_ASSOC);

$tampilkanForm = in_array($aksi, ["tambah", "edit"], true);
?>

<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Kelola Anggota - Perpustakaan CEFADA</title>
    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        .anggota-modal {
            position: fixed;
            inset: 0;
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: rgba(30, 20, 55, .5);
            backdrop-filter: blur(4px);
            overflow-y: auto;
        }

        .anggota-modal-card {
            width: 100%;
            max-width: 680px;
            max-height: 90vh;
            overflow-y: auto;
            padding: 28px;
            background: #fff;
            border-radius: 20px;
            box-shadow: 0 24px 70px rgba(45, 25, 90, .22);
        }

        .anggota-modal-card h3 {
            margin: 0 0 8px;
            color: #24183f;
            font-size: 24px;
        }

        .anggota-modal-card .deskripsi {
            margin: 0 0 24px;
            color: #817895;
            font-size: 14px;
            line-height: 1.6;
        }

        .anggota-form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .anggota-form-grid label {
            display: flex;
            flex-direction: column;
            gap: 8px;
            color: #403453;
            font-size: 14px;
            font-weight: 600;
        }

        .anggota-form-grid input,
        .anggota-form-grid select,
        .anggota-form-grid textarea {
            box-sizing: border-box;
            width: 100%;
            min-height: 44px;
            padding: 11px 13px;
            border: 1px solid #e5def2;
            border-radius: 10px;
            background: #fdfcff;
            color: #24183f;
            font: inherit;
            font-weight: 400;
        }

        .anggota-form-grid textarea {
            resize: vertical;
            min-height: 82px;
        }

        .anggota-form-grid input:focus,
        .anggota-form-grid select:focus,
        .anggota-form-grid textarea:focus {
            outline: none;
            border-color: #8548e8;
            box-shadow: 0 0 0 3px rgba(133, 72, 232, .12);
        }

        .anggota-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 24px;
            padding-top: 20px;
            border-top: 1px solid #f0ebf7;
        }

        .anggota-actions a {
            text-decoration: none;
        }

        .anggota-hint {
            margin-top: 16px;
            padding: 12px 14px;
            border-radius: 10px;
            background: #f5f0ff;
            color: #61409a;
            font-size: 13px;
            line-height: 1.6;
        }

        @media(max-width:600px) {
            .anggota-form-grid {
                grid-template-columns: 1fr;
            }

            .anggota-modal {
                padding: 12px;
            }

            .anggota-modal-card {
                padding: 21px 17px;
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
                <a class="active" href="kelola-data.php"><span class="icon">▤</span>Kelola Data</a>
                <a href="transaksi.php"><span class="icon">↔</span>Transaksi</a>
                <a href="laporan.php"><span class="icon">▥</span>Laporan</a>
                <a href="#"><span class="icon">♙</span>Profil</a>
                <div class="nav-sep"></div>
                <a href="#" class="logout-trigger"><span class="icon">⇥</span>Keluar</a>
            </nav>
        </aside>

        <main class="main">
            <header class="topbar">
                <div class="search">
                    <input
                        placeholder="Cari nama, NISN, atau kelas..."
                        value="<?= h($cari) ?>"
                        onkeydown="if(event.key==='Enter') location.href='kelola-anggota.php?cari='+encodeURIComponent(this.value)">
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
                        <h2>Kelola Anggota</h2>
                        <p>Kelola data anggota dan akun login siswa.</p>
                    </div>

                    <a class="btn primary" href="kelola-anggota.php?aksi=tambah">
                        + Tambah Anggota
                    </a>
                </div>

                <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:18px">
                    <a class="btn light" href="kelola-data.php?jenis=buku">📚 Buku</a>
                    <a class="btn light" href="kelola-data.php?jenis=kategori">▤ Kategori</a>
                    <a class="btn primary" href="kelola-anggota.php">♙ Anggota</a>
                </div>

                <?php if ($pesan): ?>
                    <div class="card" style="margin-bottom:16px">
                        <?= h($pesan) ?>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="card" style="margin-bottom:16px;color:#b42318">
                        <?= h($error) ?>
                    </div>
                <?php endif; ?>

                <?php if ($tampilkanForm): ?>
                    <div class="anggota-modal" id="modalAnggota">
                        <section class="anggota-modal-card"
                            role="dialog"
                            aria-modal="true"
                            aria-labelledby="judulFormAnggota">

                            <h3 id="judulFormAnggota">
                                <?= $aksi === "edit" ? "Edit Anggota" : "Tambah Anggota" ?>
                            </h3>

                            <p class="deskripsi">
                                Isi informasi anggota perpustakaan dengan benar.
                            </p>

                            <form method="post" action="kelola-anggota.php">
                                <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                                <input type="hidden" name="aksi" value="simpan">
                                <input type="hidden" name="id_anggota"
                                    value="<?= h($form["id_anggota"]) ?>">

                                <div class="anggota-form-grid">
                                    <label>
                                        Nama Lengkap *
                                        <input name="nama" maxlength="120" required
                                            value="<?= h($form["nama"]) ?>"
                                            placeholder="Nama sesuai data siswa">
                                    </label>

                                    <label>
                                        NISN *
                                        <input name="nisn" inputmode="numeric"
                                            pattern="[0-9]{10}" minlength="10"
                                            maxlength="10" required
                                            value="<?= h($form["nisn"]) ?>"
                                            placeholder="10 digit NISN">
                                    </label>

                                    <label>
                                        Kelas *
                                        <input name="kelas" maxlength="40" required
                                            value="<?= h($form["kelas"]) ?>"
                                            placeholder="Contoh: XII RPL B">
                                    </label>

                                    <label>
                                        Jenis Kelamin
                                        <select name="jenis_kelamin">
                                            <option value="">Pilih jenis kelamin</option>
                                            <option value="Laki-laki"
                                                <?= $form["jenis_kelamin"] === "Laki-laki" ? "selected" : "" ?>>
                                                Laki-laki
                                            </option>
                                            <option value="Perempuan"
                                                <?= $form["jenis_kelamin"] === "Perempuan" ? "selected" : "" ?>>
                                                Perempuan
                                            </option>
                                        </select>
                                    </label>

                                    <label>
                                        Nomor HP
                                        <input name="no_hp" maxlength="25"
                                            value="<?= h($form["no_hp"]) ?>"
                                            inputmode="numeric"
                                            oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                                            placeholder="08xxxxxxxxxx">
                                    </label>

                                    <label>
                                        Alamat
                                        <textarea name="alamat" maxlength="255"
                                            placeholder="Alamat anggota"><?= h($form["alamat"]) ?></textarea>
                                    </label>
                                </div>

                                <?php if ($aksi === "tambah"): ?>
                                    <div class="anggota-hint">
                                        <strong>Akun login otomatis dibuat.</strong><br>
                                        Username awal: NISN anggota.<br>
                                        Password awal: NISN anggota. Anggota sebaiknya
                                        mengganti password setelah login pertama.
                                    </div>
                                <?php elseif ($aksi === "edit"): ?>
                                    <div class="anggota-hint">
                                        Jika NISN diubah, username dan password awal
                                        akan mengikuti NISN yang baru.
                                    </div>
                                <?php endif; ?>

                                <div class="anggota-actions">
                                    <a class="btn light" href="kelola-anggota.php">Batal</a>
                                    <button class="btn primary" type="submit">
                                        Simpan Anggota
                                    </button>
                                </div>
                            </form>
                        </section>
                    </div>
                <?php endif; ?>

                <div class="card">
                    <form method="get" action="kelola-anggota.php" class="toolbar">
                        <div class="grow">
                            <input class="input" name="cari"
                                value="<?= h($cari) ?>"
                                placeholder="Cari nama, NISN, atau kelas...">
                        </div>
                        <button class="btn primary" type="submit">Cari</button>
                        <a class="btn light" href="kelola-anggota.php">Reset</a>
                    </form>

                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Nama Anggota</th>
                                    <th>NISN</th>
                                    <th>Kelas</th>
                                    <th>Jenis Kelamin</th>
                                    <th>No. HP</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php if (!$anggotaList): ?>
                                    <tr>
                                        <td colspan="7" style="text-align:center;padding:24px">
                                            Belum ada data anggota.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($anggotaList as $i => $anggota): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td>
                                                <strong><?= h($anggota["nama"]) ?></strong>
                                                <?php if (trim($anggota["alamat"] ?? "") !== ""): ?>
                                                    <br>
                                                    <small><?= h($anggota["alamat"]) ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= h($anggota["nisn"]) ?></td>
                                            <td><?= h($anggota["kelas"]) ?></td>
                                            <td><?= h($anggota["jenis_kelamin"] ?? "-") ?></td>
                                            <td><?= h($anggota["no_hp"] ?? "-") ?></td>
                                            <td>
                                                <a class="btn light"
                                                    href="kelola-anggota.php?aksi=edit&id=<?= (int)$anggota["id_anggota"] ?>">
                                                    Edit
                                                </a>

                                                <form method="post"
                                                    action="kelola-anggota.php"
                                                    style="display:inline"
                                                    onsubmit="return confirm('Yakin hapus anggota ini? Anggota yang memiliki riwayat transaksi tidak dapat dihapus.')">
                                                    <input type="hidden" name="csrf_token"
                                                        value="<?= h($token) ?>">
                                                    <input type="hidden" name="aksi" value="hapus">
                                                    <input type="hidden" name="id_anggota"
                                                        value="<?= (int)$anggota["id_anggota"] ?>">

                                                    <button class="btn danger" type="submit">
                                                        Hapus
                                                    </button>
                                                </form>
                                            </td>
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
            const modal = document.getElementById("modalAnggota");
            if (!modal) return;

            const closeUrl = "kelola-anggota.php";

            modal.addEventListener("click", function(e) {
                if (e.target === modal) {
                    window.location.href = closeUrl;
                }
            });

            document.addEventListener("keydown", function(e) {
                if (e.key === "Escape") {
                    window.location.href = closeUrl;
                }
            });
        })();
    </script>
<?php require __DIR__ . '/includes/logout-modal.php'; ?>
</body>

</html>