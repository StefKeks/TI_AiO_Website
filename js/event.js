const POLL_INTERVAL = 5000;

const TIE_EXPLANATIONS = {
    backup: t('settled by backup votes'),
    ranking: t('settled by how high they were ranked'),
    random: t('a complete tie, settled by a random draw'),
    split: t('divided over the tables'),
    backup_split: t('still tied after the backup votes, so divided over the tables'),
};

// votes with points don't have backups
const TIE_EXPLANATIONS_POINTS = {
    ...TIE_EXPLANATIONS,
    backup: t('settled by how many players have chosen them'),
    ranking: t('settled by how often they were the first choice'),
    backup_split: t('chosen by the same number of players, so divided over the tables'),
};

const PAGE_TITLE = document.title;

/** id of the player that is about to swap places with someone */
let moving = null;
/** id of the player that an admin is banning for */
let banning_for = null;
let was_my_turn = false;
let ranking = [];
// goes up with every change, so that an older poll can't overwrite the result of a newer request
let version = 0;

$(document).ready(function () {
    $('#copy-link').on('click', copyLink);
    $('#close-error').on('click', () => $('#error-popup').hide());

    $('#close-voting').on('click', function () {
        const table = tableToClose();
        const waiting = event_data.players.filter((p) => !p.voted && !tableOf(p).draft && (!table || p.table == table.number)).length;
        const question = isVote()
            ? (table ? t('Close voting for your table?') : t('Close voting?')) + ' ' + t('%s player(s) have not voted yet and will not be able to anymore.', waiting)
            : (table ? t('Start the draft at your table?') : t('Start the draft?')) + ' ' + t('%s player(s) have not banned anything yet and will not be able to anymore.', waiting);
        if (confirm(question)) {
            send(routes.close, table ? {admin: adminSecretFor(table), table: table.number} : {admin: stored('admin')});
        }
    });

    $('#lock-tables').on('click', function () {
        if (confirm(t("Lock in all tables? Players can't be moved after that."))) send(routes.lock, {locked: 1, admin: stored('admin')});
    });

    $('#event-tables').on('click', '.lock-table', function () {
        const table = event_data.tables.find((t) => t.number == $(this).data('table'));
        const isLast = !table.locked && event_data.tables.every((t) => t.locked || t == table);
        if (isLast && !confirm(t("This is the last table, so players can't be moved after that. Lock it in?"))) return;
        send(routes.lock, {table: table.number, locked: table.locked ? 0 : 1, admin: adminSecretFor(table)});
    });

    $('#event-tables').on('click', '.move-player', function () {
        moving = moving == $(this).data('id') ? null : $(this).data('id');
        render();
        // whom to swap with might be somewhere else on a small screen
        if (moving) $('#event-status')[0].scrollIntoView({block: 'nearest', behavior: 'smooth'});
    });

    $('#event-tables').on('click', '.swap-player', function () {
        const player = event_data.players.find((p) => p.id == moving);
        const other = event_data.players.find((p) => p.id == $(this).data('id'));
        moving = null;
        send(routes.swap, {player: player.id, table: player.table, other: other.id, other_table: other.table, admin: anyAdminSecret()});
    });

    $('#event-tables').on('click', '.ban-for', function () {
        banning_for = $(this).data('id');
        ranking = [];
        render();
        $('#ballot')[0].scrollIntoView({block: 'start', behavior: 'smooth'});
    });

    $('#event-tables').on('click', '.toggle-admin', function () {
        const player = event_data.players.find((p) => p.id == $(this).data('id'));
        send(routes.table_admin, {player: player.id, table_admin: player.admin ? 0 : 1, admin: stored('admin')});
    });

    $('#event-tables').on('click', '.claim-player', function () {
        const player = event_data.players.find((p) => p.id == $(this).data('id'));
        ask_claim_password(player.name, player.locked, (password) => {
            send(routes.claim, {player: player.id, password: password}, rememberSession);
        });
    });

    $('#event-tables').on('click', '.unclaim-player', function () {
        const id = $(this).data('id');
        const isMe = id == stored('player');
        if (!isMe && !confirm(t('Release this name, so that someone else can claim it?'))) return;

        const table = tableOf(event_data.players.find((p) => p.id == id));
        send(routes.claim, {player: id, unclaim: 1, secret: stored('secret'), admin: adminSecretFor(table)}, () => {
            if (isMe) forgetPlayer();
        });
    });

    $('.ballot-faction').on('click', function () {
        const faction = $(this).data('faction');
        if (ranking.includes(faction)) {
            ranking = ranking.filter((f) => f != faction);
        } else if (event_data.bans.ballot_size == 1) {
            ranking = [faction];
        } else if (ranking.length < event_data.bans.ballot_size) {
            ranking.push(faction);
        }
        renderBallot();
    });

    $('.event-vote input').on('change', renderBallot);

    $('#submit-vote').on('click', function () {
        const factions = ranking.map((faction) => t(faction)).join(' ' + t('and') + ' ');
        if (!confirm(isVote() ? t("Submit your vote? You can't change it afterwards.") : t("Ban %s? You can't change it afterwards.", factions))) return;
        submitVote({ballot: ranking});
    });

    $('#pass-vote').on('click', function () {
        const player = votingFor();
        if (confirm(player.id == stored('player') ? t("Don't ban anything?") : t('Skip %s?', player.name))) submitVote({pass: 1});
    });

    $('#restore-form').on('submit', function (e) {
        e.preventDefault();
        const $input = $(this).find('input');
        send(routes.restore, {secret: $input.val()}, (resp) => {
            rememberSession(resp);
            $input.val('');
        });
    });

    render();

    setInterval(poll, POLL_INTERVAL);
    document.addEventListener('visibilitychange', poll);
});

