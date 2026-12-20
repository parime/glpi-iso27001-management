# shellcheck shell=bash
# Issue #1637 : historique des exécutions de sauvegarde d'un actif. Lecteur : celui de l'entité A
# seulement ; sans droit : page refusée. Fragment chargé par tests/security/access-matrix.sh.
readable "front/backupcoverage.php?history=Computer&id=$(id computer_A)"
if [ "$ROLE" = reader ]; then
  contains "historique des sauvegardes : execution de A" "Execution sauvegarde securite A" oui \
    "$(body "$P/backupcoverage.php?history=Computer&id=$(id computer_A)")"
  contains "historique des sauvegardes : ordinateur de B refuse" "Execution sauvegarde securite B" non \
    "$(body "$P/backupcoverage.php?history=Computer&id=$(id computer_B)")"
  contains "historique des sauvegardes : type d'objet refuse" "Execution sauvegarde securite" non \
    "$(body "$P/backupcoverage.php?history=User&id=$(id computer_A)")"
fi
