function toast(message, type = 'success') {
    const oldToast = document.querySelector('.custom-toast');
    if (oldToast) oldToast.remove();

    const config = {
        success: {
            icon: '✓',
            title: 'Berhasil',
            color: '#16a36a',
            background: '#eaf8f1'
        },
        error: {
            icon: '✕',
            title: 'Gagal',
            color: '#e04f5f',
            background: '#fff0f1'
        },
        warning: {
            icon: '!',
            title: 'Perhatian',
            color: '#d99518',
            background: '#fff8e8'
        },
        info: {
            icon: 'i',
            title: 'Informasi',
            color: '#7a45d7',
            background: '#f3edff'
        }
    };

    const selected = config[type] || config.info;

    const el = document.createElement('div');
    el.className = 'custom-toast';

    Object.assign(el.style, {
        position: 'fixed',
        top: '24px',
        right: '24px',
        zIndex: '999999',
        display: 'flex',
        alignItems: 'center',
        gap: '12px',
        width: 'min(360px, calc(100vw - 32px))',
        padding: '16px',
        background: '#ffffff',
        borderRadius: '12px',
        boxShadow: '0 8px 30px rgba(0,0,0,0.15)',
        borderLeft: '5px solid ' + selected.color,
        fontFamily: 'Arial, sans-serif',
        opacity: '0',
        transform: 'translateY(-15px)',
        transition: 'all 0.3s ease'
    });

    const icon = document.createElement('div');
    icon.textContent = selected.icon;

    Object.assign(icon.style, {
        width: '38px',
        height: '38px',
        minWidth: '38px',
        borderRadius: '50%',
        display: 'flex',
        alignItems: 'center',
        justifyContent: 'center',
        background: selected.background,
        color: selected.color,
        fontSize: '20px',
        fontWeight: 'bold'
    });

    const content = document.createElement('div');
    content.style.flex = '1';

    const title = document.createElement('strong');
    title.textContent = selected.title;
    title.style.display = 'block';
    title.style.color = '#252525';
    title.style.marginBottom = '4px';

    const text = document.createElement('span');
    text.textContent = message;
    Object.assign(text.style, {
        color: '#666666',
        fontSize: '13px',
        overflowWrap: 'anywhere'
    });

    content.append(title, text);

    const closeButton = document.createElement('button');
    closeButton.type = 'button';
    closeButton.textContent = '×';
    closeButton.setAttribute('aria-label', 'Tutup');

    Object.assign(closeButton.style, {
        border: 'none',
        background: 'transparent',
        fontSize: '22px',
        color: '#888',
        cursor: 'pointer'
    });

    el.append(icon, content, closeButton);
    document.body.appendChild(el);

    requestAnimationFrame(() => {
        el.style.opacity = '1';
        el.style.transform = 'translateY(0)';
    });

    let timer;

    function closeToast() {
        clearTimeout(timer);
        el.style.opacity = '0';
        el.style.transform = 'translateY(-15px)';

        setTimeout(() => el.remove(), 300);
    }

    closeButton.addEventListener('click', closeToast);
    timer = setTimeout(closeToast, 3500);
}

document.addEventListener('DOMContentLoaded', () => {
    const serverToast = document.getElementById('serverToast');

    if (serverToast) {
        toast(
            serverToast.dataset.message,
            serverToast.dataset.type
        );
    }

    document.querySelectorAll('[data-toast]').forEach(button => {
        button.addEventListener('click', () => {
            toast(button.getAttribute('data-toast'), 'success');
        });
    });

    document.querySelectorAll('[data-filter-target]').forEach(input => {
        input.addEventListener('input', () => {
            const selector = input.getAttribute('data-filter-target');
            const keyword = input.value.toLowerCase().trim();

            document.querySelectorAll(selector).forEach(element => {
                element.style.display =
                    element.innerText.toLowerCase().includes(keyword)
                        ? ''
                        : 'none';
            });
        });
    });
});