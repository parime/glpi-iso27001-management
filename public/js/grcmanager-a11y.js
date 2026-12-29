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
 * Accessibilité, issue #1076 : messages annoncés aux lecteurs d'écran (WCAG 4.1.3, RGAA 7.5).
 *
 * Un message qui apparaît après une action en JavaScript n'est lu que s'il s'écrit dans une zone
 * role="status" (ou role="alert") déjà présente et visible au chargement. Ce script, chargé sur
 * toutes les pages, en pose deux, masquées à l'écran, et les remplit :
 * - GrcManagerA11y.announce(texte, estUneErreur) pour les scripts des gabarits ;
 * - seul, quand un message role="status" ou role="alert" du plugin, caché au chargement (classe
 *   d-none, attribut hidden), devient visible ou change de texte alors qu'il était caché ;
 * - seul, après la saisie dans un filtre de liste (champ .grcmanager-ref-filter ou data-grc-filter)
 *   : nombre de lignes encore affichées dans la liste visée (data-target ou data-grc-filter).
 *
 * Titre h1 unique des pages du plugin (WCAG 1.3.1 et 2.4.6, RGAA 9.1) : le h1 masqué posé par
 * Menu::header() s'efface quand l'en-tête de fiche de GLPI, chargé en AJAX, apporte le sien ; une
 * page du plugin restée sans h1 (fiche d'un nouvel élément sans en-tête GLPI) en reçoit un, masqué,
 * au nom de la page (titre de l'onglet du navigateur).
 *
 * Issue #663 : compléments communs à tous les gabarits, posés sur le contenu du plugin au chargement
 * et à l'arrivée de chaque onglet, sans jamais remplacer un attribut déjà écrit par un gabarit :
 * - en-têtes de tableau : scope="col" ou scope="row" (WCAG 1.3.1, RGAA 5.7) ;
 * - icônes : aria-hidden quand elles décorent un texte, role="img" et nom accessible quand elles
 *   portent seules une information donnée par leur infobulle (WCAG 1.1.1, RGAA 1.1) ;
 * - libellé sans attribut for : relié au seul champ qui le suit dans le même bloc (WCAG 1.3.1,
 *   RGAA 11.1). Rien n'est deviné s'il y a plusieurs champs.
 */
(function () {
    'use strict';

    const domain = 'grcmanager';
    let polite = null;
    let assertive = null;

    const region = function (role) {
        const node = document.createElement('div');
        node.className = 'visually-hidden grcmanager-live-region';
        node.setAttribute('role', role);
        node.setAttribute('aria-live', role === 'alert' ? 'assertive' : 'polite');
        node.setAttribute('aria-atomic', 'true');
        document.body.appendChild(node);
        return node;
    };

    const announce = function (text, isError) {
        const target = isError ? assertive : polite;
        const message = String(text || '').replace(/\s+/g, ' ').trim();
        if (target === null || message === '') {
            return;
        }
        // Vider puis réécrire : un même message répété est relu.
        target.textContent = '';
        window.setTimeout(function () { target.textContent = message; }, 100);
    };

    const isShown = function (node) {
        return !node.hidden && node.getClientRects().length > 0;
    };

    // Messages cachés au chargement (ou à l'arrivée d'un onglet chargé en AJAX) puis révélés par un script.
    const watchMessages = function () {
        const selector = '[role="status"]:not(.grcmanager-live-region), [role="alert"]:not(.grcmanager-live-region)';
        const state = new WeakMap();
        const register = function (root) {
            if (root.matches(selector) && !state.has(root)) {
                state.set(root, isShown(root));
            }
            root.querySelectorAll(selector).forEach(function (node) {
                if (!state.has(node)) {
                    state.set(node, isShown(node));
                }
            });
        };
        const check = function (node) {
            const shown = isShown(node);
            const was = state.get(node);
            state.set(node, shown);
            if (shown && was === false) {
                announce(node.textContent, node.getAttribute('role') === 'alert');
            }
        };
        register(document.body);
        const observer = new MutationObserver(function (mutations) {
            mutations.forEach(function (mutation) {
                if (mutation.type === 'childList') {
                    mutation.addedNodes.forEach(function (node) {
                        if (node.nodeType === 1) {
                            register(node);
                        }
                    });
                }
                const target = mutation.target.nodeType === 1 ? mutation.target : mutation.target.parentElement;
                if (target === null) {
                    return;
                }
                const owner = target.closest(selector);
                if (owner !== null) {
                    check(owner);
                }
                if (mutation.type === 'attributes') {
                    target.querySelectorAll(selector).forEach(check);
                }
            });
        });
        observer.observe(document.body, {
            subtree: true,
            childList: true,
            characterData: true,
            attributes: true,
            attributeFilter: ['class', 'hidden', 'style'],
        });
    };

    // Ligne écartée par le filtre (et non simplement repliée dans un <details> fermé).
    const filteredOut = function (node, list) {
        for (let current = node; current !== null && current !== list.parentElement; current = current.parentElement) {
            if (current.hidden || current.classList.contains('d-none') || current.style.display === 'none') {
                return true;
            }
        }
        return false;
    };

    // Filtres des listes : nombre de lignes encore affichées, une fois la saisie terminée.
    const watchFilters = function () {
        let timer = null;
        document.addEventListener('input', function (event) {
            const input = event.target;
            if (!(input instanceof HTMLInputElement)
                || !(input.classList.contains('grcmanager-ref-filter') || input.hasAttribute('data-grc-filter'))) {
                return;
            }
            const list = document.getElementById(input.getAttribute('data-grc-filter') || input.dataset.target || '');
            if (list === null) {
                return;
            }
            window.clearTimeout(timer);
            timer = window.setTimeout(function () {
                const items = list.querySelectorAll(input.dataset.grcFilterItems || 'tbody tr, li');
                const shown = Array.prototype.filter.call(items, function (item) {
                    return !filteredOut(item, list);
                }).length;
                // Sans pluriel : GLPI sert aux scripts des formes plurielles (CLDR) qui ne correspondent
                // pas à celles des catalogues .po (le français y a trois formes).
                if (typeof window.__ === 'function') {
                    announce(window.__('Lines shown: %d', domain).replace('%d', String(shown)));
                }
            }, 600);
        });
    };

    window.GrcManagerA11y = {announce: announce};

    const pluginPage = window.location.pathname.indexOf('/plugins/grcmanager/') !== -1;
    let headingTimer = null;
    const checkHeading = function () {
        const main = document.querySelector('main#page');
        if (!pluginPage || main === null) {
            return;
        }
        const ours = document.querySelector('h1.grcmanager-page-title');
        const count = document.querySelectorAll('h1').length;
        if (ours !== null && count > 1) {
            ours.remove();
        } else if (count === 0) {
            const heading = document.createElement('h1');
            heading.className = 'visually-hidden grcmanager-page-title';
            heading.textContent = document.title.replace(/ - GLPI$/, '');
            main.insertBefore(heading, main.firstChild);
        }
    };
    const watchHeading = function () {
        if (!pluginPage) {
            return;
        }
        checkHeading();
        new MutationObserver(function () {
            // Doublon retiré aussitôt ; titre ajouté seulement une fois les onglets chargés.
            if (document.querySelectorAll('h1').length > 1) {
                checkHeading();
            }
            window.clearTimeout(headingTimer);
            headingTimer = window.setTimeout(checkHeading, 1500);
        }).observe(document.body, {subtree: true, childList: true});
    };

    // Conteneurs du plugin ailleurs que sur ses pages (onglets GRC des fiches de GLPI).
    const pluginScope = '[class*="grcmanager-"], [id^="grc-"], [id^="grcmanager-"], form[action*="/plugins/grcmanager/"]';
    const isOurs = function (node) {
        if (pluginPage) {
            return node.closest('main#page, .modal') !== null;
        }
        const pane = node.closest('.tab-pane');
        return node.closest(pluginScope) !== null || (pane !== null && pane.querySelector(pluginScope) !== null);
    };
    const setScope = function (cell) {
        const group = cell.parentElement === null ? null : cell.parentElement.parentElement;
        if (group !== null && group.tagName === 'THEAD') {
            cell.setAttribute('scope', cell.colSpan > 1 ? 'colgroup' : 'col');
        } else if (cell.cellIndex === 0 && cell.parentElement.querySelector('td') !== null) {
            cell.setAttribute('scope', 'row');
        }
    };
    const setIcon = function (icon) {
        const name = icon.getAttribute('title') || icon.getAttribute('data-bs-original-title') || '';
        if (name === '') {
            icon.setAttribute('aria-hidden', 'true');
        } else {
            icon.setAttribute('role', 'img');
            icon.setAttribute('aria-label', name);
        }
    };
    const linkLabel = function (label) {
        if (label.querySelector('input, select, textarea') !== null || label.parentElement === null) {
            return;
        }
        const fields = label.parentElement.querySelectorAll(
            'select, textarea, input:not([type="hidden"]):not(.select2-search__field)'
        );
        if (fields.length === 1 && fields[0].id !== '' && fields[0].labels.length === 0
            && (label.compareDocumentPosition(fields[0]) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0) {
            label.htmlFor = fields[0].id;
        }
    };
    // GLPI 11 : l'infobulle du filtre de la chronologie (incidents) nomme un bloc sans rôle, que les lecteurs
    // d'écran ignorent, et laisse sans nom le bouton qu'il contient.
    const nameWrapper = function (wrapper) {
        const button = wrapper.querySelector('button:not([aria-label]):not([title])');
        const name = wrapper.getAttribute('aria-label') || wrapper.getAttribute('title')
            || wrapper.getAttribute('data-bs-original-title') || '';
        wrapper.setAttribute('role', 'group');
        if (button !== null && name !== '' && button.textContent.trim() === '') {
            button.setAttribute('aria-label', name);
        }
    };
    const complete = function () {
        const each = function (selector, action) {
            document.querySelectorAll(selector).forEach(function (node) {
                if (isOurs(node)) {
                    action(node);
                }
            });
        };
        each('th:not([scope]):not([role])', setScope);
        each('i.ti:not([aria-hidden]):not([aria-label]):not([role])', setIcon);
        each('label:not([for])', linkLabel);
        each('.filter-timeline > div[data-bs-toggle="tooltip"]:not([role])', nameWrapper);
    };
    const watchContent = function () {
        let timer = null;
        complete();
        new MutationObserver(function () {
            window.clearTimeout(timer);
            timer = window.setTimeout(complete, 200);
        }).observe(document.body, {subtree: true, childList: true});
    };

    const start = function () {
        polite = region('status');
        assertive = region('alert');
        watchMessages();
        watchFilters();
        watchHeading();
        watchContent();
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
