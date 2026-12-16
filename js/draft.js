$(document).ready(function () {

    // the api answers errors with a 4xx/5xx status, without this the page keeps loading forever
    $(document).on('ajaxError', function (e, xhr) {
        $('#error-message').text(xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : t('Unknown error'));
        $('#error-popup').show();
        if (window.draft) who_am_i();
        loading(false);
    });

    document.addEventListener('tab', (e) => fill_tab(e.detail));
    $('#secret-form').on('submit', restoreSession);

    $('[data-jump]').on('click', function () {
        document.getElementById('pick-' + $(this).data('jump')).scrollIntoView({behavior: 'smooth'});
    });

    $('#manage-players').on('click', function () {
        managing_players = !managing_players;
        who_am_i();
    });

    $('.slice-graph').on('click', function () {
        $('#slice-popup').empty().append($(this).clone().attr('aria-label', t('Close'))).addClass('open');
    });
    $('#slice-popup').on('click', () => $('#slice-popup').removeClass('open'));

    $('.rotate-map-left').on('click', function (e) {
        rotateMap(-1);
    })
    $('.rotate-map-right').on('click', function (e) {
        rotateMap(1);
    })

    $('.close-popup').on('click', function(e) {
        $(this).parents('.popup').removeClass('open');
    })

    $('.open-reference').on('click', function (e) {
        e.preventDefault();

        let base_url = $('#reference-popup img').data('base');
        $('#reference-popup img').attr('src', base_url + $(this).data('id') + '.jpg');
        $('#reference-popup').show();
    });


    $('.open-sheet').on('click', function (e) {
        e.preventDefault();
        window.open_tab('rules');
        window.show_faction($(this).data('faction'));
    });

    $('#reference-popup').on('click', function (e) {
        $('#reference-popup').hide();
    });

    $('#change-mapview').on('change', function (e) {
        $('.mapview.current').removeClass('current');
        $('.mapview#mapview-' + $(this).val()).addClass('current');
        $('.rotate-map-left, .rotate-map-right').toggle($(this).val() == 'hyperlane');
    });

    $('.toggle-admin').on('click', function () {
        const id = $(this).data('id');
        loading();
        $.ajax({
            type: 'POST',
            url: window.routes.table_admin,
            dataType: 'json',
            data: {draft: draft.id, player: id, table_admin: is_table_admin(id) ? 0 : 1, admin: admin_secret()},
            success: function (resp) {
                window.draft = resp.draft;
                refresh();
            }
        });
    });

    $('button.draft').on('click', function (e) {
        e.preventDefault();

        if (typeof (me) == 'undefined' && !IS_ADMIN) return;

        window.draft_pick = {
            'id': draft.id,
            'index': draft.draft.log.length,
            'player': (IS_ADMIN) ? draft.draft.current : me.id,
            'secret': localStorage.getItem('secret_' + draft.id),
            'category': $(this).data('category'),
            'value': $(this).data('value')
        };

        if (IS_ADMIN) {
            draft_pick.admin = admin_secret();
        }

        $('#confirm-category').text(draft_pick.category == 'position' && draft_pick.value == 0 ? t('the position of the') : draft_pick.category == 'position' ? t('the position') : t(draft_pick.category));

        let show_value = draft_pick.value;

        if (draft_pick.category == "slice") {
            show_value = parseInt(draft_pick.value) + 1;
        } else if (draft_pick.category == "position") {
            show_value = (draft_pick.value == 0) ? t('speaker') : ordinal(parseInt(draft_pick.value) + 1);
        } else {
            show_value = t(show_value);
        }

        $('#confirm-value').text(show_value);
        // admins can always draft, so make sure they know who this is for
        const is_for_someone_else = typeof (me) == 'undefined' || me.id != draft_pick.player;
        $('#confirm-for').toggle(is_for_someone_else).find('strong').text(find_player(draft_pick.player).name);

        $('#confirm-popup').show();
    })

    $('#confirm-cancel').on('click', function (e) {
        $('#confirm-popup').hide();
    });

    $('#confirm').on('click', function (e) {
        $('button.draft').hide();
        $('#confirm-popup').hide();

        loading();
        $.ajax({
            type: "POST",
            url: window.routes.pick,
            dataType: 'json',
            data: draft_pick,
            success: function (resp) {
                if (resp.error) {
                    $('#error-message').text(resp.error);
                    $('#error-popup').show();

                    loading(false);
                }

                if (resp.success) {
                    window.draft = resp.draft;
                    refresh();
                }
            }
        })
    });

    $('#close-error').on('click', function (e) {
        $('#error-popup').hide();
    })

    if (window.draft) {
        who_am_i();
        draft_status();
        // if the link was to another part of the page
        fill_tab($('.tab.active').attr('id'));

        // if it's the first time we're opening this draft as the admin, show the passkey popup
        if (IS_ORGANISER && localStorage.getItem('admin_popup_' + draft.id) == null) {
            session_status();
            $('#session-popup').addClass('open');
            localStorage.setItem('admin_popup_' + draft.id, true);
        }

        // players can become admin while this page is open, so these are only hidden until they need them
        $('#regenerate').on('click', function () {
            if (!$('#regen-options input:checked:not(:disabled)').length) {
                return;
            };

            loading();
            $.ajax({
                type: 'POST',
                url: window.routes.regenerate,
                dataType: 'json',
                data: {
                    'id': draft.id,
                    'admin': admin_secret(),
                    'slices': $('#shuffle_slices').is(':checked:not(:disabled)'),
                    'factions': $('#shuffle_factions').is(':checked:not(:disabled)'),
                    'order': $('#shuffle_order').is(':checked'),
                },
                success: function (resp) {
                    if (resp.error) {
                        $('#error-message').text(resp.error);
                        $('#error-popup').show();
                        loading(false);
                    } else {
                        window.location.replace(window.location.pathname);
                    }

                }
            });
        });

        $(".undo-last-action").on('click', function () {
            loading();
            $.ajax({
                type: 'POST',
                url: window.routes.undo,
                dataType: 'json',
                data: {
                    'id': draft.id,
                    'admin': admin_secret(),
                },
                success: function (resp) {
                    if (resp.error) {
                        $('#error-message').text(resp.error);
                        $('#error-popup').show();
                        loading(false);
                    } else {
                        window.draft = resp.draft;
                        reset_draft();
                        refresh();
                    }
                }
            });
        });


        $('.claim').on('click', function (e) {
            const player_id = $(this).data('id');
            ask_claim_password(find_player(player_id).name, is_locked(player_id), (password) => claim(player_id, password));
        });

        function claim(player_id, password) {
            $('.claim').hide();
            loading();
            $.ajax({
                type: 'POST',
                url: window.routes.claim,
                dataType: 'json',
                data: {
                    'draft': draft.id,
                    'player': player_id,
                    'password': password
                },
                success: function (resp) {
                    if (resp.error) {
                        $('#error-message').text(resp.error);
                        $('#error-popup').show();
                        loading(false);
                    } else {
                        $('#session-popup #user').show();
                        window.draft = resp.draft;
                        localStorage.setItem('draft_' + draft.id, resp.player);
                        $('#session-popup').addClass('open');
                        $('#popup-passkey').text(resp.secret);
                        localStorage.setItem('secret_' + draft.id, resp.secret);
                        refresh();
                    }

                }
            });
        }

        $('.unclaim').on('click', function (e) {
            const is_me = $(this).data('id') == localStorage.getItem('draft_' + draft.id);
            $(this).hide();
            loading();
            $.ajax({
                type: 'POST',
                url: window.routes.claim,
                dataType: 'json',
                data: {
                    'draft': draft.id,
                    'player': $(this).data('id'),
                    'secret': localStorage.getItem('secret_' + draft.id),
                    'admin': admin_secret(),
                    'unclaim': 1
                },
                success: function (resp) {
                    if (resp.error) {
                        $('#error-message').text(resp.error);
                        $('#error-popup').show();
                        loading(false);
                    } else {
                        window.draft = resp.draft;
                        // an admin who releases someone else keeps their own name
                        if (is_me) {
                            localStorage.removeItem('draft_' + draft.id);
                            localStorage.removeItem('secret_' + draft.id);
                        }
                        refresh();
                    }
                }
            });
        })
    }
});

