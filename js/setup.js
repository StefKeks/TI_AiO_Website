/**
 * Remembers the last used setup on this device, so it can be used again for the next game
 */
const SETUP_KEY = 'last_setup';
// either different every time, or not something to leave lying around
const SETUP_IGNORE = ['admin_password', 'seed', 'game_name'];

$(document).ready(function () {
    $('#use-last-setup').toggle(localStorage.getItem(SETUP_KEY) != null).on('click', restore_setup);
    show_last_draft();
    show_earlier_games();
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
    // and from when the only way to ban was a vote
    if (setup.fields.ban_mode_none === undefined) {
        setup.fields[setup.fields.num_bans > 0 ? 'ban_mode_vote' : 'ban_mode_none'] = true;
        setup.fields.num_bans = Math.max(1, setup.fields.num_bans || 0);
    }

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
    $('#use-last-setup').text(t('Last setup restored')).prop('disabled', true);
}

// ---- no repeats: factions from earlier games are left out ----

const EARLIER_GAMES = 8;
/** Factions that were played, by the id of the draft or event. Only of games that are ticked. */
const played = {};
/** What isn't selected because of that, so it can be selected again */
let repeats = [];

function show_earlier_games() {
    const games = read_history().slice(0, EARLIER_GAMES);
    $('#no-repeats').prop('hidden', !games.length);
    $('#earlier-games').append(games.map((game) => $('<label class="check">').append(
        $('<input type="checkbox" />').on('change', function () {
            toggle_earlier_game(this, game);
        }),
        $('<span>').text(game.name + ' ').append($('<small>').text(new Date(game.opened).toLocaleDateString())),
    )));
}

async function toggle_earlier_game(input, game) {
    $('#repeats-result').removeClass('too-few').text('');

    if (input.checked) {
        input.disabled = true;
        const factions = await played_factions(game).catch(() => null);
        input.disabled = false;
        if (!factions || !factions.length) {
            input.checked = false;
            $('#repeats-result').addClass('too-few').text(factions ? t('Nobody has picked a faction in "%s".', game.name) : t('"%s" can\'t be loaded, maybe it has been deleted.', game.name));
            update_summaries();
            return;
        }
        played[game.id] = factions;
    } else {
        delete played[game.id];
    }

    apply_no_repeats();
    update_summaries();
}

/** Events can have several tables, and all of them count */
async function played_factions(game) {
    const load = async (url) => {
        const response = await fetch(url);
        if (!response.ok) throw new Error(response.status);
        return response.json();
    };
    const drafts = game.type == 'event'
        ? (await load(routes.event_data + encodeURIComponent(game.id))).event.tables.map((table) => table.draft).filter((id) => id)
        : [game.id];
    const loaded = await Promise.all(drafts.map((id) => load(routes.draft_data + encodeURIComponent(id))));

    return loaded.flatMap((data) => Object.values(data.draft.players).map((player) => player.faction)).filter((faction) => faction);
}

function apply_no_repeats() {
    const now = [...new Set(Object.values(played).flat())];
    $('.custom_faction:not(:disabled)').each((_, el) => {
        if (now.includes(el.value)) {
            el.checked = false;
        } else if (repeats.includes(el.value)) {
            el.checked = true;
        }
    });
    repeats = now;
    if (now.length) $('#repeats-result').text(t('Left out: %s', now.sort().map((faction) => t(faction)).join(', ')));
}

/** Checkboxes that are supposed to be checked and disabled at the same time */
function is_fixed(el) {
    return el.id == 'tiles_base' || el.id == 'factions_keleres';
}
