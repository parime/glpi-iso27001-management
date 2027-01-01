/*
 * -------------------------------------------------------------------------
 * GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

/*
 * Page de configuration du plugin : sommaire des réglages de l'onglet, et retour sur le bloc qui
 * vient d'être enregistré ou essayé (un onglet peut dépasser dix écrans de haut).
 */
(function () {
    'use strict';

    const KEY = 'grcmanager.config.block';
    const MIN_BLOCKS = 4;

    const titleOf = function (block) {
        const title = block.querySelector('h2, h3, h4, summary .fw-bold, summary strong, .fw-bold');
        if (!title) {
            return '';
        }
        // Le titre seul, sans les badges d'état qui le suivent.
        const copy = title.cloneNode(true);
        copy.querySelectorAll('.badge, .btn, a').forEach(function (node) {
            node.remove();
        });
        return copy.textContent.replace(/\s+/g, ' ').trim();
    };

    const reveal = function (block) {
        const details = block.querySelector(':scope > details');
        if (details) {
            details.open = true;
        }
        block.scrollIntoView({ block: 'start' });
    };

    const buildToc = function (toc, blocks) {
        const list = toc.querySelector('ul');
        blocks.forEach(function (block) {
            const label = titleOf(block);
            if (label === '') {
                return;
            }
            block.id = 'grc-block-' + block.dataset.grcConfigBlock;
            const item = document.createElement('li');
            const link = document.createElement('a');
            link.href = '#' + block.id;
            link.textContent = label;
            link.addEventListener('click', function () {
                reveal(block);
            });
            item.appendChild(link);
            list.appendChild(item);
        });
        toc.hidden = list.children.length < MIN_BLOCKS;
    };

    const start = function () {
        const bar = document.getElementById('grc-config-tabs');
        const container = document.getElementById('grc-config-blocks');
        const toc = document.getElementById('grc-config-toc');
        if (!bar || !container || !toc) {
            return;
        }
        const blocks = Array.from(container.querySelectorAll('[data-grc-config-block]'));
        buildToc(toc, blocks);

        let saved = null;
        try {
            saved = JSON.parse(window.sessionStorage.getItem(KEY) || 'null');
            window.sessionStorage.removeItem(KEY);
        } catch (e) {
            // Stockage du navigateur indisponible : la page s'ouvre en haut, comme avant.
        }
        // Une ancre dans l'adresse garde la priorité.
        if (saved && saved.tab === bar.dataset.current && window.location.hash === '') {
            const block = blocks.find(function (candidate) {
                return candidate.dataset.grcConfigBlock === saved.block;
            });
            if (block) {
                reveal(block);
            }
        }

        // Envoi en phase de bouillonnement : une demande de confirmation refusée ne laisse rien.
        document.addEventListener('submit', function (event) {
            const block = event.target.closest('[data-grc-config-block]');
            if (!block || event.defaultPrevented) {
                return;
            }
            try {
                window.sessionStorage.setItem(KEY, JSON.stringify({
                    tab: bar.dataset.current,
                    block: block.dataset.grcConfigBlock,
                }));
            } catch (e) {
                // Sans stockage, rien à retenir.
            }
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
}());