function refresh() {
    window.map_cached = false;
    who_am_i();
    draft_status();
    session_status();
    loading(false);
}

function fill_tab(id) {
    if (id == 'map') generate_map();
    if (id == 'session') session_status();
}

// whether admins see the buttons to release names and choose other admins
let managing_players = false;

function who_am_i() {
    var player_id = localStorage.getItem('draft_' + draft.id);

    // the admin might have released my name
    window.me = undefined;

    $('.unclaim').hide();

    // Check for faulty local storage
    if (player_id && draft.draft.players[player_id].claimed == false) {
        localStorage.removeItem('draft_' + draft.id);
        localStorage.removeItem('secret_' + draft.id);
        player_id = null;
    }

    if (player_id == null) {
        $('.you').hide();
        for (p_id in draft.draft.players) {
            let p = draft.draft.players[p_id];

            if (p.claimed == false || is_locked(p.id)) {
                $('.claim[data-id="' + p.id + '"]').text(p.claimed ? t('Log in') : t('Claim')).show();
            } else {
                $('.claim[data-id="' + p.id + '"]').hide();
            }
        }
    } else {
        $('.claim').hide();
        let p = draft.draft.players[player_id];
        if (typeof (p) != 'undefined') {
            window.me = p;
            $('.you[data-id="' + me.id + '"]').show();
            $('.unclaim[data-id="' + me.id + '"]').show();
        }
    }

    window.IS_ORGANISER = !!localStorage.getItem('admin_' + draft.id);
    window.IS_ADMIN = !!admin_secret();
    for (p_id in draft.draft.players) {
        $('.table-admin[data-id="' + p_id + '"]').toggle(is_table_admin(p_id));
        $('.toggle-admin[data-id="' + p_id + '"]').toggle(IS_ORGANISER && managing_players).text(is_table_admin(p_id) ? t('Remove admin') : t('Make admin'));
    }

    render_push_button();
    $('#manage-players').toggle(IS_ADMIN).attr('aria-pressed', managing_players);
    if (IS_ADMIN && managing_players) {
        for (p_id in draft.draft.players) {
            let p = draft.draft.players[p_id];
            if (p.claimed) {
                $('.unclaim[data-id="' + p_id + '"]').show();
            }
        }
    }
}

