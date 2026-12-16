let alliance_mode = false;

const EDITIONS = {
    BASEGAME: {
        id: 'BaseGame'
    },
    POK: {
        id: 'PoK'
    },
    TE: {
        id: 'TE'
    },
    DS: {
        id: 'DS'
    },
    DSPLUS: {
        id: 'DSPlus'
    },
};

$(document).ready(function () {
    $('input[data-toggle-expansion]').each((_, el) => {
        toggleExpansion($(el));
    }).on('change', (e) => {
        toggleExpansion($(e.currentTarget))
    });

    $('#select-all').on('click', function (e) {
        e.preventDefault();
        $('.custom_faction:not(:disabled)').prop('checked', true);
    });
    $('#deselect-all').on('click', function (e) {
        e.preventDefault();
        $('.custom_faction').prop('checked', false);
    });

    $('.stepper [data-step]').on('click', function () {
        const input = $(this).siblings('input')[0];
        // also respects the step of alliance mode
        $(this).data('step') > 0 ? input.stepUp() : input.stepDown();
        $(input).trigger('change');
    });

    $('input[name="amount"]').on('change', function () {
        update_amounts();
        if (this.value == 'custom') open_fold('#fold-slices').find('#num_slices').trigger('focus');
    });
    $('#num_slices, #num_factions').on('change', () => $('#amount_custom').prop('checked', true));
    $('input[name^="tileSets"], input[name^="factionSets"], input[data-toggle-expansion]').on('change', update_amounts);

    // whatever was changed, and whatever that changed
    $('#generate-form').on('change input click', () => setTimeout(update_summaries));

    $('#generate-form').on('submit', function (e) {
        e.preventDefault();
        $('#error').hide();

        const invalid = this.querySelector(':invalid:not(fieldset)');
        if (invalid) {
            // browsers can't show what's wrong if it's folded away
            open_fold($(invalid).parents('details'));
            invalid.reportValidity();
            return;
        }

        loading();

        let formData = new FormData();
        let values = $('#generate-form').serializeArray();

        // selecting every faction is the same as not having a preference
        if (!$('.custom_faction:not(:disabled):not(:checked)').length) {
            values = values.filter((v) => v.name != 'custom_factions[]');
        }

        for (let i = 0; i < values.length; i++) {
            formData.append(values[i].name, values[i].value);
        }

        // @todo json body
        const request = new XMLHttpRequest();
        request.open("POST", routes.generate);
        request.onreadystatechange = function () {
            if (request.readyState != 4) return;

            let data = JSON.parse(request.responseText);

            if (data.error) {
                $('#error').show().text(data.error);
                loading(false);
            } else if (data.event) {
                save_setup();
                localStorage.setItem('event_admin_' + data.event, data.admin);
                window.location.href = "e/" + data.event;
            } else if (request.status == 200) {
                save_setup();
                localStorage.setItem('admin_' + data.id, data.admin);
                window.location.href = "d/" + data.id + '?fresh=1';
            }
            // alert("Success: " + r.responseText);
        };
        request.send(formData);

    });

    $("#alliance_toggle").on('change', update_alliance_mode);

    $("input[name='alliance_teams']").on('change', update_alliance_teams);

    $('.set-events').on('click', function (e) {
        e.preventDefault();
        $('.galactic-event select').val($(this).data('value'));
    });

    $('.draft-faction').on('change', update_custom_factions);

    $('#choose_admins').on('change', update_admin_options);
    $('#all-admins').on('click', function (e) {
        e.preventDefault();
        $('.player:lt(' + $('#num_players').val() + ') .is-admin input').prop('checked', true);
    });

    $('#num_tables').on('change', update_player_count);
    $('input[name="ban_mode"], input[name="vote_scope"]').on('change', () => {
        update_vote_options();
        update_amounts();
    });
    $('#num_bans').on('change input', update_amounts);

    update_alliance_mode();
    init_player_count();
    update_summaries();
});

const MAX_PLAYERS_PER_TABLE = 8;

