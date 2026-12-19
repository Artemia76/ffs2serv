/*
 * Page d'accueil : membres en ligne sur Discord, relus chaque minute à partir de GET /api/discord.
 */
(function () {
    'use strict';

    var root = document.getElementById('discord');
    if (!root) {
        return;
    }

    var REFRESH = 60000;
    var STATUSES = { online: 'En ligne', idle: 'Absent', dnd: 'Ne pas déranger' };
    var count = document.getElementById('discord-count');
    var list = document.getElementById('discord-members');
    var message = document.getElementById('discord-message');

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) { node.className = className; }
        if (text !== undefined) { node.textContent = text; }
        return node;
    }

    function render(data) {
        list.textContent = '';
        count.hidden = !data.available;
        if (!data.available) {
            message.textContent = 'La liste des membres en ligne n\'est pas disponible pour le moment.';
            return;
        }
        count.textContent = data.online + ' en ligne';
        data.members.forEach(function (member) {
            var item = el('li');
            var dot = el('span', 'status-dot ' + member.status);
            dot.title = STATUSES[member.status];
            dot.setAttribute('role', 'img');
            dot.setAttribute('aria-label', STATUSES[member.status]);
            item.appendChild(dot);
            item.appendChild(el('span', 'discord-name', member.name));
            var detail = member.voice ? '🔊 ' + member.voice : member.activity;
            if (detail) { item.appendChild(el('span', 'muted small', detail)); }
            list.appendChild(item);
        });
        var others = data.online - data.members.length;
        message.textContent = !data.online ? 'Personne en ligne sur Discord pour le moment.'
            : others > 0 ? 'et ' + others + (others > 1 ? ' autres membres.' : ' autre membre.') : '';
    }

    function refresh() {
        fetch(root.dataset.api, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (response) {
                if (!response.ok) { throw new Error('HTTP ' + response.status); }
                return response.json();
            })
            .then(render)
            .catch(function () { render({ available: false }); })
            .finally(function () { setTimeout(refresh, document.hidden ? REFRESH * 5 : REFRESH); });
    }

    refresh();
})();
