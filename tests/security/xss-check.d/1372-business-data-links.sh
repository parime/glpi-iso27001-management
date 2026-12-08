# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1372 : etude et valeur metier piegees citant la donnee piegee, traitement piege citant la
# donnee piegee : onglet EBIOS RM et onglet du registre des traitements de la donnee, atelier 1 de
# l'etude, fiche du traitement.
check "onglet Usages, EBIOS RM et traitements (donnee piegee)" \
  "$(tab GlpiPlugin%5CGrcmanager%5CBusinessData 'GlpiPlugin%5CGrcmanager%5CBusinessDataEbiosValue$1' "$(xid businessdata)")"
check "onglet Registre des traitements (donnee piegee)" \
  "$(tab GlpiPlugin%5CGrcmanager%5CBusinessData 'GlpiPlugin%5CGrcmanager%5CProcessingActivity$1' "$(xid businessdata)")"
check "atelier 1 de l'etude piegee (donnees metier)" \
  "$(tab GlpiPlugin%5CGrcmanager%5CEbiosStudy 'GlpiPlugin%5CGrcmanager%5CEbiosStudy$1' "$(xid bd_study)")"
check "front/processingactivity.form.php (traitement piege citant la donnee piegee)" \
  "$P/processingactivity.form.php?id=$(xid processing)"