/** How many slices and factions there are to choose from for each player, on top of one for everyone */
const AMOUNTS = {
    recommended: {slices: 1, factions: 3},
    more: {slices: 2, factions: 5},
    less: {slices: 0, factions: 1},
};
// with more than this, the limits for the values of a slice have to be changed as well
const MAX_SLICES = 9;
const MAX_SLICES_BASE_GAME = 5;
const LEGENDARY_PLANETS = {PoK: 2, TE: 5, DSPlus: 5};

function players_per_table() {
    return Math.ceil((parseInt($('#num_players').val()) || 3) / number_of_tables());
}

function ban_mode() {
    return $('input[name="ban_mode"]:checked').val();
}

/** The group decides together, otherwise everyone has their own bans */
function is_ban_vote() {
    return ['vote', 'weighted'].includes(ban_mode());
}

function bans_per_table() {
    return number_of_tables() > 1 && $('input[name="vote_scope"]:checked').val() == 'table';
}

/** How many factions are banned at most. They are among the ones that are drawn. */
function number_of_bans() {
    if (ban_mode() == 'none') return 0;

    const bans = Math.max(0, parseInt($('#num_bans').val()) || 0);
    if (is_ban_vote()) return bans;

    return bans * (bans_per_table() ? players_per_table() : parseInt($('#num_players').val()) || 3);
}

function only_base_game_tiles() {
    return !$('.draft-tiles:checked:not(#tiles_base)').length;
}

function amounts_for(choice) {
    const players = players_per_table();
    const max_slices = only_base_game_tiles() ? MAX_SLICES_BASE_GAME : MAX_SLICES;
    const factions = $('.custom_faction:not(:disabled)').length - number_of_bans();

    return {
        slices: Math.max(players, Math.min(max_slices, players + AMOUNTS[choice].slices)),
        factions: Math.max(players, Math.min(factions, players + AMOUNTS[choice].factions)),
    };
}

/** Fills in how many slices and factions there are, unless someone chose their own numbers */
function update_amounts() {
    for (const choice in AMOUNTS) {
        const amounts = amounts_for(choice);
        $('#amount_' + choice).parent().find('small').text(t('%s slices, %s factions', amounts.slices, amounts.factions));
    }

    const choice = $('input[name="amount"]:checked').val();
    if (AMOUNTS[choice]) {
        $('#num_slices').val(amounts_for(choice).slices);
        $('#num_factions').val(amounts_for(choice).factions + number_of_bans());
    }

    // there are none in the base game
    const legendaries = $('.draft-tiles:checked').toArray()
        .reduce((sum, el) => sum + (LEGENDARY_PLANETS[el.name.slice(9, -1)] || 0), 0);
    const $legendaries = $('#min_legendaries').attr('max', legendaries);
    if ($legendaries.val() > legendaries) {
        $legendaries.data('wanted', $legendaries.val()).val(legendaries);
    } else if ($legendaries.data('wanted') && legendaries > $legendaries.val()) {
        $legendaries.val(Math.min(legendaries, $legendaries.data('wanted'))).removeData('wanted');
    }
}

function open_fold(fold) {
    return $(fold).prop('open', true);
}