function loading(loading = true) {
    if (loading) {
        $('body').addClass('loading');
    } else {
        $('body').removeClass('loading');
    }
}

/** Players with a password can log in again from another device */
function is_locked(id) {
    return (draft.locked_players || []).includes(id);
}

/** Admins of this table can do everything the organiser can, except for choosing other admins */
function is_table_admin(id) {
    return (draft.table_admins || []).includes(id);
}

/** The passkey that proves I'm allowed to change things for others, if I have one */
function admin_secret() {
    const organiser = localStorage.getItem('admin_' + draft.id);
    if (organiser) return organiser;

    return typeof (me) != 'undefined' && is_table_admin(me.id) ? localStorage.getItem('secret_' + draft.id) : null;
}

function find_player(id) {
    return draft.draft.players[id];
}

function restoreSession(e) {
    e.preventDefault();
    loading(true);
    let $inputEl = $(this).find('input');
    let secret = $inputEl.val();

    if (!secret) return;

    $.ajax({
        type: "POST",
        url: window.routes.restore,
        dataType: 'json',
        data: {
            'draft': draft.id,
            'secret': secret,
        },
        success: function (resp) {
            if (resp.error) {
                $('#error-message').text(resp.error);
                $('#error-popup').show();
                loading(false);
            } else {
                if (resp.admin) {
                    localStorage.setItem('admin_' + draft.id, resp.admin);
                } else {
                    localStorage.setItem('draft_' + draft.id, resp.player);
                    localStorage.setItem('secret_' + draft.id, resp.secret);
                }
                $inputEl.val('');
                refresh();
            }
        }
    })
}

