/**
 * Game tracker: shows what the server says about the game, and sends what players do.
 * All rules are in app/Game/GameState.php.
 */
const POLL_VISIBLE = 3000;
const POLL_HIDDEN = 10000;
const PHASES = {strategy: 'Strategy phase', action: 'Action phase', status: 'Status phase', agenda: 'Agenda phase', finished: 'Game over'};
const POLITICS = 3;
const IMPERIAL = 8;

let game = window.game_data;
let received = Date.now();
let poll_timer = null;
let busy = false;
let dialog_player = null;
let was_my_turn = null;
let wake_lock = null;
const page_title = document.title;

const secret = localStorage.getItem('secret_' + window.draft_id) || '';
const admin = localStorage.getItem('admin_' + window.draft_id) || '';
const me = secret ? localStorage.getItem('draft_' + window.draft_id) : null;
const CAN_EDIT = !!(secret || admin);
// the organiser, or a player who is admin of this table
const IS_ADMIN = !!admin || (!!me && window.table_admins.includes(me));

$(document).ready(function () {
    remember_page('draft', window.draft_id, $('h1').first().text());

    $('#start-form').on('submit', function (e) {
        e.preventDefault();
        send(routes.start, {target: $('#target').val(), clock: $('#clock').is(':checked') ? 'on' : ''});
    });
    $('#toggle-all').on('click', function () {
        localStorage.setItem('track_all_' + window.draft_id, tracks_everyone() ? 'off' : 'on');
        render();
    });
    $('#toggle-clock').on('click', () => act(game.clock.paused ? 'resume' : 'pause'));
    $('#toggle-wake-lock').toggle('wakeLock' in navigator).on('click', toggle_wake_lock);
    $('#end-game').on('click', open_finish_dialog);
    $('#start-over').toggle(IS_ADMIN).on('click', function () {
        ask(t('Delete everything that has been entered and start over? This can\'t be undone.'), t('Delete')).then((yes) => yes && send(routes.delete));
    });
    $('#undo').on('click', () => act('undo', {revision: game.revision}));
    $('#player-dialog').on('close', () => dialog_player = null);
    $('dialog .close').on('click', function () {
        $(this).closest('dialog')[0].close();
    });

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState !== 'visible') return;
        poll();
        // the browser turns this off in the background
        if (wake_lock) request_wake_lock();
    });

    render();
    schedule_poll();
    setInterval(render_clocks, 1000);
});

/* ---- Talking to the server ---- */

function schedule_poll() {
    clearTimeout(poll_timer);
    poll_timer = setTimeout(poll, document.visibilityState === 'visible' ? POLL_VISIBLE : POLL_HIDDEN);
}

function poll() {
    clearTimeout(poll_timer);
    $.ajax({url: routes.data, data: {version: game.version || ''}, dataType: 'json', cache: false})
        .done(receive)
        .fail((xhr) => $('#connection').toggleClass('show', xhr.status == 0))
        .always(schedule_poll);
}

function receive(data) {
    $('#connection').removeClass('show');
    if (data.unchanged) return;
    // an answer that was still on its way while something changed
    if (data.started && game.started && data.started_at == game.started_at && data.revision < game.revision) return;

    game = data;
    received = Date.now();
    render();
}

function act(type, parameters = {}) {
    return send(routes.action, {type: type, ...parameters});
}

/** Resolves to whether it worked */
function send(url, data = {}) {
    if (busy) return Promise.resolve(false);
    busy = true;
    $('body').addClass('busy');

    return new Promise((resolve) => {
        $.ajax({type: 'POST', url: url, dataType: 'json', data: {...data, secret: secret, admin: admin || (IS_ADMIN ? secret : '')}})
            .always(function () {
                busy = false;
                $('body').removeClass('busy');
            })
            .done(function (resp) {
                receive(resp);
                resolve(true);
            })
            .fail(function (xhr) {
                const resp = xhr.responseJSON || {};
                if (resp.confirm) {
                    ask(resp.error, t('Yes')).then((yes) => resolve(yes ? send(url, {...data, confirmed: 1}) : false));
                    return;
                }
                if (xhr.status == 409) poll();
                ask(resp.error || t('No connection. Nothing has been saved, so please try again.'));
                resolve(false);
            });
    });
}

