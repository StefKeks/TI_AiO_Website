/* Rules overview: choose a part and the expansions, and search the technologies */
(function () {
    document.querySelectorAll('.rules-overview').forEach(function (root) {
        const buttons = root.querySelectorAll('button[data-part]');
        const search = root.querySelector('.search-technologies');

        function showPart(part) {
            root.querySelectorAll('.part').forEach(function (element) {
                element.hidden = element.dataset.part !== part;
            });
            buttons.forEach(function (button) {
                button.classList.toggle('active', button.dataset.part === part);
                button.setAttribute('aria-pressed', button.dataset.part === part);
            });
        }

        function searchTechnologies() {
            const words = search.value.toLowerCase().split(/\s+/).filter(Boolean);
            let found = false;

            root.querySelectorAll('.faction').forEach(function (faction) {
                const title = faction.querySelector('h4').textContent.toLowerCase();
                let any = false;
                faction.querySelectorAll('.technology').forEach(function (technology) {
                    const text = title + ' ' + technology.textContent.toLowerCase();
                    const matches = words.every(function (word) { return text.includes(word); });
                    technology.classList.toggle('no-match', !matches);
                    any = any || (matches && getComputedStyle(technology).display !== 'none');
                });
                faction.classList.toggle('no-match', !any);
                found = found || (any && getComputedStyle(faction).display !== 'none');
            });
            root.classList.toggle('nothing', !found);
            root.classList.toggle('searching', words.length > 0);
        }

        buttons.forEach(function (button) {
            button.addEventListener('click', function () { showPart(button.dataset.part); });
        });
        root.querySelectorAll('input[data-toggle]').forEach(function (input) {
            function toggle() {
                root.classList.toggle('hide-' + input.dataset.toggle, !input.checked);
                searchTechnologies();
            }
            input.addEventListener('change', toggle);
            // browsers remember ticks when you reload the page
            root.classList.toggle('hide-' + input.dataset.toggle, !input.checked);
        });
        search.addEventListener('input', searchTechnologies);

        showPart('game');
    });
})();