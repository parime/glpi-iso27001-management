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

use GlpiPlugin\Grcmanager\ControlTest;
use GlpiPlugin\Grcmanager\ImportUndo\SbomType;
use GlpiPlugin\Grcmanager\ProductSbom;
use GlpiPlugin\Grcmanager\SbomLicense;
use GlpiPlugin\Grcmanager\Services\Control\EvidenceUploadRules;
use GlpiPlugin\Grcmanager\Services\Sbom\SbomParser;

// Issue #1114 : point d'envoi des formulaires de l'onglet (POST), sans écran propre ; ouvert
// directement, il répond « requête invalide » au lieu de renvoyer vers l'accueil.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

// Issue #869 : import d'une nomenclature (SBOM) ou d'un document VEX, déclaration VEX saisie et
// suppressions, depuis l'onglet « SBOM et VEX » d'une application (seul écran qui poste ici).
// Droit : mise à jour du plugin, vérifiée avant toute lecture ; l'application doit être visible
// par la personne (droit natif ET entité, can()). Jeton CSRF vérifié par GLPI.
// Issue #1443 : le même formulaire sert l'onglet de la fiche fournisseur (suppliers_id) ; le
// fournisseur doit alors être visible par la personne (droit natif ET entité, can()).
if (!ProductSbom::canView() && !ProductSbom::canViewSupplier()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
Session::checkRight(\GlpiPlugin\Grcmanager\Install\Installer::RIGHT_NAME, UPDATE);

/** Application visible par la personne, ou page introuvable. */
$checkAppliance = static function (int $appliancesId): void {
    if ($appliancesId <= 0 || !ProductSbom::canView() || !(new Appliance())->can($appliancesId, READ)) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
};

/** Propriétaire (application ou fournisseur) visible par la personne, ou page introuvable. */
$checkOwner = static function (array $owner) use ($checkAppliance): void {
    [$field, $id] = $owner;
    if ($field !== ProductSbom::OWNER_SUPPLIER) {
        $checkAppliance($id);

        return;
    }
    if ($id <= 0 || !ProductSbom::canViewSupplier() || !(new Supplier())->can($id, READ)) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
};

/** Contenu du fichier envoyé, ou null après un message d'erreur. */
$readUpload = static function (string $field): ?string {
    $file = $_FILES[$field] ?? null;
    $error = is_array($file)
        ? EvidenceUploadRules::uploadError(
            is_int($file['error'] ?? null) ? $file['error'] : UPLOAD_ERR_NO_FILE,
            is_int($file['size'] ?? null) ? $file['size'] : 0,
            SbomParser::MAX_BYTES
        )
        : EvidenceUploadRules::ERROR_EMPTY;
    if ($error !== null || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
        Session::addMessageAfterRedirect(
            htmlescape(ControlTest::uploadErrorMessage($error ?? EvidenceUploadRules::ERROR_FAILED)),
            false,
            ERROR
        );

        return null;
    }

    return (string) file_get_contents($file['tmp_name']);
};

/** Nom du fichier envoyé, sans chemin. */
$uploadName = static fn (string $field): string => is_string($_FILES[$field]['name'] ?? null)
    ? basename($_FILES[$field]['name']) : '';

/**
 * Issue #1679 : déclarations déjà enregistrées gardées (VEX reçu à part, ou document plus récent).
 *
 * @param array<string, mixed> $result
 */
$keptMessage = static function (array $result): string {
    $kept = (int) ($result['kept'] ?? 0);

    return $kept > 0 ? ' ' . sprintf(
        __(
            '%d statement(s) already recorded were kept: a separate or more recent VEX document prevails.',
            'grcmanager'
        ),
        $kept
    ) : '';
};

$appliancesId = (int) ($_POST['appliances_id'] ?? 0);
$suppliersId = (int) ($_POST['suppliers_id'] ?? 0);
$version = is_string($_POST['product_version'] ?? null) ? $_POST['product_version'] : '';

// Issue #1443 : SBOM, VEX et déclaration d'un fournisseur.
if ($suppliersId > 0 && (isset($_POST['import_sbom']) || isset($_POST['import_vex']) || isset($_POST['declare']))) {
    $checkOwner([ProductSbom::OWNER_SUPPLIER, $suppliersId]);
    $productKey = is_string($_POST['product_key'] ?? null) ? $_POST['product_key'] : '';
    if (isset($_POST['import_sbom'])) {
        $content = $readUpload('sbom_file');
        if ($content !== null) {
            $name = $uploadName('sbom_file');
            $result = SbomType::track(
                ProductSbom::OWNER_SUPPLIER,
                $suppliersId,
                $name,
                static fn (): array => ProductSbom::importSupplierSbom($suppliersId, $version, $content, $name)
            );
            if ($result['error'] !== '') {
                Session::addMessageAfterRedirect(htmlescape(ProductSbom::errorMessage($result['error'])), false, ERROR);
            } else {
                Session::addMessageAfterRedirect(htmlescape(sprintf(
                    __(
                        'SBOM imported: %1$d component(s), %2$d vulnerability(ies) cited, %3$d VEX statement(s).',
                        'grcmanager'
                    ),
                    $result['components'],
                    $result['vulnerabilities'],
                    $result['statements']
                ) . $keptMessage($result) . ' ' . (ProductSbom::matchLabels()[$result['match']] ?? '')
                    . ($result['replaced']
                        ? ' ' . __('The previous SBOM of this version was replaced.', 'grcmanager')
                        : '')));
            }
        }
    } elseif (isset($_POST['import_vex'])) {
        $content = $readUpload('vex_file');
        if ($content !== null) {
            $result = SbomType::track(
                ProductSbom::OWNER_SUPPLIER,
                $suppliersId,
                $uploadName('vex_file'),
                static fn (): array => ProductSbom::importSupplierVex($suppliersId, $productKey, $version, $content)
            );
            if ($result['error'] !== '') {
                Session::addMessageAfterRedirect(htmlescape(ProductSbom::errorMessage($result['error'])), false, ERROR);
            } else {
                Session::addMessageAfterRedirect(htmlescape(sprintf(
                    __('VEX document imported: %d statement(s).', 'grcmanager'),
                    $result['statements']
                ) . $keptMessage($result)));
            }
        }
    } else {
        $error = ProductSbom::declare($suppliersId, $_POST, ProductSbom::OWNER_SUPPLIER);
        if ($error !== '') {
            Session::addMessageAfterRedirect(htmlescape(ProductSbom::errorMessage($error)), false, ERROR);
        } else {
            Session::addMessageAfterRedirect(htmlescape(__('VEX statement saved.', 'grcmanager')));
        }
    }
    Html::back();
}

// Issue #1443 : logiciel du parc choisi à la main pour une nomenclature de fournisseur.
if (isset($_POST['link_software'])) {
    $sbomsId = (int) ($_POST['sboms_id'] ?? 0);
    $owner = ProductSbom::ownerOfSbom($sbomsId);
    if ($owner[0] !== ProductSbom::OWNER_SUPPLIER) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
    $checkOwner($owner);
    $error = ProductSbom::linkSoftware($sbomsId, (int) ($_POST['softwares_id'] ?? 0));
    if ($error !== '') {
        Session::addMessageAfterRedirect(htmlescape(ProductSbom::errorMessage($error)), false, ERROR);
    } else {
        Session::addMessageAfterRedirect(htmlescape(__('Software of the inventory saved.', 'grcmanager')));
    }
    Html::back();
}

if (isset($_POST['import_sbom'])) {
    $checkAppliance($appliancesId);
    $content = $readUpload('sbom_file');
    if ($content !== null) {
        $name = $uploadName('sbom_file');
        $result = SbomType::track(
            ProductSbom::OWNER_APPLIANCE,
            $appliancesId,
            $name,
            static fn (): array => ProductSbom::importSbom($appliancesId, $version, $content, $name)
        );
        if ($result['error'] !== '') {
            Session::addMessageAfterRedirect(htmlescape(ProductSbom::errorMessage($result['error'])), false, ERROR);
        } else {
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __(
                    'SBOM imported: %1$d component(s), %2$d vulnerability(ies) cited, %3$d VEX statement(s).',
                    'grcmanager'
                ),
                $result['components'],
                $result['vulnerabilities'],
                $result['statements']
            ) . $keptMessage($result)));
        }
    }
    Html::back();
}

