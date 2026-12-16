<div class="popup" id="claim-popup">
    <form class="content" id="claim-form">
        <h3 id="claim-title"></h3>
        <div class="password-warning" id="claim-warning">
            <p><strong>&#9888; <?= t('Warning: this password is NOT secure!') ?></strong></p>
            <p>
                <?= t('It\'s saved as plain text, and the person running this site can read it. It\'s only there so you can log in again, for example on your phone.') ?>
                <strong><?= t('Never use a password that you use anywhere else.') ?></strong>
            </p>
        </div>
        <p>
            <input type="text" id="claim-password" maxlength="100" autocomplete="off" aria-labelledby="claim-title" />
        </p>
        <div class="buttons">
            <button type="submit" id="claim-confirm"></button>
            <button type="button" class="quiet" id="claim-cancel"><?= t('Cancel') ?></button>
        </div>
    </form>
</div>