/** Resolves to true if the button was pressed. Without a button it's only a message. */
function ask(text, yes = null) {
    const dialog = $('#question-dialog')[0];
    if (dialog.open) dialog.close();
    $('#question').text(text);

    return new Promise((resolve) => {
        $('#question-buttons').empty().append(
            yes ? button(yes, () => dialog.close('yes')) : null,
            button(yes ? t('Cancel') : t('Ok'), () => dialog.close(''), {class: yes ? 'plain' : ''}),
        );
        $(dialog).off('close').on('close', () => resolve(dialog.returnValue == 'yes'));
        dialog.returnValue = '';
        dialog.showModal();
    });
}

/* ---- Helpers ---- */

function el(tag, properties = {}, ...children) {
    const $el = $('<' + tag + '>');
    for (const [key, value] of Object.entries(properties)) {
        if (value === false || value == null) continue;
        if (key == 'click') $el.on('click', value);
        else $el.attr(key, value === true ? '' : value);
    }
    // text nodes, because names could contain html
    children.flat(Infinity).filter((c) => c != null && c !== false && c !== '')
        .forEach((c) => $el.append(c instanceof $ ? c : document.createTextNode(c)));
    return $el;
}

function button(label, click, properties = {}) {
    return el('button', {type: 'button', click: click, ...properties}, label);
}

function player_by_id(id) {
    return game.players.find((p) => p.id == id);
}

/** Everyone clockwise, in the same order the whole game */
function seats() {
    return window.seat_order.map(player_by_id).filter((p) => p);
}

function card(number) {
    return game.cards[number - 1];
}

function join_names(ids) {
    return ids.map((id) => player_by_id(id).name).join(' ' + t('and') + ' ');
}

function faction_icon(player) {
    return player.faction_id
        ? el('img', {src: routes.faction_images + player.faction_id + '.png', alt: ''})
        : null;
}

function tracks_everyone() {
    const choice = localStorage.getItem('track_all_' + window.draft_id);
    return CAN_EDIT && (!me || (choice ? choice == 'on' : IS_ADMIN));
}

function may_change(player_id) {
    return CAN_EDIT && game.phase != 'finished' && (tracks_everyone() || player_id == me);
}

function format_time(seconds) {
    seconds = Math.max(0, Math.floor(seconds));
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor(seconds / 60) % 60;
    const pad = (n) => String(n).padStart(2, '0');
    return (hours ? hours + ':' + pad(minutes) : minutes) + ':' + pad(seconds % 60);
}

function objective_options(objectives) {
    return objectives.map((o) => el('option', {value: o.id}, o.name + ': ' + o.requirement));
}

function option_group(label, objectives) {
    return objectives.length ? el('optgroup', {label: label}, objective_options(objectives)) : null;
}

/** Keeps what someone is choosing or typing while the page is updated */
function keep_inputs(change) {
    const values = {};
    $('#game select[id], #game input[id], dialog select[id], dialog input[id]').each((_, i) => values[i.id] = $(i).val());
    const focus = document.activeElement ? document.activeElement.id : null;
    change();
    Object.entries(values).forEach(([id, value]) => {
        const $input = $(document.getElementById(id));
        if ($input.is('select') && !$input.find('option').toArray().some((o) => o.value == value)) return;
        if ($input.is('input[type=checkbox], input[type=radio]')) return;
        $input.val(value);
    });
    if (focus && document.activeElement.id != focus) $(document.getElementById(focus)).trigger('focus');
}

/* ---- Page ---- */