if (isset($_POST['import_vex'])) {
    $checkAppliance($appliancesId);
    $content = $readUpload('vex_file');
    if ($content !== null) {
        $result = SbomType::track(
            ProductSbom::OWNER_APPLIANCE,
            $appliancesId,
            $uploadName('vex_file'),
            static fn (): array => ProductSbom::importVex($appliancesId, $version, $content)
        );
        if ($result['error'] !== '') {
            Session::addMessageAfterRedirect(htmlescape(ProductSbom::errorMessage($result['error'])), false, ERROR);
        } else {
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('VEX document imported: %d statement(s).', 'grcmanager'),
                $result['statements']
            ) . $keptMessage($result)));
        }
    }
    Html::back();
}

if (isset($_POST['declare'])) {
    $checkAppliance($appliancesId);
    $error = ProductSbom::declare($appliancesId, $_POST);
    if ($error !== '') {
        Session::addMessageAfterRedirect(htmlescape(ProductSbom::errorMessage($error)), false, ERROR);
    } else {
        Session::addMessageAfterRedirect(htmlescape(__('VEX statement saved.', 'grcmanager')));
    }
    Html::back();
}

if (isset($_POST['delete_sbom'])) {
    $sbomsId = (int) ($_POST['sboms_id'] ?? 0);
    $checkOwner(ProductSbom::ownerOfSbom($sbomsId));
    ProductSbom::deleteSbom($sbomsId);
    Session::addMessageAfterRedirect(htmlescape(__('SBOM deleted.', 'grcmanager')));
    Html::back();
}

