/**
 * Keeps the draft page up to date, tells players when it's their turn and shows how long someone is thinking.
 */
const POLL_VISIBLE = 4000;
const POLL_HIDDEN = 10000;
const POLL_DONE = 30000;

let poll_timer = null;
// goes up whenever something is sent, so that an older poll can't overwrite the result
let draft_version = 0;
let was_my_turn = null;
const page_title = document.title;

$(document).on('ajaxSend ajaxComplete', function (e, xhr, options) {
    if (options.type == 'POST') draft_version++;
});

$(document).ready(function () {
    remember_page('draft', draft.id, $('h1').first().text());

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') poll_draft();
    });

    schedule_poll();
    setInterval(render_turn_timer, 1000);
});

function schedule_poll() {
    clearTimeout(poll_timer);
    const visible = document.visibilityState === 'visible';
    poll_timer = setTimeout(poll_draft, draft.done ? POLL_DONE : (visible ? POLL_VISIBLE : POLL_HIDDEN));
}

function poll_draft() {
    clearTimeout(poll_timer);
    const version = draft_version;

    // not global, because a failed poll shouldn't show an error: the next one might work again
    $.ajax({url: window.routes.data, dataType: 'json', cache: false, global: false})
        .done(function (resp) {
            if (version == draft_version && !resp.error) receive_draft(resp);
        })
        .always(schedule_poll);
}

function receive_draft(resp) {
    const without_clock = (d) => JSON.stringify({...d, turn_seconds: null, turn_start: null});
    if (without_clock(resp) == without_clock(window.draft)) return;

    // these are part of the page itself
    const options = (d) => JSON.stringify([d.factions, d.slices, d.config, Object.keys(d.draft.players)]);
    if (options(resp) != options(window.draft)) {
        window.location.reload();
        return;
    }

    const old_log = JSON.stringify(window.draft.draft.log);
    window.draft = resp;

    if (JSON.stringify(resp.draft.log) != old_log) {
        $('#confirm-popup').hide();
        // picks might have been undone
        reset_draft();
    }
    refresh();

    if ($('#map').hasClass('active')) generate_map();
}

/** Called every time the status of the draft is shown */
function update_turn(is_my_turn) {
    $('#nav .nav-game, #nav .nav-components').toggleClass('gone', !draft.done);
    $('#turn').toggleClass('mine', is_my_turn);
    document.title = (is_my_turn ? '▶ ' + t('Your turn!') + ' | ' : '') + page_title;

    if (is_my_turn && was_my_turn === false) {
        if (sound_is_on()) play_turn_sound();
        if (navigator.vibrate) navigator.vibrate([200, 100, 200]);
    }
    was_my_turn = is_my_turn;
    render_turn_timer();
}

function render_turn_timer() {
    // the clock of this device might be off, so count from the moment the data came in
    if (draft.turn_start === undefined) {
        draft.turn_start = draft.turn_seconds == null ? null : Date.now() - draft.turn_seconds * 1000;
    }

    const visible = draft.config.show_timer && !draft.done && draft.turn_start != null;
    $('#turn-timer').toggle(!!visible);
    if (!visible) return;

    const seconds = Math.max(0, Math.floor((Date.now() - draft.turn_start) / 1000));
    $('#turn-timer').text(Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0'));
}
