/**
 * Checklist with everything a player needs from the boxes. The ticks are only saved on this device.
 */
const CHECKLIST_KEY = 'components_' + window.draft_id;
const checklist = read_checklist();

$(document).ready(function () {
    const me = localStorage.getItem('draft_' + window.draft_id);
    const $mine = $('.player-list').filter((i, list) => me && $(list).data('player') == me);
    if ($mine.length) {
        // your own list is all you need
        $mine.insertBefore($('.player-list').not($mine).first());
        $('.player-list').not($mine).prop('open', false);
    }

    $('.item input').each(function () {
        $(this).prop('checked', checklist.ticks.includes(tick_id(this)));
    }).on('change', save);

    $('.color').each(function () {
        $(this).val(checklist.colors[$(this).closest('.player-list').data('player')] || '');
    }).on('change', save);

    $('#only-missing').on('change', render);
    $('#print').on('click', () => window.print());
    $('#uncheck-all').on('click', function () {
        if (!window.confirm(t('Uncheck everything on this list?'))) return;
        $('.item input').prop('checked', false);
        save();
    });

    let closed = [];
    window.addEventListener('beforeprint', () => closed = $('.player-list:not([open])').prop('open', true).get());
    window.addEventListener('afterprint', () => $(closed).prop('open', false));

    render();
});

function read_checklist() {
    try {
        const saved = JSON.parse(localStorage.getItem(CHECKLIST_KEY));
        return {ticks: saved.ticks || [], colors: saved.colors || {}};
    } catch (e) {
        return {ticks: [], colors: {}};
    }
}

function tick_id(input) {
    return $(input).closest('.player-list').data('player') + '|' + $(input).closest('.group').data('group') + '|' + $(input).data('name');
}

function save() {
    checklist.ticks = $('.item input:checked').get().map(tick_id);
    checklist.colors = {};
    $('.color').each(function () {
        if (this.value) checklist.colors[$(this).closest('.player-list').data('player')] = this.value;
    });
    try {
        localStorage.setItem(CHECKLIST_KEY, JSON.stringify(checklist));
    } catch (e) {
        // storage is full or switched off, the list still works until the page is closed
    }
    render();
}

function render() {
    $('#components').toggleClass('only-missing', $('#only-missing').prop('checked'));

    $('.player-list, .group').each(function () {
        const total = $(this).find('.item input').length;
        const done = $(this).find('.item input:checked').length;
        $(this).toggleClass('complete', done == total)
            .find('.progress').first().text(done == total ? '✓ ' + t('Complete') : t('%s of %s', done, total));
    });

    // two players can't have the same color
    $('.color').each(function () {
        const taken = $('.color').not(this).get().map((select) => select.value).filter((color) => color);
        $(this).attr('data-color', this.value.toLowerCase())
            .find('option').each(function () {
                $(this).prop('disabled', taken.includes(this.value));
            });
    });
}