function render() {
    $('#not-started').toggle(!game.started);
    $('#started').css('display', game.started ? '' : 'none').attr('data-phase', game.phase);
    $('.only-started').toggle(!!game.started);
    $('body').toggleClass('spectator', !CAN_EDIT);

    if (!game.started) {
        if ($('#player-dialog')[0].open) $('#player-dialog')[0].close();
        $('#subtitle').text(t('Game tracker'));
        $('#start-form').toggle(CAN_EDIT);
        $('#claim-first').toggle(!CAN_EDIT);
        return;
    }

    const finished = game.phase == 'finished';
    $('#subtitle').text(finished ? t('Game over') : t('Round %s: %s', game.round, t(PHASES[game.phase].toLowerCase())));
    $('#toggle-all').toggle(!!me && CAN_EDIT && !finished).text(tracks_everyone() ? t('Tracking: everyone') : t('Tracking: only me')).attr('aria-pressed', tracks_everyone());
    $('#toggle-clock').toggle(CAN_EDIT && game.options.clock && !finished).text(game.clock.paused ? t('Start clock') : t('Pause clock'));
    $('#end-game').toggle(CAN_EDIT && !finished);
    $('#spectator-help').toggle(!CAN_EDIT);

    keep_inputs(() => {
        render_verdict();
        render_phase();
        render_players();
        render_objectives();
        render_bar();
        render_log();
        if (dialog_player) render_player_dialog();
    });
    render_clocks();
    update_turn_alert();
}

function render_verdict() {
    const $verdict = $('#verdict').empty().toggle(!!game.verdict);
    if (!game.verdict) return;
    $verdict.append(
        el('p', {}, game.verdict.text),
        CAN_EDIT && game.verdict.now ? button(t('Finish the game'), open_finish_dialog) : null,
    );
}

function render_phase() {
    $('#phase').empty().append({
        strategy: render_strategy_phase,
        action: render_action_phase,
        status: render_status_phase,
        agenda: render_agenda_phase,
        finished: render_finished,
    }[game.phase]());
}

function render_strategy_phase() {
    const next = game.thinking;
    const $select = el('select', {id: 'pick-for'}, seats().filter((p) => !p.eliminated && p.cards.length < game.cards_per_player)
        .map((p) => el('option', {value: p.id}, p.name)));
    // always starts with whoever is next
    if (next) $select.attr('id', 'pick-for-' + next + '-' + game.revision).val(next);

    const naalu = game.zero_token && may_change(game.zero_token);
    return [
        el('h3', {}, t('Strategy cards')),
        tracks_everyone() && next ? el('p', {class: 'line'}, el('label', {for: $select.attr('id')}, t('Give the card to')), $select) : null,
        el('div', {class: 'strategy-cards'}, game.cards.map((c) => strategy_card(c, next, $select))),
        naalu ? el('p', {class: 'line'}, t('The Naalu "0" token is with %s. Gift of Prescience?', player_by_id(game.zero_token).name),
            seats().filter((p) => p.id != game.zero_token && !p.eliminated).map((p) => button(p.name, () => act('set_zero', {player: p.id}), {class: 'plain'}))) : null,
    ];
}

function strategy_card(c, next, $select) {
    const owner = c.player ? player_by_id(c.player) : null;
    const can_pick = !owner && next && may_change(next);
    const can_return = owner && may_change(owner.id);

    return button([
        el('span', {class: 'number'}, c.number),
        el('span', {class: 'name'}, c.name),
        owner ? el('span', {class: 'owner'}, faction_icon(owner), owner.name) : null,
        c.trade_goods && !owner ? el('span', {class: 'trade-goods'}, c.trade_goods > 1 ? t('+%s trade goods', c.trade_goods) : t('+1 trade good')) : null,
    ], function () {
        if (can_pick) {
            act('pick_card', {card: c.number, player: tracks_everyone() ? $select.val() : me});
        } else {
            ask(t('%s gives back %s?', owner.name, c.name), t('Give back')).then((yes) => yes && act('return_card', {card: c.number}));
        }
    }, {class: 'strategy-card card-' + c.number + (owner ? ' taken' : ''), disabled: !can_pick && !can_return});
}