/** What's in the folded parts, so you only have to open them to change something */
function update_summaries() {
    const is_on = (id) => $(id).is(':checked');
    const count = (n, one, many) => n == 1 ? t(one) : t(many, n);
    const label = (input) => $(input).parent().text().trim();
    const bans = number_of_bans();
    const drawn_factions = parseInt($('#num_factions').val()) || 0;
    const left_factions = Math.max(0, drawn_factions - bans);
    const several = number_of_tables() > 1;
    const events = (value) => $('.galactic-event select').filter((_, el) => el.value == value).length;
    const drawn = Math.min(parseInt($('#num_random_events').val()) || 0, events('accepted'));
    const left_out = $('.custom_faction:not(:disabled):not(:checked)').length;
    const slices = $('#custom_slices').val().trim() ? t('your own slices') : count($('#num_slices').val(), '1 slice', '%s slices');
    const factions = count($('#num_factions').val(), '1 faction', '%s factions');

    const summaries = {
        bans: (bans ? {
            vote: t('Vote to ban %s of %s factions', bans, drawn_factions),
            weighted: t('Vote with points to ban %s of %s factions', bans, drawn_factions),
            turns: t('Everyone bans %s, in turns', $('#num_bans').val()),
            secret: t('Everyone bans %s, in secret', $('#num_bans').val()),
        }[ban_mode()] + (bans_per_table() ? ', ' + t('per table') : '') : t('No bans'))
            + ($('#earlier-games input:checked').length ? ', ' + t('no repeats') : ''),
        events: [
            events('forced') ? t('%s forced', events('forced')) : '',
            drawn ? t('%s drawn from %s', drawn, events('accepted')) : '',
        ].filter((text) => text).join(', ') || t('None'),
        alliance: alliance_mode
            ? t('Teams of two') + ($('input[name="alliance_teams"]:checked').val() == 'random' ? ', ' + t('random') : '')
            : t('Off'),
        slices: slices + (only_base_game_tiles() ? ', ' + t('base game tiles') : ', ' + count($('#min_legendaries').val() || 0, 'at least 1 legendary planet', 'at least %s legendary planets')),
        factions: factions + (bans ? ' ' + t('before the bans') : '') + ', ' + (left_out ? t('%s left out', left_out) : t('out of %s', $('.custom_faction:not(:disabled)').length)),
        more: [
            $('#game_name').val().trim() || t('Random name'),
            $('#admin_password').val().trim() ? t('own password') : '',
            is_on('#show_timer') ? t('timer') : '',
            $('#seed').val() ? t('seed') : '',
        ].filter((text) => text).join(', '),
    };
    show_ban_result(drawn_factions, bans, left_factions);
    for (const id in summaries) {
        $('#fold-' + id + ' .fold-summary').first().text(summaries[id]);
    }

    $('#setup-summary').text(
        t('%s players', $('#num_players').val()) + (several ? ' ' + t('at %s tables', number_of_tables()) : '') + ' · ' + slices + ' · ' + factions
        + (bans ? ', ' + (is_ban_vote() ? t('%s of them banned', bans) : t('up to %s of them banned', bans)) : '')
    );
}

function show_ban_result(drawn, bans, left) {
    const players = players_per_table();
    const enough = left >= players;
    // two players can ban the same faction
    const exact = is_ban_vote();
    const banned = exact ? bans : t('up to %s', bans);

    $('#including-bans').text(!bans ? '' : bans == 1 ? t('This includes %s that gets banned.', banned) : t('This includes %s that get banned.', banned));
    $('#ban-result').toggle(bans > 0).toggleClass('too-few', !enough).text(
        enough
            ? (bans == 1 ? t('%s factions are drawn, %s gets banned, %s are left for %s players.', drawn, banned, exact ? left : t('at least %s', left), players)
                : t('%s factions are drawn, %s get banned, %s are left for %s players.', drawn, banned, exact ? left : t('at least %s', left), players))
            : (left == 1 ? t('Only 1 faction is left for %s players.', players) : t('Only %s factions are left for %s players.', left, players))
                + ' ' + t('Draw more factions, or ban fewer.')
    );

    const selected = $('.custom_faction:not(:disabled):checked').length;
    const missing = selected > 0 && selected < drawn && $('.custom_faction:not(:disabled)').length > selected;
    $('#too-few-factions').toggle(missing)
        .text(t('Only %s of the %s factions are selected, so the others are added at random. That can be ones you left out.', selected, drawn));
}

function number_of_tables() {
    return Math.max(1, Math.min(20, parseInt($('#num_tables').val()) || 1));
}

function update_table_options(numPlayers) {
    const tables = number_of_tables();
    let help = '';

    if (tables > 1) {
        help = numPlayers % tables == 0
            ? t('%s players per table. All tables get the same slices and factions, but draft separately.', numPlayers / tables)
            : t('%s players can\'t be divided evenly over %s tables.', numPlayers, tables);
    }

    $('#num_tables').val(tables);
    $('#table_help').text(help);
    $('.multiple_tables_only').toggle(tables > 1);
    update_vote_options();
}