function draft_status() {

    let current_player = find_player(draft.draft.current);

    let log = '';
    for (let i = 0; i < draft.draft.log.length; i++) {
        let log_item = draft.draft.log[i];
        let p = find_player(log_item.player);

        let show_value = log_item.category == 'faction' ? t(log_item.value) : log_item.value;

        if (log_item.category == "slice") {
            show_value = t('slice %s', parseInt(log_item.value) + 1);
        } else if (log_item.category == "position") {
            show_value = (log_item.value == 0) ? t('speaker') : t('%s position', ordinal(parseInt(log_item.value) + 1));
        }

        $('#player-' + p.id + ' .chosen-' + log_item.category).text(show_value[0].toUpperCase() + show_value.slice(1)).removeClass('empty');
        if (log_item.category == 'faction') {
            const $image = $('.faction.option').filter((_, el) => $(el).attr('data-faction') == log_item.value).children('img');
            $('#player-' + p.id + ' .player-icon').empty().append($('<img alt="">').attr('src', $image.attr('src')));
        }
        let $btn = $('button[data-category="' + log_item.category + '"][data-value="' + log_item.value + '"]');
        $('.drafted-by[data-category="' + log_item.category + '"][data-value="' + log_item.value + '"]').text(p.name).show();
        $btn.prop('disabled', true);
        $btn.parents('.option').addClass('picked');

        log += '<p>' + t('%s picked %s', '<strong>' + escape_html(p.name) + '</strong>', '<strong>' + escape_html(show_value) + '</strong>') + '</p>';
    }

    render_keleres();
    render_blocked_factions();

    $('.undo-last-action').toggle(IS_ADMIN && log != '');
    toggle_regen(IS_ADMIN && log == '');

    $('#log-content').html(log);
    $('.player').removeClass('active');

    if (draft.done) {
        $('#turn').removeClass('show');
        $('#done').addClass('show');
        update_turn(false);
        return;
    }
    $('#turn').addClass('show');

    $('#player-' + current_player.id).addClass('active');

    const is_my_turn = typeof (me) != 'undefined' && current_player.id == me.id;
    update_turn(is_my_turn);
    $('#admin-msg').toggle(IS_ADMIN && !is_my_turn);
    $('#whose-turn').html(is_my_turn
        ? t('It\'s %s turn to pick.', '<strong>' + t('your') + '</strong>')
        : t('It\'s %s turn to pick.|of someone else', '<strong>' + t('%s\'s', escape_html(current_player.name)) + '</strong>'));

    if (IS_ADMIN) {
        $('button.draft').show();
    } else {
        if (is_my_turn) {
            // IT'S MY TURN!
            $('button.draft').show();
        } else {
            $('button.draft').hide();
        }
    }

    // filter the buttons
    if (current_player.position != null) {
        $('button.draft[data-category="position"]').hide();
    }
    if (current_player.faction != null) {
        $('button.draft[data-category="faction"]').hide();
    }
    if (current_player.slice != null) {
        $('button.draft[data-category="slice"]').hide();
    }

    // in alliance mode, not everything is possible
    if (draft.alliance_options) {
        $('button.draft').filter(function () {
            const category = $(this).attr('data-category');

            return !draft.alliance_options.categories.includes(category)
                || (category == 'position' && !draft.alliance_options.positions.includes($(this).attr('data-value')));
        }).hide();
    }

    // links to what can be picked right now
    $('[data-jump]').each(function () {
        const can_pick = $('button.draft[data-category="' + $(this).data('jump') + '"]').toArray().some((b) => b.style.display != 'none' && !b.disabled);
        $(this).toggle(can_pick);
    });
}

/** The Council Keleres use the home system of a faction that nobody plays */
function render_keleres() {
    const keleres = draft.keleres;
    const is_mine = !!keleres && typeof (me) != 'undefined' && me.id == keleres.player;

    $('.keleres-home').empty();
    $('#keleres-choice').toggle(!!keleres && keleres.options.length > 1 && (is_mine || IS_ADMIN));
    if (!keleres) return;

    let home = keleres.home ? t(keleres.home.faction) : t('not chosen yet');
    if (!keleres.options.length) home = t('none of them is free');
    $('#player-' + keleres.player + ' .keleres-home').text(t('Home system: %s', home)).append('<br />');

    $('#keleres-help').text(
        (is_mine ? t('You play the Council Keleres.') : t('%s plays the Council Keleres.', find_player(keleres.player).name))
        + ' ' + t('Choose the faction whose home system, tokens and hero they use:')
    );
    $('#keleres-options').empty();
    for (const option of keleres.options) {
        const chosen = !!keleres.home && keleres.home.faction == option.faction;
        $('<button type="button" class="small">')
            .text((chosen ? '✓ ' : '') + t(option.faction) + ' (' + option.planets + ')')
            .attr('aria-pressed', chosen)
            .on('click', () => choose_keleres_home(option.faction))
            .appendTo('#keleres-options');
    }
}