function submitVote(vote) {
    const player = votingFor();
    const who = player.id == stored('player')
        ? {secret: stored('secret'), galactic_events: eventVotes()}
        : {admin: adminSecretFor(tableOf(player))};

    send(routes.vote, {player: player.id, ...who, ...vote}, () => {
        ranking = [];
        banning_for = null;
    });
}

/** The group decides together, otherwise everyone has their own bans */
function isVote() {
    return ['vote', 'weighted'].includes(event_data.bans.mode);
}

function inTurns() {
    return event_data.bans.mode == 'turns';
}

/** Who I can vote or ban for right now: myself, or if players ban in turns also someone else as an admin */
function votingFor() {
    const player = me();
    if (event_data.seating || !event_data.bans.count) return null;
    if (!inTurns()) return player && !player.voted && !tableOf(player).draft ? player : null;
    if (player && event_data.turns.includes(player.id)) return player;

    const other = event_data.players.find((p) => p.id == banning_for && event_data.turns.includes(p.id));
    return other && adminSecretFor(tableOf(other)) ? other : null;
}

/** Admins of any table can move players */
function anyAdminSecret() {
    return stored('admin') || (me() && me().admin ? stored('secret') : null);
}

function storageKey(key) {
    return 'event_' + key + '_' + event_data.id;
}

function stored(key) {
    return localStorage.getItem(storageKey(key));
}

function rememberSession(resp) {
    if (resp.admin) localStorage.setItem(storageKey('admin'), resp.admin);
    if (resp.player) {
        localStorage.setItem(storageKey('player'), resp.player);
        localStorage.setItem(storageKey('secret'), resp.secret);
    }
}

function forgetPlayer() {
    localStorage.removeItem(storageKey('player'));
    localStorage.removeItem(storageKey('secret'));
    ranking = [];
    $('.event-vote input').prop('checked', false);
}

/** 'accept' or 'decline' for each event that has been answered */
function eventVotes() {
    const votes = {};
    $('.event-vote').each((_, el) => {
        const answer = $(el).find('input:checked').val();
        if (answer) votes[$(el).data('id')] = answer;
    });
    return votes;
}

