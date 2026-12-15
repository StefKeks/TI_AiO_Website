const OVERVIEW_INTERVAL = 5000;

const STATES = {
    voting: 'Voting',
    drafting: 'Drafting',
    done: 'Done',
    deleted: 'This draft has been deleted',
};

$(document).ready(function () {
    receive(overview_data);

    setInterval(function () {
        if (document.visibilityState != 'visible') return;
        $.getJSON(routes.data, receive);
    }, OVERVIEW_INTERVAL);
    setInterval(render_timers, 1000);
});

function receive(data) {
    const now = Date.now();
    data.tables.forEach((table) => {
        if (table.turn_seconds != null) table.turn_start = now - table.turn_seconds * 1000;
    });
    window.overview_data = data;
    render_overview();
}

function render_overview() {
    $('#overview-tables').empty().append(overview_data.tables.map((table) => {
        const $table = $('<div class="event-table">').addClass('state-' + table.state);

        const $title = $('<h3>').text('Table ' + table.number).appendTo($table);
        if (table.turn_start) $('<span class="turn-timer">').data('start', table.turn_start).appendTo($title);

        $('<p>').append(
            $('<strong>').text(STATES[table.state]),
            table.state == 'voting' ? ': ' + table.steps_done + ' of ' + table.steps + ' voted' : '',
            table.state == 'drafting' ? ': ' + table.steps_done + ' of ' + table.steps + ' picks' : '',
        ).appendTo($table);
        $('<progress>').attr({max: table.steps, value: table.steps_done, 'aria-label': 'Progress'}).appendTo($table);

        $('<ul>').append(table.players.map(render_overview_player)).appendTo($table);

        if (table.banned.length) {
            $('<p>').text('Banned: ' + table.banned.join(', ')).appendTo($table);
        }
        if (table.draft) {
            $('<a class="btn small">').attr('href', routes.draft + table.draft).text('Go to draft').appendTo($table);
        }

        return $table;
    }));
    render_timers();
}

function render_overview_player(player) {
    const $player = $('<li>').toggleClass('current', !!player.current);
    const picks = [
        player.position,
        player.faction,
        player.slice ? 'Slice ' + player.slice : null,
    ].filter((pick) => pick);

    $('<span class="name">').text(player.name).appendTo($player);
    if (player.faction_id) {
        $('<img alt="">').attr('src', routes.faction_images + player.faction_id + '.png').prependTo($player);
    }
    $('<span class="picks">').text(player.voted ? 'Voted ✓' : picks.join(', ')).appendTo($player);

    return $player;
}

function render_timers() {
    $('.turn-timer').each((_, el) => {
        const seconds = Math.max(0, Math.floor((Date.now() - $(el).data('start')) / 1000));
        const minutes = Math.floor(seconds / 60);
        $(el).text(minutes + ':' + String(seconds % 60).padStart(2, '0'));
    });
}