function render_action_phase() {
    const current = player_by_id(game.thinking);
    if (!current || !may_change(current.id)) return [];

    const has_played = (number) => card(number).played && card(number).player == current.id;
    const custodians = game.tokens.find((t) => t.id == 'custodians');
    return [
        has_played(POLITICS) ? el('p', {class: 'line'}, el('strong', {}, t('Politics') + ':'), t('who is the new speaker?'),
            seats().filter((p) => !p.eliminated && p.id != game.speaker)
                .map((p) => button(p.name, () => act('set_speaker', {player: p.id}), {class: 'plain'}))) : null,
        has_played(IMPERIAL) ? el('p', {class: 'line'}, el('strong', {}, t('Imperial') + ':'), t('score a public objective below. If they control Mecatol Rex:'),
            button(t('+1 point'), () => act('points', {player: current.id, amount: 1, note: 'Imperial: Mecatol Rex'}), {class: 'plain'})) : null,
        !custodians.player ? el('p', {class: 'line'}, t('The custodians are still on Mecatol Rex.'),
            button(t('%s took the token (+1)', current.name), () => act('token', {token: 'custodians', player: current.id}), {class: 'plain'})) : null,
    ];
}

function render_status_phase() {
    const civilized = game.options.galactic_events.includes('civilized_society');
    return [
        el('h3', {}, t('Status phase')),
        el('ol', {class: 'steps'},
            el('li', {}, civilized ? t('Score any number of public objectives and up to 1 secret objective each') : t('Score up to 1 public and 1 secret objective each, in initiative order')),
            civilized ? null : el('li', {class: game.needs_objective ? 'open' : ''}, game.needs_objective ? t('Reveal a public objective and add it to the list below') : t('Reveal a public objective')),
            el('li', {}, t('Draw 1 action card')),
            el('li', {}, t('Take your command tokens off the board')),
            el('li', {}, t('Gain 2 command tokens and redistribute')),
            el('li', {}, t('Ready cards and repair units')),
            el('li', {}, t('Return the strategy cards')),
        ),
    ];
}

function render_agenda_phase() {
    const voters = game.players.filter((p) => !p.eliminated);
    return [
        el('h3', {}, t('Agenda phase')),
        el('p', {}, t('Vote on two agendas in this order: %s. Then ready all planets.', voters.map((p) => p.name).join(', '))),
    ];
}

function render_finished() {
    const rounds = game.round == 1 ? t('After 1 round') : t('After %s rounds', game.round);
    return [
        el('h3', {id: 'winner'}, t('%s won!', join_names(game.winners))),
        el('p', {}, rounds + (game.options.clock ? ' ' + t('and %s hours of playing time', format_time(game.clock.total)) : '') + '.'),
    ];
}

function render_players() {
    $('#players').empty().append(game.players.map(function (p) {
        const is_thinking = game.thinking == p.id;
        return el('div', {class: 'game-player' + (is_thinking ? ' current' : '') + ((p.passed && game.phase == 'action') || p.eliminated ? ' out' : '') + (p.id == me ? ' me' : ''), 'data-player': p.id},
            el('div', {class: 'who'}, faction_icon(p), el('div', {}, el('strong', {}, p.name), el('small', {}, t(p.faction) + (p.team ? ', ' + t('team %s', p.team) : '')))),
            el('div', {class: 'points', title: t('Victory points')}, el('strong', {}, p.points), el('small', {}, ' / ' + game.options.target)),
            el('div', {class: 'badges'},
                game.speaker == p.id ? el('span', {class: 'badge speaker'}, t('Speaker')) : null,
                game.zero_token == p.id ? el('span', {class: 'badge'}, t('0 token')) : null,
                p.cards.map((number) => el('span', {class: 'badge card-' + number + (card(number).played ? ' played' : ''), title: card(number).played ? t('Already played') : null}, number + ' ' + card(number).name)),
                p.passed && game.phase == 'action' ? el('span', {class: 'badge'}, t('Passed')) : null,
                p.eliminated ? el('span', {class: 'badge'}, t('Eliminated')) : null,
                game.winners.includes(p.id) ? el('span', {class: 'badge speaker'}, t('Winner')) : null,
            ),
            el('div', {class: 'player-footer'},
                game.options.clock ? el('small', {class: 'player-clock', 'data-player': p.id, title: t('Thinking time')}) : null,
                el('small', {}, p.secrets == 1 ? t('1 secret') : t('%s secrets', p.secrets)),
                button(may_change(p.id) && !p.eliminated ? t('Points') : t('Details'), () => open_player_dialog(p.id), {class: 'small'}),
            ),
        );
    }));
}

