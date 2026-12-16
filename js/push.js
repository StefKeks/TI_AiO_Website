/**
 * Notifications on this device when it's your turn, even if the website is closed.
 * Used by the draft and the game tracker, which share the same setting. sw.js shows them.
 */
const PUSH_ID = window.draft_id || window.draft.id;
const PUSH_SAVED = 'push_' + PUSH_ID;
const PUSH_WORKS = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

$(document).ready(function () {
    $('#toggle-push').on('click', toggle_push);
    render_push_button();
    if (push_is_on()) check_push();

    // it's on the screen now, so the notification isn't needed anymore
    close_push_notifications();
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') close_push_notifications();
    });
});

/** Only players who have claimed their name can have notifications */
function push_secret() {
    return localStorage.getItem('secret_' + PUSH_ID);
}

function push_is_on() {
    return PUSH_WORKS && !!push_secret() && !!localStorage.getItem(PUSH_SAVED) && Notification.permission === 'granted';
}

function render_push_button() {
    const needs_app = !PUSH_WORKS && APP_INFO.is_ios && !APP_INFO.is_app;
    $('#toggle-push')
        .prop('hidden', !window.push_key || !push_secret() || !(PUSH_WORKS || needs_app))
        .attr('aria-pressed', push_is_on())
        .find('span').text(push_is_on() ? t('Notifications: on') : t('Notifications: off'));
}

async function toggle_push() {
    if (!PUSH_WORKS) {
        show_message('<h2>' + t('Install the app first') + '</h2><p>' + t('iPhones and iPads only show notifications of websites that are installed as an app.') + '</p>')
            .then(() => document.getElementById('install-app').click());
        return;
    }

    const $button = $('#toggle-push').prop('disabled', true);
    try {
        if (push_is_on()) {
            const endpoint = localStorage.getItem(PUSH_SAVED);
            localStorage.removeItem(PUSH_SAVED);
            await send_push({endpoint: endpoint, remove: 1});
        } else if (await Notification.requestPermission() === 'granted') {
            await subscribe_to_push();
        } else {
            show_message('<h2>' + t('Notifications are blocked') + '</h2><p>' + t('Allow them for this website in the settings of your browser (tap the icon next to the address), then try again.') + '</p>');
        }
    } catch (e) {
        console.log(e);
        show_message('<h2>' + t('That didn\'t work') + '</h2><p>' + t('Notifications couldn\'t be turned on. Some browsers block them, for example in private windows.') + '</p>');
    }
    $button.prop('disabled', false);
    render_push_button();
}

async function subscribe_to_push() {
    const registration = await navigator.serviceWorker.ready;
    const key = Uint8Array.from(atob(window.push_key.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));

    let subscription = await registration.pushManager.getSubscription();
    if (subscription && !same_bytes(new Uint8Array(subscription.options.applicationServerKey || []), key)) {
        // made with an older key of this website
        await subscription.unsubscribe();
        subscription = null;
    }
    subscription = subscription || await registration.pushManager.subscribe({userVisibleOnly: true, applicationServerKey: key});

    const data = subscription.toJSON();
    await send_push({endpoint: data.endpoint, key: data.keys.p256dh, auth: data.keys.auth});
    localStorage.setItem(PUSH_SAVED, data.endpoint);
}

/** Browsers change the address from time to time */
async function check_push() {
    try {
        const registration = await navigator.serviceWorker.ready;
        const subscription = await registration.pushManager.getSubscription();
        if (!subscription || subscription.endpoint !== localStorage.getItem(PUSH_SAVED)) await subscribe_to_push();
    } catch (e) {
        console.log(e);
    }
}

function send_push(data) {
    // not global: the draft page would show its own error
    return $.ajax({type: 'POST', url: window.routes.push, dataType: 'json', global: false, data: {id: PUSH_ID, secret: push_secret(), ...data}});
}

async function close_push_notifications() {
    if (!PUSH_WORKS || !push_is_on()) return;
    const registration = await navigator.serviceWorker.ready;
    const shown = await registration.getNotifications({tag: 'turn-' + PUSH_ID});
    shown.forEach((notification) => notification.close());
}

function same_bytes(a, b) {
    return a.length === b.length && a.every((byte, i) => byte === b[i]);
}