function tableOf(player) {
    return event_data.tables.find((t) => t.number == player.table);
}

function me() {
    return event_data.players.find((p) => p.id == stored('player'));
}

/** The organiser can change every table, other admins only their own */
function adminSecretFor(table) {
    if (stored('admin')) return stored('admin');
    const player = me();

    return player && player.admin && player.table == table.number ? stored('secret') : null;
}

/** The only table I can close the vote for, if I'm not the organiser */
function tableToClose() {
    if (stored('admin')) return null;
    const separate = event_data.bans.scope == 'table' || event_data.tables.length == 1;

    return event_data.tables.find((t) => separate && !t.draft && adminSecretFor(t)) || null;
}

function showError(message) {
    $('#error-message').text(message);
    $('#error-popup').show();
}

function send(url, data, onSuccess) {
    version++;
    $('#event button').prop('disabled', true);

    $.ajax({
        type: 'POST',
        url: url,
        dataType: 'json',
        data: {event: event_data.id, ...data},
    }).done(function (resp) {
        if (onSuccess) onSuccess(resp);
        window.event_data = resp.event;
    }).fail(function (xhr) {
        showError(xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : t('Something went wrong, please try again.'));
    }).always(function () {
        version++;
        $('#event button').prop('disabled', false);
        render();
    });
}

function poll() {
    if (document.visibilityState != 'visible' || event_data.tables.every((t) => t.draft)) return;

    const requestedAt = version;
    $.getJSON(routes.data, function (resp) {
        if (requestedAt != version || JSON.stringify(resp.event) == JSON.stringify(event_data)) return;
        window.event_data = resp.event;
        render();
    });
}

function copyLink() {
    const link = window.location.origin + window.location.pathname;
    const done = () => $('#copy-link').text(t('Link copied!'));

    // the clipboard is only available on https
    if (navigator.clipboard) {
        navigator.clipboard.writeText(link).then(done, () => prompt(t('Copy this link:'), link));
    } else {
        prompt(t('Copy this link:'), link);
    }
}

function render() {
    // the admin released my name, or someone else has claimed it since
    if (stored('player') && (!me() || !me().claimed)) forgetPlayer();

    // someone else was faster
    const mover = event_data.players.find((p) => p.id == moving);
    if (moving && (!event_data.seating || !anyAdminSecret() || tableOf(mover).locked)) moving = null;
    if (banning_for && !event_data.turns.includes(banning_for)) banning_for = null;

    tellMyTurn();
    shareSessionWithDrafts();
    renderStatus();
    renderTables();
    renderBallot();
    renderSession();
}

/** Players and the admin don't have to identify themselves again once they go to the draft */
function shareSessionWithDrafts() {
    const player = me();

    event_data.tables.filter((t) => t.draft).forEach((table) => {
        if (stored('admin')) {
            localStorage.setItem('admin_' + table.draft, stored('admin'));
        }
        // only once: the player might have unclaimed their name in the draft
        if (player && player.table == table.number && !localStorage.getItem(storageKey('shared'))) {
            localStorage.setItem('draft_' + table.draft, player.id);
            localStorage.setItem('secret_' + table.draft, stored('secret'));
            localStorage.setItem(storageKey('shared'), '1');
        }
    });
}

/** Sound and title, because players don't keep looking at the page while others are banning */
function tellMyTurn() {
    const mine = !!me() && event_data.turns.includes(me().id);
    if (mine && !was_my_turn && sound_is_on()) play_turn_sound();
    was_my_turn = mine;
    document.title = (mine ? t('Your turn!') + ' ' : '') + PAGE_TITLE;
}