function render_objectives() {
    const revealed = game.objectives.map((o) => o.id);
    const missing = game.round == 1 && game.phase != 'status' && revealed.length < 2;

    $('#objectives').empty().append(game.objectives.map((o) => el('div', {class: 'objective stage-' + (o.stage || 'secret'), 'data-objective': o.id},
        el('div', {class: 'objective-name'},
            el('strong', {}, o.name, o.stage ? '' : ' (' + t('was secret') + ')'),
            el('small', {}, o.requirement),
        ),
        el('div', {class: 'objective-points'}, o.points),
        el('div', {class: 'scored-by'}, seats().map(function (p) {
            const scored = o.scored.includes(p.id);
            return button([faction_icon(p) || p.name, scored ? el('span', {class: 'check'}, '✓') : null], function () {
                if (scored) {
                    ask(t('Remove %s from %s?', o.name, p.name), t('Remove')).then((yes) => yes && act('unscore', {player: p.id, objective: o.id}));
                } else {
                    act('score', {player: p.id, objective: o.id});
                }
            }, {
                class: 'score' + (scored ? ' scored' : ''),
                title: scored ? t('%s scored this', p.name) : p.name,
                'aria-label': p.name + ': ' + (scored ? t('scored') : t('not scored')),
                'aria-pressed': scored ? 'true' : 'false',
                disabled: !may_change(p.id) || p.eliminated,
            });
        })),
        tracks_everyone() && game.phase != 'finished' && !o.scored.length
            ? button('×', () => act('hide', {objective: o.id}), {class: 'plain hide-objective', title: t('Remove'), 'aria-label': t('Remove %s', o.name)}) : null,
    )));

    $('#objective-help').toggle(!game.objectives.length || missing)
        .text(!missing ? t('No objectives yet.') : game.options.galactic_events.includes('civilized_society')
            ? t('Add the ten objectives that are revealed during setup.') : t('Add the two objectives that are revealed during setup.'));

    const can_add = CAN_EDIT && game.phase != 'finished';
    const hidden = (stage) => window.objectives.filter((o) => o.stage == stage && !revealed.includes(o.id));
    const stage_2_next = game.objectives.filter((o) => o.stage == 1).length >= 5;
    const groups = [option_group(t('Stage 1'), hidden(1)), option_group(t('Stage 2'), hidden(2))];
    $('#add-objective').empty().toggle(can_add).toggleClass('open', game.needs_objective).append(
        el('select', {id: 'new-objective', 'aria-label': t('Public objective')},
            el('option', {value: ''}, t('Add a public objective...')),
            stage_2_next ? groups.reverse() : groups,
            option_group(t('Secret objective that became public'), hidden(null)),
        ),
        button(t('Add'), () => {
            if ($('#new-objective').val()) act('reveal', {objective: $('#new-objective').val()});
        }),
    );
}

/** Always visible at the bottom: whose turn it is and the most important buttons */
function render_bar() {
    const current = game.thinking ? player_by_id(game.thinking) : null;
    const mine = !!current && current.id == me;
    // names are bold, wherever they are in the sentence
    const sentence = (text, name) => t(text).split('%s').flatMap((part, i) => i ? [el('strong', {}, name), part] : [part]);
    const next_phase = (label) => CAN_EDIT ? button(label, () => act('next_phase', {phase: game.phase, round: game.round}), {id: 'next-phase'}) : null;
    let text = [];
    let buttons = [];

    if (game.phase == 'strategy') {
        text = current
            ? (mine ? sentence('%s choose a strategy card', t('You')) : sentence('%s chooses a strategy card', current.name))
            : [t('Everyone has a strategy card')];
        if (!current) buttons = [next_phase(t('Start the action phase'))];
    } else if (game.phase == 'action') {
        text = mine ? sentence('It\'s %s turn', t('your')) : sentence('It\'s %s turn|of someone else', t('%s\'s', current.name));
        if (may_change(current.id)) {
            buttons = [
                ...current.cards.filter((number) => !card(number).played)
                    .map((number) => button(t('Play %s', card(number).name), () => act('play_card', {card: number}), {class: 'card-' + number})),
                button(t('End turn'), () => act('end_turn', {player: current.id, turn: game.turn}), {id: 'end-turn'}),
                button(t('Pass'), () => act('pass', {player: current.id, turn: game.turn}), {id: 'pass', class: 'plain'}),
            ];
        }
    } else if (game.phase == 'status') {
        text = [game.needs_objective ? t('Score objectives and reveal a new one') : t('Score objectives')];
        buttons = [next_phase(game.agenda_is_next ? t('Start the agenda phase') : t('Start round %s', game.round + 1))];
    } else if (game.phase == 'agenda') {
        text = [t('Agenda phase')];
        buttons = [next_phase(t('Start round %s', game.round + 1))];
    } else {
        text = sentence('%s won', join_names(game.winners));
    }

    $('#bar').toggleClass('mine', mine);
    $('#bar-text').empty().append(el('span', {}, text), current && game.options.clock ? el('span', {id: 'turn-clock'}) : null);
    $('#bar-buttons').empty().append(buttons.filter((b) => b));

    const last = game.log[game.log.length - 1];
    $('#last-action').text(last ? t('Last: %s', last.text) : '');
    $('#undo').toggle(CAN_EDIT && !!last);
}

