/**
 * Used by every page: the language, the tabs, the menu behind "More", and installing the site as an app.
 * Doesn't use jQuery, because not every page has it.
 */
const SITE_URL = new URL('../', document.currentScript.src).href;

/**
 * A text in the language of the page, like t() in php. The translations are in data/{language}/scripts.json.
 * Values go where it says %s, or %1$s and %2$s if their order isn't the same in every language.
 */
window.t = function (text, ...values) {
    const translated = (window.translations || {})[text] || text.split('|')[0];
    let next = 0;
    return values.length ? translated.replace(/%(?:(\d)\$)?s/g, (match, number) => values[number ? number - 1 : next++]) : translated;
};

(function () {
    const menu = document.getElementById('nav-menu');
    const more = document.getElementById('nav-more');

    /* ---- Language ---- */

    const language_buttons = document.querySelectorAll('[data-language]');

    language_buttons.forEach((button) => button.addEventListener('click', function () {
        if (button.getAttribute('aria-pressed') === 'true') return;
        const is_secure = location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = 'language=' + button.dataset.language + '; path=' + new URL(SITE_URL).pathname + '; max-age=31536000; SameSite=Lax' + is_secure;
        // the rules that are saved for when there's no internet should be in this language too
        navigator.serviceWorker?.controller?.postMessage('save_rules');
        location.reload();
    }));

    // the back button can bring back a page that was left before the language changed
    window.addEventListener('pageshow', function (e) {
        const chosen = document.cookie.match(/(?:^|; )language=(\w+)/);
        const is_known = chosen && [...language_buttons].some((button) => button.dataset.language === chosen[1]);
        if (e.persisted && is_known && chosen[1] !== document.documentElement.lang) location.reload();
    });

    /* ---- Tabs ---- */

    const first_tab = document.querySelector('.tab.active');

    function find_tab(hash) {
        const tab = hash && hash.length > 1 ? document.getElementById(decodeURIComponent(hash.slice(1))) : null;
        return tab && tab.classList.contains('tab') ? tab : null;
    }

    function show_tab(tab) {
        document.querySelectorAll('.tab').forEach((t) => t.classList.toggle('active', t === tab));
        document.querySelectorAll('#nav a').forEach((link) => {
            const is_active = link.getAttribute('href') === '#' + tab.id;
            link.classList.toggle('active', is_active);
            is_active ? link.setAttribute('aria-current', 'page') : link.removeAttribute('aria-current');
        });
        show_if_in_menu();
        document.dispatchEvent(new CustomEvent('tab', {detail: tab.id}));
    }

    /** Opens a part of this page, like a click on its link */
    window.open_tab = function (id) {
        const tab = find_tab('#' + id);
        if (!tab) return;
        // so that the back button goes back to the part you came from
        if (!tab.classList.contains('active')) history.pushState(null, '', '#' + id);
        show_tab(tab);
        window.scrollTo(0, 0);
    };

    document.addEventListener('click', function (e) {
        const link = e.target.closest('a[href^="#"]');
        const tab = link && find_tab(link.getAttribute('href'));
        if (!tab || e.defaultPrevented) return;
        e.preventDefault();
        close_menu();
        window.open_tab(tab.id);
    });

    window.addEventListener('popstate', function () {
        const tab = find_tab(location.hash) || first_tab;
        if (tab && !tab.classList.contains('active')) show_tab(tab);
    });

    /* ---- Menu ---- */

    function close_menu() {
        menu.hidden = true;
        more.setAttribute('aria-expanded', 'false');
    }

    /** "More" looks active if the page that's open is in there */
    function show_if_in_menu() {
        const in_bar = [...document.querySelectorAll('#nav > a.active')].some((link) => link.offsetParent);
        more.classList.toggle('active', !in_bar && !!menu.querySelector('a.active'));
    }

    more.addEventListener('click', function () {
        menu.hidden = !menu.hidden;
        more.setAttribute('aria-expanded', String(!menu.hidden));
    });
    document.addEventListener('click', (e) => {
        if (!menu.hidden && !e.target.closest('#nav-menu, #nav-more')) close_menu();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !menu.hidden) {
            close_menu();
            more.focus();
        }
    });
    window.addEventListener('resize', show_if_in_menu);

    const linked_tab = find_tab(location.hash);
    if (linked_tab && linked_tab !== first_tab) {
        // after the scripts of the page are ready for it
        document.addEventListener('DOMContentLoaded', () => show_tab(linked_tab));
    } else {
        show_if_in_menu();
    }

    /* ---- App ---- */

    // only on https (and localhost)
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register(SITE_URL + 'sw.js', {updateViaCache: 'none'}).catch((e) => console.log('No service worker: ' + e.message));
    }

    const is_app = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    // pretends to be a Mac, but Macs don't have touchscreens
    const is_ios = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    let install_prompt = null;

    function show_install(is_possible) {
        document.getElementById('install-app').hidden = !is_possible;
        document.querySelectorAll('.install-hint').forEach((hint) => hint.hidden = !is_possible);
    }

    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        install_prompt = e;
        show_install(true);
    });
    window.addEventListener('appinstalled', () => show_install(false));
    // there it's only possible by hand
    if (is_ios && !is_app) show_install(true);

    document.querySelectorAll('#install-app, .install-app').forEach((button) => button.addEventListener('click', function () {
        close_menu();
        if (install_prompt) {
            install_prompt.prompt();
            install_prompt.userChoice.then((choice) => {
                install_prompt = null;
                if (choice.outcome === 'accepted') show_install(false);
            });
            return;
        }
        window.show_message('<h2>' + t('Install as an app') + '</h2>'
            + '<ol><li>' + t('Open this page in Safari.') + '</li><li>' + t('Tap the Share button, the square with the arrow.') + '</li><li>' + t('Choose "Add to Home Screen".') + '</li></ol>'
            + '<p>' + t('The app doesn\'t know who you are yet. In your draft, log in again with your password, or enter your passkey under Session.') + '</p>');
    }));

    /** Resolves when the message has been closed. Only for texts that are written here, because they can contain html. */
    window.show_message = function (html) {
        const dialog = document.createElement('dialog');
        dialog.className = 'message';
        dialog.innerHTML = html + '<form method="dialog"><button>Ok</button></form>';
        document.body.append(dialog);
        dialog.showModal();
        return new Promise((resolve) => dialog.addEventListener('close', () => {
            dialog.remove();
            resolve();
        }));
    };

    window.APP_INFO = {is_app: is_app, is_ios: is_ios};
})();