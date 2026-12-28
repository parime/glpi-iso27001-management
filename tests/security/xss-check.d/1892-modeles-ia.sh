# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1892 : textes pieges des modeles, versions, validations et jeux de donnees d'IA.
AIP='GlpiPlugin%5CGrcmanager%5C'
check "front/aimodel.php (registre des modeles d'IA)"      "$P/aimodel.php"
check "front/aimodel.form.php (fiche piegee)"              "$P/aimodel.form.php?id=$(xid aimodel_xss)"
check "onglet principal du modele"                         "$(tab "${AIP}AiModel" "${AIP}AiModel\$main" "$(xid aimodel_xss)")"
check "onglet Versions et validations du modele"           "$(tab "${AIP}AiModel" "${AIP}AiModelVersion\$1" "$(xid aimodel_xss)")"
check "front/aidataset.php (registre des jeux de donnees)" "$P/aidataset.php"
check "front/aidataset.form.php (fiche piegee)"            "$P/aidataset.form.php?id=$(xid aidataset_xss)"
check "onglet principal du jeu de donnees"                 "$(tab "${AIP}AiDataset" "${AIP}AiDataset\$main" "$(xid aidataset_xss)")"
check "cadre Modeles et jeux de donnees du systeme"        "$(tab "${AIP}AiSystem" "${AIP}AiSystem\$main" "$(id aisystem_1892)")"