function render_log() {
    $('#log-entries').empty().append(game.log.slice().reverse().map((entry) => el('li', {},
        el('small', {}, new Date(entry.at * 1000).toLocaleTimeString([], {hour: '2-digit', minute: '2-digit'})),
        el('span', {}, entry.text, el('small', {}, ' ' + t('by %s', entry.by))),
    )));
}

function render_clocks() {
    if (!game.started || !game.options.clock) return;
    const elapsed = game.clock.paused ? 0 : (Date.now() - received) / 1000;

    $('#turn-clock').text(format_time(game.clock.turn + elapsed) + (game.clock.paused ? ' (' + t('paused') + ')' : ''));
    $('.player-clock').each((_, clock) => {
        const id = $(clock).data('player');
        $(clock).text('⏱ ' + format_time(player_by_id(id).seconds + (id == game.thinking ? elapsed : 0)));
    });
    $('#total-clock').text(t('Playing time: %s', format_time(game.clock.total + elapsed)));
}

function update_turn_alert() {
    const is_my_turn = !!me && game.thinking == me;
    document.title = (is_my_turn ? '▶ ' + t('Your turn!') + ' | ' : '') + page_title;
    if (is_my_turn && was_my_turn === false) {
        if (sound_is_on()) play_turn_sound();
        if (navigator.vibrate) navigator.vibrate([200, 100, 200]);
    }
    was_my_turn = is_my_turn;
}

/* ---- Points and corrections of one player ---- */

function open_player_dialog(id) {
    dialog_player = id;
    $('#player-dialog-content').empty();
    render_player_dialog();
    $('#player-dialog')[0].showModal();
}

function render_player_dialog() {
    const p = player_by_id(dialog_player);
    const editable = may_change(p.id) && !p.eliminated;

    $('#player-dialog-content').empty().append(
        el('h3', {}, faction_icon(p), p.name + ': ' + (p.points == 1 ? t('1 point') : t('%s points', p.points))),
        p.points_from.length
            ? el('ul', {class: 'points-from'}, p.points_from.map((source) => el('li', {},
                el('span', {}, source.label),
                el('strong', {}, (source.points > 0 ? '+' : '') + source.points),
                editable ? button(t('Remove'), () => act(source.undo.type, source.undo), {class: 'small plain'}) : null,
            )))
            : el('p', {}, t('No points yet.')),
        editable ? point_controls(p) : null,
        editable && tracks_everyone() ? correction_controls(p) : null,
    );
}

