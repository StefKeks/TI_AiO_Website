/* Rules overview: choose a part and the expansions, and search the factions and technologies */
(function () {
    document.querySelectorAll('.rules-overview').forEach(function (root) {
        const buttons = root.querySelectorAll('button[data-part]');
        const parts = root.querySelectorAll('.part');

        function showPart(part) {
            parts.forEach(function (element) {
                element.hidden = element.dataset.part !== part;
            });
            buttons.forEach(function (button) {
                button.classList.toggle('active', button.dataset.part === part);
                button.setAttribute('aria-pressed', button.dataset.part === part);
            });
        }

        /** Is it part of the chosen expansions? */
        function isUsed(element, faction) {
            for (let e = element; e && e !== faction.parentElement; e = e.parentElement) {
                if (getComputedStyle(e).display === 'none') return false;
            }
            return true;
        }

        /** Factions are folded, so that the list stays short. While you search they open on their own. */
        function unfold(faction, isFound) {
            if (faction.tagName !== 'DETAILS') return;
            if (isFound && !faction.open) {
                faction.open = true;
                faction.dataset.unfolded = '';
            } else if (!isFound && 'unfolded' in faction.dataset) {
                faction.open = false;
                delete faction.dataset.unfolded;
            }
        }

        function search(part) {
            const input = part.querySelector('.search');
            if (!input) return;
            const text = input.value.trim().toLowerCase();
            const words = text.split(/\s+/).filter(Boolean);
            let found = false;

            part.classList.toggle('searching', words.length > 0);
            part.querySelectorAll('.faction').forEach(function (faction) {
                const title = faction.querySelector('h4').textContent.toLowerCase();
                let any = false;
                faction.classList.remove('no-match');
                faction.querySelectorAll('.technology').forEach(function (technology) {
                    const content = title + ' ' + technology.textContent.toLowerCase();
                    const matches = words.every(function (word) { return content.includes(word); });
                    technology.classList.toggle('no-match', !matches);
                    any = any || (matches && isUsed(technology, faction));
                });
                faction.classList.toggle('no-match', !any);
                unfold(faction, any && text.length > 2);
                found = found || any;
            });
            part.classList.toggle('nothing', !found);
        }

        function searchAll() {
            parts.forEach(search);
        }

        buttons.forEach(function (button) {
            button.addEventListener('click', function () { showPart(button.dataset.part); });
        });
        root.querySelectorAll('input[data-toggle]').forEach(function (input) {
            function toggle() {
                root.classList.toggle('hide-' + input.dataset.toggle, !input.checked);
                searchAll();
            }
            input.addEventListener('change', toggle);
            // browsers remember ticks when you reload the page
            root.classList.toggle('hide-' + input.dataset.toggle, !input.checked);
        });
        parts.forEach(function (part) {
            const input = part.querySelector('.search');
            if (input) input.addEventListener('input', function () { search(part); });
        });

        showPart('game');

        /** Opens everything about one faction, used by the links in the draft */
        window.show_faction = function (name) {
            showPart('factions');
            const part = root.querySelector('.part[data-part="factions"]');
            part.querySelector('.search').value = '';
            search(part);
            part.querySelectorAll('.sheet').forEach(function (sheet) {
                sheet.open = sheet.dataset.faction === name;
                if (sheet.open) sheet.scrollIntoView();
            });
        };
    });
})();