function seatingStatus() {
    const mover = event_data.players.find((p) => p.id == moving);
    if (mover) {
        return t('Who swaps places with %s?', mover.name) + (event_data.preset_teams ? ' ' + t('Their teammates come along.') : '');
    }

    const locked = event_data.tables.filter((t) => t.locked).length;
    const progress = locked ? ' ' + t('%s of %s tables are locked in.', locked, event_data.tables.length) : '';
    if (anyAdminSecret()) {
        return t('You can still move players to another table. Lock in the tables when everyone is in the right place.') + progress;
    }

    return t('Tables can still change.') + ' ' + (!event_data.bans.count
        ? t('The draft starts as soon as they are locked in.')
        : isVote() ? t('The vote starts as soon as they are locked in.') : t('Banning starts as soon as they are locked in.')
    ) + progress;
}

function turnStatus(player) {
    if (player && event_data.turns.includes(player.id)) return t("It's your turn to ban.");

    const current = event_data.turns.map((id) => event_data.players.find((p) => p.id == id)).sort((a, b) => a.table - b.table);
    const here = current.find((p) => player && p.table == player.table) || (current.length == 1 ? current[0] : null);
    if (here) return t("It's %s's turn to ban.", here.name);

    return t('Their turn to ban: %s.', current.map((p) => t('%s (table %s)', p.name, p.table)).join(', '));
}

function renderStatus() {
    const player = me();
    const voting = event_data.tables.some((t) => !t.draft);
    const voted = event_data.players.filter((p) => p.voted).length;
    const progress = (isVote() ? t('%s of %s players have voted.', voted, event_data.players.length) : t('%s of %s players are done banning.', voted, event_data.players.length)) + ' ';
    let status;

    if (event_data.seating) {
        status = seatingStatus();
    } else if (!voting) {
        status = event_data.tables.length > 1 ? t('All tables can start drafting.') : t('You can start drafting.');
    } else if (player && tableOf(player).draft) {
        status = t('Your table can start drafting.');
    } else if (inTurns()) {
        status = turnStatus(player) + ' ' + progress + (player ? '' : t('Claim your name to take part.'));
    } else if (!player) {
        status = progress + (isVote() ? t('Claim your name to vote.') : t('Claim your name to ban a faction.'));
    } else if (player.voted) {
        status = progress + (isVote() ? t('You have voted.') : t("You're done.")) + ' ' + t('This page updates by itself.');
    } else {
        status = progress + (isVote() ? t('You still have to vote.') : t('You still have to choose what to ban.'));
    }

    $('#event-status').text(status);
    $('#toggle-sound').toggle(voting);
    $('#lock-tables').toggle(event_data.seating && !!stored('admin') && !moving);
    const onlyMyTable = !!tableToClose() && event_data.tables.length > 1;
    $('#close-voting')
        .toggle(!event_data.seating && ((voting && !!stored('admin')) || !!tableToClose()))
        .text(isVote()
            ? (onlyMyTable ? t('Close voting for my table') : t('Close voting now'))
            : (onlyMyTable ? t('Stop banning for my table') : t('Stop banning now')));
}

function renderTables() {
    const player = me();
    const open = $('#event-tables details[open]').map((_, el) => $(el).data('table')).get();

    $('#event-tables').empty().append(event_data.tables.map((table) => {
        const $table = $('<div class="event-table">').toggleClass('mine', !!player && player.table == table.number);

        if (event_data.tables.length > 1) {
            $('<h3>').text(t('Table %s', table.number))
                .append(event_data.seating && table.locked ? $('<span class="locked">').text(t('Locked in') + ' \u2713') : null)
                .appendTo($table);
        }

        const players = event_data.players.filter((p) => p.table == table.number);
        if (inTurns() && !event_data.seating) {
            players.sort((a, b) => event_data.ban_order.indexOf(a.id) - event_data.ban_order.indexOf(b.id));
        }
        $('<ul>').append(players.map((p) => renderPlayer(p, table, player))).appendTo($table);

        if (event_data.seating && adminSecretFor(table) && !moving) {
            $('<button type="button" class="small lock-table">').toggleClass('quiet', table.locked).data('table', table.number)
                .text(table.locked ? t('Unlock') : t('Lock in this table')).appendTo($table);
        }

        if (table.draft) {
            $('<a class="btn">').attr('href', routes.draft + table.draft).text(t('Go to draft')).appendTo($table);
        }
        if (table.bans) {
            $table.append(renderResult(table, open.includes(table.number)));
        }

        return $table;
    }));
}

