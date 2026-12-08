# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #874 : page de confiance (élément et destinataire piégés), côté GLPI et page publique.
check "page de confiance (exploitation)" "$P/trustcenter.php"
check "page de confiance publique" "$P/trustcenter.public.php"
check "page de confiance publique avec un lien d'acces" "$P/trustcenter.public.php?t=$(xid trust_token)"
