/**
 * QR codes and the list of drafts that were opened on this device.
 * Used by the draft, event, overview and statistics pages.
 */
const HISTORY_KEY = 'draft_history';
const HISTORY_SIZE = 100;

$(document).ready(function () {
    $('.show-qr').on('click', function () {
        const path = $(this).data('link');
        // data-link is relative to the folder the app runs in
        const base = window.routes.draft.replace(/d\/$/, '');
        show_qr(path ? base + path : window.location.origin + window.location.pathname);
    });
});

function show_qr(link) {
    let $popup = $('#qr-popup');
    if (!$popup.length) {
        $popup = $('<div class="popup" id="qr-popup"><div class="content"><div id="qr-code"></div><p id="qr-link"></p><div class="buttons"><button type="button">' + t('Close') + '</button></div></div></div>').appendTo('body');
        $popup.on('click', (e) => {
            if (e.target == $popup[0] || $(e.target).is('button')) $popup.removeClass('open');
        });
    }

    // made in the browser, so the link isn't sent to anyone
    const qr = qrcode(0, 'M');
    qr.addData(link);
    qr.make();

    $('#qr-code').html(qr.createSvgTag({cellSize: 8, margin: 32, scalable: true}));
    $('#qr-link').text(link);
    $popup.addClass('open');
}

function read_history() {
    try {
        const history = JSON.parse(localStorage.getItem(HISTORY_KEY));
        return Array.isArray(history) ? history : [];
    } catch (e) {
        return [];
    }
}

/** type is 'draft' or 'event' */
function remember_page(type, id, name) {
    const history = read_history().filter((item) => item.id != id);
    history.unshift({type: type, id: id, name: name, opened: Date.now()});
    localStorage.setItem(HISTORY_KEY, JSON.stringify(history.slice(0, HISTORY_SIZE)));
}

function render_history() {
    const history = read_history();
    const $list = $('#history').empty();

    if (!history.length) {
        $('<li>').text(t('You haven\'t opened any drafts on this device yet.')).appendTo($list);
        return;
    }

    history.forEach((item) => {
        $('<li>').append(
            $('<a>').attr('href', routes[item.type] + encodeURIComponent(item.id)).text(item.name),
            $('<small>').text(new Date(item.opened).toLocaleDateString()),
            $('<button type="button" class="small quiet">').text(t('Remove')).on('click', () => {
                localStorage.setItem(HISTORY_KEY, JSON.stringify(read_history().filter((i) => i.id != item.id)));
                render_history();
            }),
        ).appendTo($list);
    });
}
