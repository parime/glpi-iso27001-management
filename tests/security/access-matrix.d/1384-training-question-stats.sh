# shellcheck shell=bash
# Issue #1384 : statistiques par question de la banque d'une formation (page et export CSV).
# Droit de lecture des formations, dans les entites de la session ; taux agreges seulement, aucun
# nom de participant (le compte iso-sans-droit a un quiz sur cette formation).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable "front/trainingquestion.stats.php?trainings_id=$(id training_bank)"

see_stats=non; case $ROLE in reader|limited|general|admin) see_stats=oui ;; esac
stats=$(body "$P/trainingquestion.stats.php?trainings_id=$(id training_bank)")
contains "statistiques par question : questions de la banque" "Question securite banque hameconnage" $see_stats "$stats"
csv=$(body "$P/trainingquestion.stats.php?trainings_id=$(id training_bank)&export=csv")
contains "statistiques par question : export CSV" "Question securite banque hameconnage" $see_stats "$csv"
# Le compte sans droit (iso-sans-droit) est le profil « none » : son nom est dans l'en-tete de ses
# propres pages ; les autres profils ne doivent le voir nulle part.
if [ $see_stats = oui ]; then
  contains "statistiques par question : aucun nom de participant" "iso-sans-droit" non "$stats"
  contains "statistiques par question : export CSV sans nom" "iso-sans-droit" non "$csv"
fi

case $ROLE in
  none)
    expect "statistiques par question : export CSV sans droit" 403 \
      "$(code "$P/trainingquestion.stats.php?trainings_id=$(id training_bank)&export=csv")" ;;
  limited)
    expect "statistiques par question : formation de B" 403 \
      "$(code "$P/trainingquestion.stats.php?trainings_id=$(id training_B)")" ;;
esac
# Sans droit de lecture : 403 avant tout ; avec le droit, sans formation : requete invalide.
no_bank=400; [ "$ROLE" = none ] && no_bank=403
expect "statistiques par question : ouverte sans formation" $no_bank "$(code "$P/trainingquestion.stats.php")"