function choose_keleres_home(faction) {
    loading();
    $.ajax({
        type: 'POST',
        url: window.routes.keleres,
        dataType: 'json',
        data: {id: draft.id, home: faction, secret: localStorage.getItem('secret_' + draft.id), admin: admin_secret()},
        success: function (resp) {
            window.draft = resp.draft;
            refresh();
            if ($('#map').hasClass('active')) generate_map();
        }
    });
}

/** One of three factions has to stay free for the Council Keleres */
function render_blocked_factions() {
    const blocked = draft.blocked_factions || [];

    $('.blocked-help').remove();
    $('.faction.option').each(function () {
        const is_blocked = blocked.includes($(this).data('faction'));
        $(this).toggleClass('blocked', is_blocked);
        if ($(this).hasClass('picked')) return;

        $(this).find('button.draft').prop('disabled', is_blocked);
        if (is_blocked) {
            $('<p class="blocked-help">').text(
                $(this).data('faction') == 'The Council Keleres'
                    ? t("Can't be picked: Mentak, Xxcha and Argent are taken, so they have no home system")
                    : t("Can't be picked: the Council Keleres need this home system")
            ).appendTo(this);
        }
    });
}

function session_status() {
    const admin = localStorage.getItem('admin_' + draft.id);
    const secret = localStorage.getItem('secret_' + draft.id);

    if (!admin && !secret) {
        $('#current-session').hide();
        return;
    }

    $('#current-session').show();
    if (admin) {
        $('#session-popup #admin').show();
        $('#session-popup #admin #popup-admin-passkey').text(admin);
        $('#current-session-admin').show();
        $('#current-session-admin').find('strong').text(admin);
    } else {
        $('#current-session-admin').hide();
    }

    if (secret) {
        $('#popup-passkey').text(secret);
        $('#current-session-player').show();
        $('#current-session-player').find('strong').text(secret);
    } else {
        $('#session-popup #user').hide();
        $('#current-session-player').hide();
    }

}

function toggle_regen(is_possible) {
    // the options are missing if the draft was already going on when this page was opened
    const is_visible = is_possible && $('#regen-options').length > 0;
    $('#nav a[href="#regen"], .regen-help').toggleClass('gone', !is_visible);
    if (!is_visible && $('#regen').hasClass('active')) open_tab('draft');

    // other tables have the same slices and factions
    const only_order = window.shares_options && !IS_ORGANISER;
    $('#shuffle_slices, #shuffle_factions').prop('disabled', only_order).parent().toggleClass('disabled', only_order);
    $('#only-order-help').toggle(only_order);
}

/** Names can contain anything */
function escape_html(text) {
    return $('<div>').text(text).html();
}

function ordinal(number) {
    if (document.documentElement.lang === 'de') return number + '.';

    let ends = ['th', 'st', 'nd', 'rd', 'th', 'th', 'th', 'th', 'th', 'th'];
    if (((number % 100) >= 11) && ((number % 100) <= 13))
        return number + 'th';
    else
        return number + ends[number % 10];
}

function reset_draft() {
    // Reset displayed choices
    $('.pick').text('').addClass('empty');
    $('.player-icon').each((_, el) => $(el).text($(el).data('order')));
    $('.drafted-by').html("").hide();
    $('button.draft').prop('disabled', false);
    $('.option').removeClass('picked');
    $('#done').removeClass('show');
}

let mapRotation = 0;
function rotateMap(direction) {
    mapRotation = (mapRotation + direction) % 6;
    $('#mapview-hyperlane .map').attr('data-rotate', mapRotation);
    fit_map();
}