function renderPlayer(p, table, player) {
    const isMe = !!player && p.id == player.id;
    const $state = $('<span class="state">');
    const $name = $('<span>').append(
        $('<span>').toggleClass('me', isMe).text(isMe ? t('%s (you)', p.name) : p.name),
        p.admin ? $('<span class="table-admin">').text(t('Admin')) : null,
    );

    if (moving) {
        // nothing else is possible until that's done
        if (p.id == moving) {
            $('<button type="button" class="move-player">').data('id', p.id).text(t('Cancel')).appendTo($state);
        } else if (!table.locked && table.number != event_data.players.find((q) => q.id == moving).table) {
            $('<button type="button" class="swap-player">').data('id', p.id).text(t('Swap')).appendTo($state);
        }
        return $('<li>').toggleClass('moving', p.id == moving).append($name, $state);
    }

    const isTurn = event_data.turns.includes(p.id);
    if (p.bans.length) {
        $('<small class="banned">').text(t('Banned %s', p.bans.map((faction) => t(faction)).join(', '))).appendTo($name);
    } else if (inTurns() && p.voted) {
        $('<small class="banned">').text(t('Banned nobody')).appendTo($name);
    } else if (isTurn) {
        $('<small class="banned">').text(isMe ? t('Your turn to ban') : t('Is banning now')).appendTo($name);
        if (!isMe && adminSecretFor(table)) {
            $('<button type="button" class="ban-for">').data('id', p.id).text(t('Ban for them')).appendTo($state);
        }
    }

    if (!table.draft) {
        if (p.voted && !inTurns()) $('<span>').text((isVote() ? t('Voted') : t('Done')) + ' \u2713').appendTo($state);

        if ((!p.claimed || p.locked) && !player) {
            $('<button type="button" class="claim-player">').data('id', p.id).text(p.claimed ? t('Log in') : t('This is me')).appendTo($state);
        }
        if (p.claimed && ((isMe && !p.voted) || (!isMe && adminSecretFor(table)))) {
            $('<button type="button" class="unclaim-player">').data('id', p.id).text(isMe ? t('Not me') : t('Release')).appendTo($state);
        }
        if (event_data.seating && !table.locked && anyAdminSecret()) {
            $('<button type="button" class="move-player">').data('id', p.id).text(t('Move')).appendTo($state);
        }
    }

    if (stored('admin')) {
        $('<button type="button" class="toggle-admin">').data('id', p.id).text(p.admin ? t('Remove admin') : t('Make admin'))
            .attr('title', t('Admins can pick for others, undo picks and release names at their own table')).appendTo($state);
    }

    return $('<li>').toggleClass('turn', isTurn).append($name, $state);
}

function renderResult(table, isOpen) {
    const bans = table.bans;
    const $result = $('<div class="result">');
    const names = (factions) => factions.map((faction) => t(faction)).join(', ');

    $('<p>').append(
        t('Banned:') + ' ',
        $('<strong>').text(bans.banned.length ? names(bans.banned) : isVote() ? t('nothing, nobody voted') : t('nothing')),
    ).appendTo($result);

    if (bans.decided_by) {
        const explanations = event_data.bans.mode == 'weighted' ? TIE_EXPLANATIONS_POINTS : TIE_EXPLANATIONS;
        $('<p>').text(t('Tie between %s: %s.', names(bans.tied), explanations[bans.decided_by])).appendTo($result);
    }

    event_data.proposed_galactic_events.forEach((proposed) => {
        const votes = table.galactic_event_votes[proposed.id];
        $('<p>').append(
            t('Galactic event:') + ' ',
            $('<strong>').text(votes.accept > votes.decline ? t('%s accepted', proposed.name) : t('%s declined', proposed.name)),
            ' ' + t('(%s for, %s against)', votes.accept, votes.decline),
        ).appendTo($result);
    });

    if (bans.tally.length) {
        const columns = event_data.bans.mode == 'weighted' ? [t('Faction'), t('Points'), t('Players')] : [t('Faction'), t('Votes'), t('Backups')];
        $('<details>').data('table', table.number).prop('open', isOpen).append(
            $('<summary>').text(t('All votes')),
            $('<table>').append(
                $('<tr>').append(columns.map((column) => $('<th>').text(column))),
                bans.tally.map((row) => $('<tr>').append(
                    $('<td>').text(t(row.faction)),
                    $('<td>').text(row.votes),
                    $('<td>').text(row.backups),
                )),
            ),
        ).appendTo($result);
    }

    return $result;
}