if (isset($_POST['delete_statement'])) {
    $statementsId = (int) ($_POST['statements_id'] ?? 0);
    $checkOwner(ProductSbom::ownerOfStatement($statementsId));
    ProductSbom::deleteStatement($statementsId);
    Session::addMessageAfterRedirect(htmlescape(__('VEX statement deleted.', 'grcmanager')));
    Html::back();
}

// Issue #1446 : dérogation (#170) rattachée au constat de licence d'un composant, ou détachée. La
// dérogation doit être lisible par la personne (droit des dérogations et entité), vérifié par
// SbomLicense::linkWaiver(). Issue #1679 : aussi pour un composant d'une nomenclature de fournisseur.
if (isset($_POST['link_license_waiver'])) {
    $owner = $suppliersId > 0
        ? [ProductSbom::OWNER_SUPPLIER, $suppliersId]
        : [ProductSbom::OWNER_APPLIANCE, $appliancesId];
    $checkOwner($owner);
    $error = SbomLicense::linkWaiver(
        $owner[1],
        is_string($_POST['component'] ?? null) ? $_POST['component'] : '',
        is_string($_POST['component_version'] ?? null) ? $_POST['component_version'] : '',
        (int) ($_POST['plugin_grcmanager_waivers_id'] ?? 0),
        $owner[0]
    );
    if ($error !== '') {
        Session::addMessageAfterRedirect(htmlescape(SbomLicense::errorMessage($error)), false, ERROR);
    } else {
        Session::addMessageAfterRedirect(htmlescape(__('Waiver attached to the component.', 'grcmanager')));
    }
    Html::back();
}

if (isset($_POST['unlink_license_waiver'])) {
    $linksId = (int) ($_POST['license_waivers_id'] ?? 0);
    $checkOwner(SbomLicense::ownerOfLink($linksId));
    SbomLicense::unlinkWaiver($linksId);
    Session::addMessageAfterRedirect(htmlescape(__('Waiver detached from the component.', 'grcmanager')));
    Html::back();
}

Html::back();
