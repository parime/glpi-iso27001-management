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
 *   RGAA 11.1). Rien n'est deviné s'il y a plusieurs champs ;
 * - titres : niveau annoncé sans saut (aria-level), sur les pages du plugin (WCAG 1.3.1, RGAA 9.1) ;
 * - champ de date de GLPI : le champ visible prend le nom de son libellé (WCAG 4.1.2, RGAA 11.1) ;
 * - texte d'aide (form-hint, form-text) : relié par aria-describedby au seul champ de son bloc
 *   (WCAG 1.3.1, RGAA 11.1) ;
 * - champ refusé par le navigateur à l'envoi : aria-invalid et message écrit sous le champ, relié par
 *   aria-describedby, retiré dès que la valeur convient (WCAG 3.3.1 et 3.3.3, RGAA 11.10) ;
 * - cadre qui défile en largeur sans rien contenir d'atteignable au clavier : il le devient, avec un nom
 *   (WCAG 2.1.1, RGAA 7.3) ;
 * - explication donnée par une infobulle (attribut title d'un badge ou d'un texte) : le premier élément
 *   qui la porte s'atteint au clavier et l'affiche ; Échap la ferme (WCAG 1.4.13 et 2.1.1, RGAA 10.13).
 *   Les répétitions du même texte avec la même explication n'ajoutent pas d'arrêt à la touche Tab.
 *
 * GrcManagerA11y.chart(élément) : graphique echarts dont les textes et les axes suivent la palette de GLPI
 * (gris foncé illisible sur les palettes sombres sinon, WCAG 1.4.3 et 1.4.11) et qui suit la largeur de
 * son cadre. GrcManagerA11y.drawChart(fonction) : charge echarts si besoin, puis dessine.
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

    // Couleurs du texte de la page, pour que les graphiques restent lisibles avec toutes les palettes.
    const chart = function (node) {
        const color = window.getComputedStyle(node).color;
        const axis = {
            axisLabel: {color: color},
            axisName: {color: color},
            nameTextStyle: {color: color},
            axisLine: {lineStyle: {color: color}},
        };
        const instance = window.echarts.init(node, {
            textStyle: {color: color},
            title: {textStyle: {color: color}, subtextStyle: {color: color}},
            legend: {textStyle: {color: color}},
            gauge: {title: {color: color}, axisLabel: {color: color}, detail: {color: color}},
            radar: axis,
            categoryAxis: axis,
            valueAxis: axis,
            timeAxis: axis,
        });
        // Zoom, écran étroit, onglet ouvert après coup : le dessin suit la largeur de son cadre.
        node.style.overflow = 'hidden';
        if (typeof window.ResizeObserver === 'function') {
            new window.ResizeObserver(function () { instance.resize(); }).observe(node);
        }

        return instance;
    };

    // echarts, fourni par GLPI, n'est chargé que par les pages qui dessinent un graphique.
    const drawChart = function (draw) {
        if (typeof window.echarts !== 'undefined') {
            draw();
            return;
        }
        let script = document.getElementById('grcmanager-echarts');
        if (script === null) {
            script = document.createElement('script');
            script.id = 'grcmanager-echarts';
            script.src = window.CFG_GLPI.root_doc + '/lib/echarts.min.js';
            document.head.appendChild(script);
        }
        script.addEventListener('load', draw);
    };

    window.GrcManagerA11y = {announce: announce, chart: chart, drawChart: drawChart};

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
    let nextId = 0;
    const identify = function (node, prefix) {
        if (node.id === '') {
            nextId += 1;
            node.id = 'grcmanager-' + prefix + '-' + String(nextId);
        }
        return node.id;
    };
    // Une liste select2 cache le champ d'origine : la description va aussi sur l'élément qui a le focus.
    const focusTargets = function (field) {
        const next = field.nextElementSibling;
        const selection = next !== null && next.classList.contains('select2-container')
            ? next.querySelector('.select2-selection') : null;
        return selection === null ? [field] : [field, selection];
    };
    const describe = function (field, id, add) {
        focusTargets(field).forEach(function (node) {
            const ids = (node.getAttribute('aria-describedby') || '').split(/\s+/).filter(function (value) {
                return value !== '' && value !== id;
            });
            if (add) {
                ids.push(id);
            }
            if (ids.length === 0) {
                node.removeAttribute('aria-describedby');
            } else {
                node.setAttribute('aria-describedby', ids.join(' '));
            }
        });
    };
    const fieldSelector = 'select, textarea, input:not([type="hidden"]):not([type="submit"]):not([type="button"])'
        + ':not(.select2-search__field)';
    const linkHint = function (hint) {
        hint.setAttribute('data-grc-hint', '');
        if (hint.parentElement === null || (hint.id !== '' && document.querySelector('[aria-describedby~="' + CSS.escape(hint.id) + '"]') !== null)) {
            return;
        }
        const fields = Array.prototype.filter.call(hint.parentElement.querySelectorAll(fieldSelector), function (field) {
            return (field.compareDocumentPosition(hint) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0;
        });
        if (fields.length === 1) {
            describe(fields[0], identify(hint, 'hint'), true);
        }
    };

    // Champs refusés par le navigateur : la bulle native disparaît, le message écrit sous le champ reste.
    const errors = new WeakMap();
    const setInvalid = function (field, invalid) {
        focusTargets(field).forEach(function (node) {
            if (invalid) {
                node.setAttribute('aria-invalid', 'true');
            } else {
                node.removeAttribute('aria-invalid');
            }
        });
    };
    const clearError = function (field) {
        const message = errors.get(field);
        if (message !== undefined) {
            describe(field, message.id, false);
            message.remove();
            errors.delete(field);
            setInvalid(field, false);
        }
    };
    const showError = function (field) {
        let message = errors.get(field);
        if (message === undefined) {
            message = document.createElement('div');
            message.className = 'grcmanager-field-error';
            identify(message, 'error');
            // Sous le groupe du champ (unité, bouton...), la liste select2 ou l'étiquette d'une case.
            const next = field.nextElementSibling;
            const anchor = field.closest('.input-group, .form-check')
                || (next !== null && next.classList.contains('select2-container') ? next : field);
            anchor.insertAdjacentElement('afterend', message);
            errors.set(field, message);
            describe(field, message.id, true);
        }
        message.textContent = field.validationMessage;
        setInvalid(field, true);
    };
    const watchErrors = function () {
        // « invalid » ne remonte pas : écouté à la descente.
        document.addEventListener('invalid', function (event) {
            const field = event.target;
            if (field instanceof HTMLElement && field.getClientRects().length > 0 && isOurs(field)) {
                showError(field);
            }
        }, true);
        const recheck = function (event) {
            const field = event.target;
            if (!(field instanceof HTMLElement) || !errors.has(field)) {
                return;
            }
            // validity ne relance pas l'événement « invalid », au contraire de checkValidity().
            if (field.validity.valid) {
                clearError(field);
            } else {
                showError(field);
            }
        };
        document.addEventListener('input', recheck);
        document.addEventListener('change', recheck);
        // select2 prévient par un événement jQuery, que addEventListener ne reçoit pas.
        if (typeof window.jQuery === 'function') {
            window.jQuery(document).on('change', 'select', recheck);
        }
    };

    const focusable = 'a[href], button:not([disabled]), input:not([type="hidden"]), select, textarea, [tabindex="0"]';
    const nameScroller = function (box) {
        const added = box.hasAttribute('data-grc-scroller');
        const scrolls = box.scrollWidth > box.clientWidth + 1 && box.clientWidth > 0;
        if (added && !scrolls) {
            ['tabindex', 'role', 'aria-label', 'data-grc-scroller'].forEach(function (name) { box.removeAttribute(name); });
        }
        if (added || !scrolls || box.hasAttribute('tabindex') || box.querySelector(focusable) !== null) {
            return;
        }
        const card = box.closest('.card, section');
        const heading = card === null ? null : card.querySelector('.card-title, h2, h3, h4');
        const caption = box.querySelector('caption');
        const name = [caption, heading, document.querySelector('h1')].map(function (node) {
            return node === null ? '' : node.textContent.replace(/\s+/g, ' ').trim();
        }).find(function (text) { return text !== ''; });
        box.setAttribute('data-grc-scroller', '');
        box.setAttribute('tabindex', '0');
        if (name !== undefined && !box.hasAttribute('role')) {
            box.setAttribute('role', 'region');
            box.setAttribute('aria-label', name);
        }
    };

    // Infobulles : l'attribut title reste (lu par les lecteurs d'écran) ; le texte s'affiche au focus.
    const tipSelector = 'span[title], small[title], code[title], th[title], td[title], div.badge[title], [data-bs-original-title]:is(span, small, code, th, td)';
    const tipText = function (node) {
        return (node.getAttribute('title') || node.getAttribute('data-bs-original-title') || '').replace(/\s+/g, ' ').trim();
    };
    const setTip = function (node, known) {
        const help = tipText(node);
        const text = node.textContent.replace(/\s+/g, ' ').trim();
        // Dans un lien, un bouton ou un libellé, l'élément parent a déjà le focus.
        if (help === '' || help === text || node.hasAttribute('tabindex') || node.classList.contains('select2-selection__rendered')
            || node.querySelector(focusable) !== null
            || node.closest('a, button, label, summary, .select2-container, .flatpickr-calendar, [role="tab"], [aria-hidden="true"]') !== null) {
            return;
        }
        const key = text + '\n' + help;
        if (!known.has(key)) {
            known.add(key);
            node.setAttribute('tabindex', '0');
            node.setAttribute('data-grc-tip', '');
        }
    };
    const setTips = function () {
        const known = new Set();
        document.querySelectorAll('[data-grc-tip]').forEach(function (node) {
            if (node.getClientRects().length > 0) {
                known.add(node.textContent.replace(/\s+/g, ' ').trim() + '\n' + tipText(node));
            }
        });
        document.querySelectorAll(tipSelector).forEach(function (node) {
            if (node.getClientRects().length > 0 && isOurs(node)) {
                setTip(node, known);
            }
        });
    };
    const watchTips = function () {
        const bubble = document.createElement('div');
        bubble.className = 'grcmanager-tip';
        bubble.setAttribute('aria-hidden', 'true');
        bubble.hidden = true;
        document.body.appendChild(bubble);
        const hide = function () { bubble.hidden = true; };
        document.addEventListener('focusin', function (event) {
            const node = event.target;
            // GLPI affiche déjà au focus les infobulles de Bootstrap.
            if (!(node instanceof HTMLElement) || !node.hasAttribute('data-grc-tip') || node.dataset.bsToggle === 'tooltip') {
                hide();
                return;
            }
            bubble.textContent = tipText(node);
            bubble.hidden = false;
            const box = node.getBoundingClientRect();
            const below = box.bottom + 6 + bubble.offsetHeight <= window.innerHeight;
            const left = Math.min(box.left, document.documentElement.clientWidth - bubble.offsetWidth - 8);
            bubble.style.left = String(Math.max(8, left)) + 'px';
            bubble.style.top = String(below ? box.bottom + 6 : Math.max(8, box.top - bubble.offsetHeight - 6)) + 'px';
        });
        document.addEventListener('focusout', hide);
        document.addEventListener('scroll', hide, true);
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                hide();
            }
        });
    };

    // Titres sans saut de niveau (WCAG 1.3.1, RGAA 9.1) : ceux des formulaires génériques de GLPI passent de h1 à
    // h3 ou h4. Le niveau annoncé est corrigé par aria-level ; deux titres de même rang gardent le même niveau.
    const setLevels = function () {
        if (!pluginPage) {
            return;
        }
        const parents = [];
        document.querySelectorAll('main#page :is(h1, h2, h3, h4, h5, h6)').forEach(function (heading) {
            if (heading.getClientRects().length === 0 || (heading.hasAttribute('aria-level') && !heading.hasAttribute('data-grc-level'))) {
                return;
            }
            const own = Number(heading.tagName.charAt(1));
            while (parents.length > 0 && parents[parents.length - 1].own >= own) {
                parents.pop();
            }
            const level = parents.length === 0 ? own : Math.min(own, parents[parents.length - 1].level + 1);
            parents.push({own: own, level: level});
            if (level === own) {
                heading.removeAttribute('aria-level');
                heading.removeAttribute('data-grc-level');
            } else {
                heading.setAttribute('aria-level', String(level));
                heading.setAttribute('data-grc-level', '');
            }
        });
    };

    // GLPI : l'infobulle du filtre de la chronologie ou des volets (incidents) nomme un bloc sans rôle, que les lecteurs
    // d'écran ignorent, et laisse sans nom le bouton qu'il contient.
    const nameWrapper = function (wrapper) {
        const buttons = wrapper.querySelectorAll('button:not([aria-label]):not([title])');
        const name = wrapper.getAttribute('aria-label') || wrapper.getAttribute('title')
            || wrapper.getAttribute('data-bs-original-title') || '';
        wrapper.setAttribute('role', 'group');
        buttons.forEach(function (button) {
            if (name !== '' && button.textContent.trim() === '') {
                button.setAttribute('aria-label', name);
            }
        });
    };
    // Champ de date de GLPI : le champ visible, créé par flatpickr, n'a ni nom ni libellé.
    const nameDate = function (input) {
        const field = input.closest('.form-field');
        const label = field === null ? null : field.querySelector('label');
        if (label !== null && input.labels.length === 0) {
            input.setAttribute('aria-label', label.textContent.replace(/\*/g, '').replace(/\s+/g, ' ').trim());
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
        each('.form-hint:not([data-grc-hint]), .form-text:not([data-grc-hint])', linkHint);
        each('.table-responsive, .overflow-auto, pre, :has(> table.table)', nameScroller);
        setTips();
        setLevels();
        each('.filter-timeline > div[data-bs-toggle="tooltip"]:not([role])', nameWrapper);
        each('span[data-bs-toggle="tooltip"]:not([role]):has(> button.switch-panel-width)', nameWrapper);
        each('.flatpickr input:not([type="hidden"]):not([aria-label])', nameDate);
    };
    const watchContent = function () {
        let timer = null;
        const later = function () {
            window.clearTimeout(timer);
            timer = window.setTimeout(complete, 200);
        };
        complete();
        new MutationObserver(later).observe(document.body, {subtree: true, childList: true});
        // Largeur changée, onglet ou bloc ouvert : d'autres cadres défilent, d'autres textes sont visibles.
        window.addEventListener('resize', later);
        document.addEventListener('shown.bs.tab', later);
        document.addEventListener('shown.bs.collapse', later);
        document.addEventListener('toggle', later, true);
    };

    const start = function () {
        polite = region('status');
        assertive = region('alert');
        watchMessages();
        watchFilters();
        watchHeading();
        watchErrors();
        watchTips();
        watchContent();
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
