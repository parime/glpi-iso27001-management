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
 * Question posée avant une action qu'on ne peut pas annuler (suppression, retrait) : attribut
 * data-grc-confirm sur le bouton ou sur le formulaire. Écoute sur le document : les onglets chargés
 * après la page et les boutons hors de leur formulaire (attribut « form ») sont couverts.
 */
(function () {
    'use strict';

    // Avant les autres écouteurs, qui désactivent le bouton ou gardent la saisie d'un formulaire envoyé.
    document.addEventListener('submit', function (event) {
        const button = event.submitter || null;
        const holder = button !== null && button.dataset.grcConfirm !== undefined ? button : event.target;
        const text = holder.dataset.grcConfirm;
        if (text !== undefined && text !== '' && !window.confirm(text)) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);
}());