/** Who banned which faction, as far as everyone can see it */
function visibleBans() {
    const player = votingFor() || me();
    const bans = new Map();
    event_data.players
        .filter((p) => event_data.bans.scope == 'shared' || event_data.tables.length == 1 || (player && p.table == player.table))
        .forEach((p) => p.bans.forEach((faction) => bans.set(faction, p.name)));

    return bans;
}

function renderBallot() {
    const player = votingFor();
    const bans = event_data.bans;
    // if players ban in turns, everyone can watch
    const watching = inTurns() && !event_data.seating && event_data.tables.some((t) => !t.draft);

    $('#ballot').toggle(!!player || watching);
    if (!player && !watching) return;

    const isMe = !!player && player.id == stored('player');
    const taken = visibleBans();
    ranking = ranking.filter((faction) => !taken.has(faction));

    $('#ballot .voting-only').toggle(!!player);
    $('#ballot .galactic-events').toggle(isMe);
    $('#ban-turn').text(!inTurns() ? '' : player && !isMe ? t("You're choosing for %s.", player.name) : turnStatus(me()));
    $('#pass-vote').text(player && !isMe ? t('Skip %s', player.name) : t('Ban nobody'));

    const $slots = [];
    for (let i = 0; i < bans.ballot_size; i++) {
        const place = bans.mode == 'weighted' ? t('%s points:', 2 * (bans.ballot_size - i) + 1) : i < bans.count ? t('Ban:') : t('Backup:');
        $slots.push($('<li>').text(place + ' ' + (ranking[i] ? t(ranking[i]) : '\u2026')));
    }
    $('#ranking').empty().append($slots).toggleClass('single', bans.ballot_size == 1);

    $('.ballot-faction').each((_, el) => {
        const faction = $(el).data('faction');
        const position = ranking.indexOf(faction);
        const isBackup = bans.mode == 'vote' && position >= bans.count;
        $(el)
            .prop('disabled', !player || taken.has(faction))
            .toggleClass('taken', taken.has(faction))
            .toggleClass('ban', position >= 0 && !isBackup)
            .toggleClass('backup', isBackup)
            .attr('aria-pressed', position >= 0)
            .find('.rank').text(position >= 0 && bans.ballot_size > 1 ? position + 1 : '');
        $(el).find('.banned-by').text(taken.has(faction) ? t('Banned by %s', taken.get(faction)) : '');
    });

    const answered = !isMe || Object.keys(eventVotes()).length == event_data.proposed_galactic_events.length;
    $('#submit-vote').prop('disabled', ranking.length != bans.ballot_size || !answered);
    $('#pass-vote').prop('disabled', !answered);
}
function renderSession() {
    const lines = [];
    if (stored('admin')) lines.push(t('Admin passkey: %s', stored('admin')));
    if (stored('secret')) lines.push(t('Your passkey: %s', stored('secret')));

    $('#my-passkeys').toggle(lines.length > 0).empty().append(
        lines.map((line) => $('<strong>').text(line).add('<br />')),
        t('Write this down, you need it if you want to continue on another device.'),
    );
}
