<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function current_user(): ?array
{
    return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
}

function set_flash(string $key, string $message): void
{
    $_SESSION['flash'][$key] = $message;
}

function get_flash(string $key): ?string
{
    if (!isset($_SESSION['flash'][$key])) {
        return null;
    }
    $message = $_SESSION['flash'][$key];
    unset($_SESSION['flash'][$key]);
    return $message;
}

function redirect_by_role(): void
{
    $user = current_user();
    if (!$user) {
        header('Location: index.php');
        exit;
    }
    if (($user['role'] ?? '') === 'petugas') {
        header('Location: dashboard-petugas.php');
        exit;
    }
    header('Location: dashboard-anggota.php');
    exit;
}

function require_login(): void
{
    if (!current_user()) {
        set_flash('error', 'Silakan login terlebih dahulu.');
        header('Location: index.php');
        exit;
    }
}

function require_role(string $role): void
{
    require_login();
    $user = current_user();
    if (($user['role'] ?? '') !== $role) {
        set_flash('error', 'Kamu tidak memiliki akses ke halaman tersebut.');
        redirect_by_role();
    }
}

function loan_status(array $loan): string
{
    if (!empty($loan['tanggal_kembali']) || ($loan['status'] ?? '') === 'dikembalikan') {
        return 'Dikembalikan';
    }
    if (!empty($loan['tanggal_jatuh_tempo']) && $loan['tanggal_jatuh_tempo'] < date('Y-m-d')) {
        return 'Terlambat';
    }
    return 'Dipinjam';
}

function rupiah($number): string
{
    return 'Rp ' . number_format((float)$number, 0, ',', '.');
}

function format_tanggal(?string $date): string
{
    if (!$date) return '-';
    $ts = strtotime($date);
    return $ts ? date('d-m-Y', $ts) : '-';
}
