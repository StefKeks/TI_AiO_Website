const POLL_INTERVAL = 5000;

const TIE_EXPLANATIONS = {
    backup: 'settled by backup votes',
    ranking: 'settled by how high they were ranked',
    random: 'a complete tie, settled by a random draw',
    split: 'divided over the tables',
    backup_split: 'still tied after the backup votes, so divided over the tables',
};

let ranking = [];
// goes up with every change, so that an older poll can't overwrite the result of a newer request
let version = 0;

$(document).ready(function () {
    $('#copy-link').on('click', copyLink);
    $('#close-error').on('click', () => $('#error-popup').hide());

    $('#close-voting').on('click', function () {
        const waiting = event_data.players.filter((p) => !p.voted && !tableOf(p).draft).length;
        if (confirm('Close voting? ' + waiting + ' player(s) have not voted yet and will not be able to anymore.')) {
            send(routes.close, {admin: stored('admin')});
        }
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
        if (!isMe && !confirm('Release this name, so that someone else can claim it?')) return;

        send(routes.claim, {player: id, unclaim: 1, secret: stored('secret'), admin: stored('admin')}, () => {
            if (isMe) forgetPlayer();
        });
    });

    $('.ballot-faction').on('click', function () {
        const faction = $(this).data('faction');
        if (ranking.includes(faction)) {
            ranking = ranking.filter((f) => f != faction);
        } else if (ranking.length < event_data.bans.ballot_size) {
            ranking.push(faction);
        }
        renderBallot();
    });

    $('.event-vote input').on('change', renderBallot);

    $('#submit-vote').on('click', function () {
        if (!confirm("Submit your vote? You can't change it afterwards.")) return;
        send(routes.vote, {player: stored('player'), secret: stored('secret'), ballot: ranking, galactic_events: eventVotes()}, () => ranking = []);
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
        showError(xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : 'Something went wrong, please try again.');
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
    const done = () => $('#copy-link').text('Link copied!');

    // the clipboard is only available on https
    if (navigator.clipboard) {
        navigator.clipboard.writeText(link).then(done, () => prompt('Copy this link:', link));
    } else {
        prompt('Copy this link:', link);
    }
}

function render() {
    // the admin released my name, or someone else has claimed it since
    if (stored('player') && (!me() || !me().claimed)) forgetPlayer();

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

function renderStatus() {
    const player = me();
    const voting = event_data.tables.some((t) => !t.draft);
    const voted = event_data.players.filter((p) => p.voted).length;
    const progress = voted + ' of ' + event_data.players.length + ' players have voted. ';
    let status;

    if (!voting) {
        status = event_data.tables.length > 1 ? 'All tables can start drafting.' : 'You can start drafting.';
    } else if (!player) {
        status = progress + 'Claim your name to vote.';
    } else if (tableOf(player).draft) {
        status = 'Your table can start drafting.';
    } else if (player.voted) {
        status = progress + 'You have voted. This page updates by itself.';
    } else {
        status = progress + 'You still have to vote.';
    }

    $('#event-status').text(status);
    $('#close-voting').toggle(voting && !!stored('admin'));
}

function renderTables() {
    const player = me();
    const open = $('#event-tables details[open]').map((_, el) => $(el).data('table')).get();

    $('#event-tables').empty().append(event_data.tables.map((table) => {
        const $table = $('<div class="event-table">').toggleClass('mine', !!player && player.table == table.number);

        if (event_data.tables.length > 1) {
            $('<h3>').text('Table ' + table.number).appendTo($table);
        }

        $('<ul>').append(event_data.players
            .filter((p) => p.table == table.number)
            .map((p) => renderPlayer(p, table, player)),
        ).appendTo($table);

        if (table.draft) {
            $('<a class="btn">').attr('href', routes.draft + table.draft).text('Go to draft').appendTo($table);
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

    if (!table.draft) {
        if (p.voted) $('<span>').text('Voted ✓').appendTo($state);

        if ((!p.claimed || p.locked) && !player) {
            $('<button type="button" class="claim-player">').data('id', p.id).text(p.claimed ? 'Log in' : 'This is me').appendTo($state);
        }
        if (p.claimed && ((isMe && !p.voted) || (!isMe && stored('admin')))) {
            $('<button type="button" class="unclaim-player">').data('id', p.id).text(isMe ? 'Not me' : 'Release').appendTo($state);
        }
    }

    return $('<li>').append(
        $('<span>').toggleClass('me', isMe).text(p.name + (isMe ? ' (you)' : '')),
        $state,
    );
}

function renderResult(table, isOpen) {
    const bans = table.bans;
    const $result = $('<div class="result">');

    $('<p>').append(
        'Banned: ',
        $('<strong>').text(bans.banned.length ? bans.banned.join(', ') : 'nothing, nobody voted'),
    ).appendTo($result);

    if (bans.decided_by) {
        $('<p>').text('Tie between ' + bans.tied.join(', ') + ': ' + TIE_EXPLANATIONS[bans.decided_by] + '.').appendTo($result);
    }

    event_data.proposed_galactic_events.forEach((proposed) => {
        const votes = table.galactic_event_votes[proposed.id];
        const outcome = votes.accept > votes.decline ? 'accepted' : 'declined';
        $('<p>').append(
            'Galactic event: ',
            $('<strong>').text(proposed.name + ' ' + outcome),
            ' (' + votes.accept + ' for, ' + votes.decline + ' against)',
        ).appendTo($result);
    });

    if (bans.tally.length) {
        $('<details>').data('table', table.number).prop('open', isOpen).append(
            $('<summary>').text('All votes'),
            $('<table>').append(
                $('<tr>').append('<th>Faction</th><th>Votes</th><th>Backups</th>'),
                bans.tally.map((row) => $('<tr>').append(
                    $('<td>').text(row.faction),
                    $('<td>').text(row.votes),
                    $('<td>').text(row.backups),
                )),
            ),
        ).appendTo($result);
    }

    return $result;
}

function renderBallot() {
    const player = me();
    const canVote = !!player && !player.voted && !tableOf(player).draft;
    const bans = event_data.bans;

    $('#ballot').toggle(canVote);
    if (!canVote) return;

    const $slots = [];
    for (let i = 0; i < bans.ballot_size; i++) {
        $slots.push($('<li>').text((i < bans.count ? 'Ban: ' : 'Backup: ') + (ranking[i] || '…')));
    }
    $('#ranking').empty().append($slots);

    $('.ballot-faction').each((_, el) => {
        const position = ranking.indexOf($(el).data('faction'));
        $(el)
            .toggleClass('ban', position >= 0 && position < bans.count)
            .toggleClass('backup', position >= bans.count)
            .attr('aria-pressed', position >= 0)
            .find('.rank').text(position >= 0 ? position + 1 : '');
    });

    $('#submit-vote').prop('disabled', ranking.length != bans.ballot_size || Object.keys(eventVotes()).length != event_data.proposed_galactic_events.length);
}

function renderSession() {
    const lines = [];
    if (stored('admin')) lines.push('Admin passkey: ' + stored('admin'));
    if (stored('secret')) lines.push('Your passkey: ' + stored('secret'));

    $('#my-passkeys').toggle(lines.length > 0).empty().append(
        lines.map((line) => $('<strong>').text(line).add('<br />')),
        'Write this down, you need it if you want to continue on another device.',
    );
}
