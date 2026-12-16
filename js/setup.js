/**
 * Remembers the last used setup on this device, so it can be used again for the next game
 */
const SETUP_KEY = 'last_setup';
// either different every time, or not something to leave lying around
const SETUP_IGNORE = ['admin_password', 'seed', 'game_name'];

$(document).ready(function () {
    $('#use-last-setup').toggle(localStorage.getItem(SETUP_KEY) != null).on('click', restore_setup);
    show_last_draft();
});

/** The app always opens this page, even if you're in the middle of a draft or game */
function show_last_draft() {
    const last = read_history()[0];
    if (!last || last.opened < Date.now() - 24 * 60 * 60 * 1000) return;
    $('#continue').prop('hidden', false).find('a')
        .attr('href', window.routes[last.type] + encodeURIComponent(last.id)).text(last.name);
}

function setup_fields() {
    return $('#generate-form').find('input, select, textarea')
        .filter((_, el) => el.name != 'player[]' && !SETUP_IGNORE.includes(el.name) && (el.name || el.id));
}

function is_checkable(el) {
    return el.type == 'checkbox' || el.type == 'radio';
}

function setup_key(el) {
    return el.id || el.name + (is_checkable(el) ? '=' + el.value : '');
}

function save_setup() {
    const fields = {};
    setup_fields().each((_, el) => {
        fields[setup_key(el)] = is_checkable(el) ? el.checked : el.value;
    });
    const players = $('input[name="player[]"]').map((_, el) => el.value).get();

    localStorage.setItem(SETUP_KEY, JSON.stringify({fields: fields, players: players}));
}

function restore_setup() {
    let setup;
    try {
        setup = JSON.parse(localStorage.getItem(SETUP_KEY));
    } catch (e) {
        return;
    }

    // Some fields change others (like expansions and their factions) or are only available
    // after others have been filled in, so the second time is what makes everything end up right
    // setups from before there was a choice only have the numbers
    if (setup.fields.amount_recommended === undefined) setup.fields.amount_custom = true;

    for (let i = 0; i < 2; i++) {
        setup_fields().each((_, el) => {
            const value = setup.fields[setup_key(el)];
            if (value === undefined) return;
            is_checkable(el) ? el.checked = value && (i == 0 || !el.disabled || is_fixed(el)) : el.value = value;
        });
        if (i == 0) {
            $('input[data-toggle-expansion]').each((_, el) => toggleExpansion($(el)));
        }
        update_alliance_mode();
        update_alliance_teams();
        update_player_count();
        update_vote_options();
        update_custom_factions();
    }

    // sets that were only just enabled have all of their factions selected
    $('.custom_faction:not(:disabled)').each((_, el) => {
        const value = setup.fields[setup_key(el)];
        if (value !== undefined) el.checked = value;
    });

    $('input[name="player[]"]').each((i, el) => el.value = setup.players[i] || '');
    update_player_count();
    update_summaries();
    $('#use-last-setup').text('Last setup restored').prop('disabled', true);
}

/** Checkboxes that are supposed to be checked and disabled at the same time */
function is_fixed(el) {
    return el.id == 'tiles_base' || el.id == 'factions_keleres';
}
