/**
 * Navigasi responsif untuk perangkat seluler (JavaScript murni).
 *
 * - <button data-nav-toggle aria-controls="id-panel">: membuka/menutup panel navigasi di layar sempit.
 *   Tombol diberi atribut `hidden` di HTML dan baru dimunculkan di sini, sehingga tanpa JS seluruh
 *   tautan navigasi tetap terlihat.
 * - Saat JS aktif, panel disembunyikan pada layar sempit saat tertutup dan dibuka saat tombol diklik.
 * - Escape mengembalikan fokus ke pemicu. Klik di luar navigasi menutup panel.
 */

export function initNavbar() {
    const toggle = document.querySelector('[data-nav-toggle]');

    if (!toggle) {
        return;
    }

    const panelId = toggle.getAttribute('aria-controls');
    const panel = panelId ? document.getElementById(panelId) : null;

    if (!panel) {
        return;
    }

    const openIcon = toggle.querySelector('[data-nav-icon-open]');
    const closeIcon = toggle.querySelector('[data-nav-icon-close]');
    const label = toggle.querySelector('[data-nav-toggle-label]');

    const account = panel.querySelector('[data-account-menu]');
    const collapsedClass = toggle.hasAttribute('data-horizontal') ? 'max-lg:hidden' : 'max-md:hidden';

    function setExpanded(expanded) {
        toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        panel.classList.toggle(collapsedClass, !expanded);
        if (!expanded && account) account.open = false;
        openIcon?.classList.toggle('hidden', expanded);
        closeIcon?.classList.toggle('hidden', !expanded);

        if (label) {
            label.textContent = expanded ? 'Tutup menu navigasi' : 'Buka menu navigasi';
        }
    }

    // Aktifkan tombol toggle dan sembunyikan panel di layar sempit secara bawaan.
    toggle.hidden = false;
    setExpanded(false);

    toggle.addEventListener('click', () => {
        const isExpanded = toggle.getAttribute('aria-expanded') === 'true';
        setExpanded(!isExpanded);
    });

    // Tutup panel saat tombol Escape ditekan di layar sempit.
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && account?.open) {
            account.open = false;
            account.querySelector('summary').focus();
            return;
        }

        if (event.key !== 'Escape' || toggle.getAttribute('aria-expanded') !== 'true') {
            return;
        }

        setExpanded(false);
        toggle.focus();
    });

    // Tutup panel saat pengguna mengklik di luar header navigasi.
    document.addEventListener('click', (event) => {
        if (account?.open && !account.contains(event.target)) account.open = false;

        if (toggle.getAttribute('aria-expanded') !== 'true') {
            return;
        }

        const nav = toggle.closest('nav');

        if (nav && !nav.contains(event.target)) {
            setExpanded(false);
        }
    });
}