function update_vote_options() {
    const multipleTables = number_of_tables() > 1;
    const canDivide = multipleTables && $('input[name="vote_scope"]:checked').val() == 'shared';

    const banning = ban_mode() != 'none';
    $('.ban-options').toggle(banning);
    // otherwise it would have to be filled in while it can't be seen
    $('#num_bans').prop('disabled', !banning);
    $('label[for="num_bans"]').text(is_ban_vote() ? t('Number of factions to ban') : t('Bans for each player'));
    $('.tie_break_options').toggle(is_ban_vote());
    $('.only-vote').toggle(ban_mode() != 'weighted');
    $('.only-weighted').toggle(ban_mode() == 'weighted');
    $('.vote_scope_options').toggle(multipleTables);

    // always visible, but dividing factions is only possible if several tables vote together
    $('input[name="tie_break"]:not([value="backup"])')
        .prop('disabled', !canDivide)
        .parent().toggleClass('disabled', !canDivide);
    if (!canDivide) $('input[name="tie_break"][value="backup"]').prop('checked', true);
    $('#tie_break_note').toggle(!canDivide);
}

/** Factions can only be selected if their set is. Once a set is enabled, all of its factions are selected. */
function update_custom_factions() {
    $('.factions label[data-expansion]').each((_, el) => {
        const set = $(el).data('expansion');
        const $set = set == 'keleres' ? $('#factions_keleres') : $('input[name="factionSets[' + set + ']"]');
        const $faction = $(el).find('input');

        if ($faction.prop('disabled') == $set.is(':checked')) {
            $faction.prop('disabled', !$set.is(':checked')).prop('checked', $set.is(':checked'));
        }
        $(el).toggleClass('disabled', !$set.is(':checked'));
    });
    if (window.apply_no_repeats) apply_no_repeats();
}

/** There are 8 inputs on the page, add more (in pairs, because of the alliance teams) for extra tables */
function add_player_inputs(numPlayers) {
    while ($('.players_inputs .player').length < numPlayers) {
        const teamNumber = $('.players_inputs .alliance_team').length + 1;
        const $team = $('<div class="alliance_team">').addClass('team_' + 'abcd'[(teamNumber - 1) % 4]);

        $('<p class="team_label">').text(t('Team %s', teamNumber)).appendTo($team);
        for (let i = 0; i < 2; i++) {
            const number = $('.players_inputs .player').length + i + 1;
            $team.append($('<div class="player">').append($('<input type="text" name="player[]" autocomplete="off" maxlength="60" />')
                .attr({placeholder: t('Player %s', number), 'aria-label': t('Name of player %s', number)})));
        }
        $('.players_inputs').append($team);
    }

    $('.players_inputs .player').each((i, el) => {
        if ($(el).find('.is-admin').length) return;
        // the value is the position in the list, because names can still change
        $(el).append($('<label class="check is-admin">').append($('<input type="checkbox" name="table_admins[]" />').val(i), ' ' + t('Admin')));
    });
}

function update_admin_options() {
    const choosing = $('#choose_admins').is(':checked');
    $('#admins_help').toggle(choosing);
    $('.players_inputs').toggleClass('choosing-admins', choosing);
}

function toggleExpansion($checkbox) {
    const expansion = $checkbox.data('toggle-expansion');
    $checkbox.is(':checked') ? enableExpansion(expansion) : disableExpansion(expansion);
}

function enableExpansion(expansion) {
    $('[data-expansion="' + expansion + '"]')
        .prop('disabled', false)
        .removeClass('disabled');
    $('.check[data-expansion="' + expansion + '"] input').each((_, el) => {
        $checkbox = $(el);
        $checkbox.prop('disabled', false)
        $checkbox.prop('checked', $checkbox.hasClass('auto-enable'))
    });

    if (expansion == 'PoK') {
        toggleDiscordantAvailability(true);
    }

    toggleKeleres();
}

