/**
 * Popup to choose a password while claiming a name, or to enter it when logging in again.
 * Used by both the draft and the event page.
 */
let on_claim_password = null;

$(document).ready(function () {
    $('#claim-form').on('submit', function (e) {
        e.preventDefault();
        const callback = on_claim_password;
        const password = $('#claim-password').val().trim();
        close_claim_popup();
        if (callback) callback(password);
    });

    $('#claim-cancel').on('click', close_claim_popup);
});

function ask_claim_password(name, is_login, callback) {
    on_claim_password = callback;
    $('#claim-title').text(is_login ? t('Log in as %s', name) : t('Claim %s', name));
    $('#claim-warning').toggle(!is_login);
    $('#claim-confirm').text(is_login ? t('Log in') : t('Claim'));
    $('#claim-password')
        .val('')
        .prop('required', is_login)
        .attr('placeholder', is_login ? t('Password') : t('Choose a password (optional)'));
    $('#claim-popup').addClass('open');
    $('#claim-password').trigger('focus');
}

function close_claim_popup() {
    on_claim_password = null;
    $('#claim-popup').removeClass('open');
}
