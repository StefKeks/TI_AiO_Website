/**
 * Sound that tells players it's their turn, and the button to turn it off.
 * Used by the draft and the game tracker.
 */
let audio = null;

$(document).ready(function () {
    // browsers only allow sound after the visitor has done something on the page
    $(document).one('pointerdown keydown', unlock_audio);

    $('#toggle-sound').on('click', function () {
        localStorage.setItem('turn_sound', sound_is_on() ? 'off' : 'on');
        render_sound_button();
        if (sound_is_on()) play_turn_sound();
    });
    render_sound_button();
});

function sound_is_on() {
    return localStorage.getItem('turn_sound') != 'off';
}

function render_sound_button() {
    $('#toggle-sound').attr('aria-pressed', sound_is_on()).find('span').text(sound_is_on() ? t('Sound: on') : t('Sound: off'));
}

function unlock_audio() {
    const AudioContext = window.AudioContext || window.webkitAudioContext;
    if (!audio && AudioContext) audio = new AudioContext();
    if (audio && audio.state == 'suspended') audio.resume();
}

function play_turn_sound() {
    unlock_audio();
    if (!audio) return;

    [523, 659, 784].forEach((frequency, i) => {
        const start = audio.currentTime + i * 0.18;
        const tone = audio.createOscillator();
        const volume = audio.createGain();
        tone.frequency.value = frequency;
        volume.gain.setValueAtTime(0.25, start);
        volume.gain.exponentialRampToValueAtTime(0.001, start + 0.4);
        tone.connect(volume).connect(audio.destination);
        tone.start(start);
        tone.stop(start + 0.4);
    });
}