function point_controls(p) {
    const taken = new Set([...game.objectives.map((o) => o.id), ...game.players.flatMap((other) => other.points_from.map((s) => s.undo.objective))]);
    const secrets = window.objectives.filter((o) => !o.stage && !taken.has(o.id));
    const phases = ['action', 'status', 'agenda'].sort((a, b) => (b == game.phase) - (a == game.phase));
    const givers = seats().filter((other) => other.id != p.id && !other.eliminated && !game.supports[other.id]);
    const tokens = game.tokens.filter((t) => t.player != p.id && !(t.player && ['custodians', 'orthodoxy'].includes(t.id)));

    return [
        el('h4', {}, t('Add points')),
        el('div', {class: 'line'},
            el('select', {id: 'secret-objective', 'aria-label': t('Secret objective')},
                el('option', {value: ''}, t('Secret objective...')),
                phases.map((phase) => option_group(t(PHASES[phase]), secrets.filter((o) => o.phase == phase)))),
            button(t('Score'), () => $('#secret-objective').val() && act('score', {player: p.id, objective: $('#secret-objective').val()}), {id: 'score-secret'}),
        ),
        givers.length ? el('div', {class: 'line'},
            el('select', {id: 'support-from', 'aria-label': t('Support for the Throne')},
                el('option', {value: ''}, t('Support for the Throne from...')),
                givers.map((other) => el('option', {value: other.id}, other.name))),
            button(t('Add'), () => $('#support-from').val() && act('support', {from: $('#support-from').val(), player: p.id}), {id: 'add-support'}),
        ) : null,
        el('div', {class: 'line'}, tokens.map((t) => button('+1 ' + t.name, () => act('token', {token: t.id, player: p.id}), {class: 'plain'}))),
        el('div', {class: 'line'},
            el('select', {id: 'other-amount', 'aria-label': t('Points')}, [1, 2, -1, -2].map((n) => el('option', {value: n}, (n > 0 ? '+' : '') + n))),
            el('input', {id: 'other-note', type: 'text', maxlength: 60, list: 'point-reasons', placeholder: t('Reason, e.g. agenda'), 'aria-label': t('Reason')}),
            button(t('Add'), () => act('points', {player: p.id, amount: $('#other-amount').val(), note: $('#other-note').val()})
                .then((ok) => ok && $('#other-note').val('')), {id: 'add-other'}),
        ),
    ];
}

function correction_controls(p) {
    return [
        el('h4', {}, t('Corrections')),
        el('div', {class: 'line'},
            game.speaker != p.id ? button(t('Make speaker'), () => act('set_speaker', {player: p.id}), {class: 'plain'}) : null,
            game.phase == 'action' && game.thinking != p.id ? button(p.passed ? t('Take back their pass') : t('Make it their turn'), () => act('set_turn', {player: p.id}), {class: 'plain'}) : null,
            game.phase == 'action' ? p.cards.filter((number) => card(number).played)
                .map((number) => button(t('%s not played', card(number).name), () => act('ready_card', {card: number}), {class: 'plain'})) : null,
            button(t('Eliminated'), () => act('eliminate', {player: p.id}), {class: 'plain'}),
        ),
    ];
}

/* ---- End of the game ---- */

function open_finish_dialog() {
    const suggested = game.verdict && game.verdict.now ? game.verdict.winners : [];
    const $select = el('select', {id: 'finish-winner', 'aria-label': t('Winner')},
        suggested.length ? null : el('option', {value: ''}, t('Choose...')),
        game.groups.map((ids) => el('option', {value: ids[0]}, join_names(ids))));
    if (suggested.length) $select.val(game.groups.find((ids) => ids.includes(suggested[0]))[0]);

    $('#finish-content').empty().append(
        el('p', {class: 'line'}, el('label', {for: 'finish-winner'}, t('Who won?')), $select),
        button(t('Finish the game'), function () {
            if (!$select.val()) return;
            $('#finish-dialog')[0].close();
            act('finish', {winners: [$select.val()]});
        }, {id: 'finish-game'}),
    );
    $('#finish-dialog')[0].showModal();
}

/* ---- Keep the screen on, for a tablet in the middle of the table ---- */

function toggle_wake_lock() {
    if (wake_lock) {
        wake_lock.release();
        wake_lock = null;
        render_wake_lock();
    } else {
        request_wake_lock();
    }
}

function request_wake_lock() {
    navigator.wakeLock.request('screen').then(function (lock) {
        wake_lock = lock;
        render_wake_lock();
    }).catch(() => ask(t('This browser doesn\'t allow keeping the screen on.')));
}

function render_wake_lock() {
    $('#toggle-wake-lock').text(wake_lock ? t('Screen stays on') : t('Keep screen on')).attr('aria-pressed', !!wake_lock);
}
