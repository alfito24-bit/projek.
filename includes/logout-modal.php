<!-- Modal konfirmasi logout bersama -->
<div id="logoutModal" class="logout-modal" aria-hidden="true">
    <div class="logout-box" role="dialog" aria-modal="true" aria-labelledby="logoutTitle" aria-describedby="logoutDescription">
        <div class="logout-icon">⇥</div>
        <h3 id="logoutTitle">Keluar dari Akun?</h3>
        <p id="logoutDescription">Apakah kamu yakin ingin keluar dari akun Perpustakaan CEFADA?</p>
        <div class="logout-actions">
            <button type="button" id="cancelLogout">Batal</button>
            <a href="logout.php">Ya, Keluar</a>
        </div>
    </div>
</div>

<style>
.logout-modal{display:none;position:fixed;inset:0;z-index:99999;background:rgba(25,20,35,.55);align-items:center;justify-content:center;padding:20px}
.logout-modal.show{display:flex}
.logout-box{width:100%;max-width:370px;padding:28px;border-radius:18px;background:#fff;text-align:center;box-shadow:0 15px 45px rgba(0,0,0,.18)}
.logout-icon{width:55px;height:55px;display:grid;place-items:center;margin:0 auto 15px;border-radius:50%;background:#f3eaff;color:#8054b8;font-size:28px}
.logout-box h3{margin:0 0 10px;color:#302743}
.logout-box p{margin:0;color:#817895;font-size:14px;line-height:1.6}
.logout-actions{display:flex;gap:10px;margin-top:24px}
.logout-actions button,.logout-actions a{flex:1;padding:11px;border:0;border-radius:9px;font-size:13px;font-weight:600;text-decoration:none;cursor:pointer}
.logout-actions button{background:#f1eef5;color:#51465f}
.logout-actions a{background:#8054b8;color:#fff}
</style>

<script>
(function () {
    const modal = document.getElementById('logoutModal');
    const cancelButton = document.getElementById('cancelLogout');
    if (!modal || !cancelButton) return;

    document.querySelectorAll('.logout-trigger').forEach(function (button) {
        button.addEventListener('click', function (event) {
            event.preventDefault();
            modal.classList.add('show');
            modal.setAttribute('aria-hidden', 'false');
        });
    });

    function closeModal() {
        modal.classList.remove('show');
        modal.setAttribute('aria-hidden', 'true');
    }

    cancelButton.addEventListener('click', closeModal);
    modal.addEventListener('click', function (event) {
        if (event.target === modal) closeModal();
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closeModal();
    });
})();
</script>