function toggleKeleres() {
    const POKIsEnabled = $('[data-toggle-expansion="PoK"]').is(':checked');
    const TEIsEnabled = $('[data-toggle-expansion="TE"]').is(':checked');

    let keleresIsAllowed = false;
    let keleresIsRequired = false;

    if (TEIsEnabled) {
        // keleres is checked and disabled
        $('[data-set="keleres"]')
            .prop('disabled', true)
            .prop('checked', true)
            .parent().addClass('disabled')
    } else {
        if (POKIsEnabled) {
            // keleres is optional and enabled
            $('[data-set="keleres"]')
                .prop('disabled', false)
                .parent().removeClass('disabled')
        } else {
            // keleres is unavailable and disabled
            $('[data-set="keleres"]')
                .prop('disabled', true)
                .prop('checked', false)
                .parent().addClass('disabled')
        }
    }

    if (keleresIsRequired) {
        $('[data-set="keleres"]')
            .prop('disabled', true)
            .prop('checked', true)
            .parent().addClass('disabled')
    }

    update_custom_factions();
}

function toggleDiscordantAvailability(pokIsEnabled) {

    if (pokIsEnabled) {
        $('[data-toggle-expansion="DS"]').prop('disabled', false).parent().removeClass('disabled');
        $('[data-toggle-expansion="DSPlus"]').prop('disabled', false).parent().removeClass('disabled');
    } else {
        $('[data-toggle-expansion="DS"]').prop('disabled', true).parent().addClass('disabled');
        $('[data-toggle-expansion="DSPlus"]').prop('disabled', true).parent().addClass('disabled');
        disableExpansion('DS');
        disableExpansion('DSPlus');
    }
}

function disableExpansion(expansion) {
    $('[data-expansion="' + expansion + '"]')
        .prop('disabled', true)
        .addClass('disabled');
    $('.check[data-expansion="' + expansion + '"] input').each((_, el) => {
        $checkbox = $(el);
        $checkbox.prop('disabled', true)
        $checkbox.prop('checked', false)
    });

    if (expansion == 'PoK') {
        toggleDiscordantAvailability(false);
    }

    toggleKeleres();
}

function update_alliance_mode() {
    alliance_mode = $('#alliance_toggle').is(':checked');

    if (alliance_mode) {
        var numPlayers = $("#num_players").val();
        if (numPlayers % 2 == 1) {
            $("#num_players").val(parseInt(numPlayers) + 1).trigger('change');
        }
        $("#num_players").attr("step", 2).attr("min", 4);
        $(".alliance_only input").prop("disabled", false);
        $(".alliance_only").show();
        $(".players_inputs").addClass("alliance_on");
        update_alliance_teams();
        init_player_count();
    }
    else {
        $("#num_players").attr("min", 3).attr("step", 1);
        $(".alliance_only input").prop("disabled", true);
        $(".alliance_only").hide();
        $(".players_inputs").removeClass("alliance_on");
    }

}

function update_alliance_teams() {
    $(".players_inputs").toggleClass("alliance_preset_teams", $('input[name="alliance_teams"]:checked').val() == "preset");
}


function loading(loading = true) {
    if (loading) {
        $('body').addClass('loading');
    } else {
        $('body').removeClass('loading');
    }
}

function init_player_count() {
    $('#num_players').on('change', update_player_count);
    update_player_count();
}

function update_player_count() {
    const maxPlayers = MAX_PLAYERS_PER_TABLE * number_of_tables();
    let numPlayers = parseInt($('#num_players').val()) || 3;

    add_player_inputs(Math.min(maxPlayers, numPlayers));
    $('.player').show();
    $('#even_player_number_error').hide();

    if(alliance_mode) {
        // validate
        if(numPlayers % 2 != 0) {
            $('#even_player_number_error').show();
            $('.alliance_team').hide();
        } else {
            $('.alliance_team').show();
            $('.alliance_team:gt(' + (Math.ceil(numPlayers / 2) - 1) + ')').hide();
        }
    }

    numPlayers = Math.max(3, Math.min(maxPlayers, numPlayers));
    $('#num_players').attr('max', maxPlayers).val(numPlayers);
    update_table_options(numPlayers);
    const $unused = $('.player:gt(' + (numPlayers - 1) + ')').hide();
    $unused.find('input[type=text]').val('');
    $unused.find('input[type=checkbox]').prop('checked', false);
    update_admin_options();
    update_amounts();
}
