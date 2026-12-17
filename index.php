<?php
require_once __DIR__ . '/includes/auth.php';
if (current_user()) {
    redirect_by_role();
}
$error = get_flash('error');
$success = get_flash('success');
if (!$success && isset($_GET['logged_out'])) {
    $success = 'Kamu sudah keluar dari sistem.';
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $csrf)) {
        $error = 'Sesi formulir sudah tidak valid. Muat ulang halaman, lalu coba lagi.';
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        if ($username === '' || $password === '') {
            $error = 'NISN/username dan password wajib diisi.';
        } else {
            try {
                require __DIR__ . '/config/database.php';
                $stmt = $pdo->prepare('SELECT id_user, nama, username, password_hash, role, is_active FROM users WHERE username = :username LIMIT 1');
                $stmt->execute(['username' => $username]);
                $user = $stmt->fetch();
                if ($user && (int)$user['is_active'] === 1 && password_verify($password, $user['password_hash'])) {
                    $idAnggota = null;
                    if ($user['role'] === 'anggota') {
                        $memberStmt = $pdo->prepare('SELECT id_anggota, nisn FROM anggota WHERE id_user = :id_user LIMIT 1');
                        $memberStmt->execute(['id_user' => $user['id_user']]);
                        $member = $memberStmt->fetch();
                        if (!$member) {
                            $error = 'Data anggota untuk akun ini belum tersedia. Hubungi petugas perpustakaan.';
                        } else {
                            $idAnggota = (int)$member['id_anggota'];
                        }
                    }
                    if (!$error) {
                        session_regenerate_id(true);
                        $_SESSION['user'] = [
                            'id_user' => (int)$user['id_user'],
                            'nama' => $user['nama'],
                            'username' => $user['username'],
                            'role' => $user['role'],
                            'id_anggota' => $idAnggota,
                        ];
                        unset($_SESSION['csrf_token']);
                        redirect_by_role();
                    }
                } else {
                    $error = 'NISN/username atau password salah.';
                }
            } catch (Throwable $ex) {
                $error = 'Database belum siap. Jalankan MySQL di Laragon dan impor file database.sql melalui phpMyAdmin.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login • Perpustakaan CEFADA</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>
    <div class="login-page">
        <div class="login-shell">
            <div class="login-copy">
                <div class="mini">SISTEM MANAJEMEN PERPUSTAKAAN</div>
                <h1>Cerdas Berliterasi,<br><span>Unggul Berprestasi.</span></h1>
                <div class="login-running">
                    <div class="running-text">
                        <span>📚 Temukan Pengetahuan</span>
                        <span>✦</span>
                        <span>✨ Tingkatkan Literasi</span>
                        <span>✦</span>
                        <span>🎓 Raih Prestasi</span>
                        <span>✦</span>
                        <span>📚 Temukan Pengetahuan</span>
                    </div>
                </div>
                <div class="login-illustration"></div>
            </div>
            <div class="login-card">
                <div class="login-brand"><img src="assets/img/logo.png?<?= time() ?>" alt="Logo Perpustakaan">
                    <h2>PERPUSTAKAAN CEFADA</h2>
                    <p>Sistem Manajemen Perpustakaan</p>
                </div>
                <div class="login-tagline"><b>“Cerdas Berliterasi, Unggul Berprestasi”</b></div>
                <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
                <?php if ($success): ?><div class="alert alert-success" role="status"><?= e($success) ?></div><?php endif; ?>
                <form method="post" action="index.php">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                    <div class="login-group"><label for="username"> Username</label><input class="input" id="username" name="username" autocomplete="username" required placeholder="Masukan username yang sudah diberikan" value="<?= e($_POST['username'] ?? '') ?>"></div>
                    <div class="login-group"><label for="password">Password</label><input class="input" id="password" name="password" type="password" autocomplete="current-password" required placeholder="Masukkan password"></div>
                    <button class="login-btn" type="submit">MASUK</button>
                </form>
                <div class="login-note">Anggota menggunakan NISN sebagai username dan password awal.</div>
                <div class="login-footer">Perpustakaan CEFADA</div>
            </div>
        </div>
    </div>
</body>

</html>