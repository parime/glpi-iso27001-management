<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-grc-manager
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager;

namespace GlpiPlugin\Grcmanager;

use Html;
use Session;

/**
 * Retour à la page après un enregistrement.
 *
 * GLPI n'affiche « Élément modifié » que pour un bouton nommé « update » et seulement si une valeur a
 * changé : les autres boutons « Enregistrer » du plugin rechargeaient la page sans rien dire, et on ne
 * savait pas si la saisie était prise en compte.
 */
final class SavedMessage
{
    /** « Enregistré. », sauf si un message (confirmation, avertissement, refus) est déjà prévu. */
    public static function ensure(): void
    {
        if (empty($_SESSION['MESSAGE_AFTER_REDIRECT'])) {
            Session::addMessageAfterRedirect(htmlescape(__('Saved.', 'grcmanager')));
        }
    }

    /** Message, puis page précédente. */
    public static function back(): never
    {
        self::ensure();
        Html::back();
        exit;
    }
}
