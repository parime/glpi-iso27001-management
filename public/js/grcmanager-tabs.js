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
 * Issue #1949 : onglet courant toujours visible dans une barre d'onglets qui défile (écran étroit).
 *
 * À l'ouverture, seule la barre défile : ni la page, ni le focus, ni l'annonce des lecteurs d'écran ne
 * changent. Dès que la personne agit sur la barre (clavier, souris, doigt), elle garde la position
 * qu'elle a choisie ; un onglet atteint au clavier est montré en entier.
 */
(function () {
    'use strict';

    const BARS = '.grcmanager-section-nav, .grcmanager-section-subnav, #grc-config-tabs';
    const touched = new WeakSet();

    const showCurrent = function (bar) {
        const current = bar.querySelector('.nav-link.active');
        if (!current || touched.has(bar) || bar.scrollWidth <= bar.clientWidth) {
            return;
        }
        const tab = current.getBoundingClientRect();
        const box = bar.getBoundingClientRect();
        // Onglet courant au milieu : ses voisins restent en vue. Le navigateur s'arrête aux deux bouts.
        bar.scrollLeft += tab.left + tab.width / 2 - box.left - box.width / 2;
    };

    const start = function () {
        const bars = Array.from(document.querySelectorAll(BARS));
        if (bars.length === 0) {
            return;
        }
        const showAll = function () {
            bars.forEach(showCurrent);
        };
        bars.forEach(function (bar) {
            ['focusin', 'wheel', 'pointerdown'].forEach(function (type) {
                bar.addEventListener(type, function () {
                    touched.add(bar);
                }, { passive: true });
            });
            // Clavier seulement (:focus-visible) : le navigateur laisse parfois l'onglet atteint coupé au bord ;
            // à la souris, la barre ne doit pas bouger entre l'appui et le relâchement.
            bar.addEventListener('focusin', function (event) {
                if (event.target.matches(':focus-visible')) {
                    event.target.scrollIntoView({ block: 'nearest', inline: 'nearest' });
                }
            });
        });
        showAll();
        // Les largeurs changent avec la police, le menu replié et la fenêtre.
        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(showAll);
        }
        if (typeof ResizeObserver === 'function') {
            const observer = new ResizeObserver(showAll);
            bars.forEach(function (bar) {
                observer.observe(bar);
            });
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
}());
