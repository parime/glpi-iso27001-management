# shellcheck shell=bash
# Issue #883 : banque de questions (onglet de la formation), programme par cycles (onglet Sessions)
# et quiz en ligne de la personne formee (Mes formations, dans les preferences). Les trois pages de
# front/ ne recoivent que des envois de formulaire : ouvertes directement, elles repondent 400.
# Gerer la banque et les cycles exige de modifier la formation, dans les entites de la session ;
# demarrer ou envoyer un quiz n'est permis qu'a la personne elle-meme.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
expect "front/trainingquestion.form.php : ouverte directement" 400 "$(code "$P/trainingquestion.form.php")"
expect "front/trainingcycle.form.php : ouverte directement" 400 "$(code "$P/trainingcycle.form.php")"
expect "front/trainingattempt.form.php : ouverte directement" 400 "$(code "$P/trainingattempt.form.php")"
expect "front/trainingquestion.form.php : envoi sans jeton CSRF" 403 \
  "$(code -d "save_settings=1&trainings_id=$(id training_bank)&questions_per_attempt=2&draw_by_theme=1" "$P/trainingquestion.form.php")"

see_bank=non; case $ROLE in reader|limited|general|admin) see_bank=oui ;; esac
contains "onglet Banque de questions de la formation de A" "Question securite banque hameconnage" $see_bank \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CTraining' 'GlpiPlugin%5CGrcmanager%5CTrainingQuestion$1' "$(id training_bank)")"
contains "onglet Sessions : historique des cycles" "Formation banque securite - cycle 1" $see_bank \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CTraining' 'GlpiPlugin%5CGrcmanager%5CTrainingSession$1' "$(id training_bank)")"

own_quiz=non; [ "$ROLE" = none ] && own_quiz=oui
my_trainings=$(tab Preference 'GlpiPlugin%5CGrcmanager%5CTrainingQuiz$1' 2)
contains "Mes formations : son quiz en cours" "Formation banque securite" $own_quiz "$my_trainings"
contains "Mes formations : questions de son tirage" "grc-quiz-$(id training_attempt)" $own_quiz "$my_trainings"

case $ROLE in
  none|reader)
    expect "banque de questions : reglage sans droit de modifier" 403 \
      "$(code -d "save_settings=1&trainings_id=$(id training_bank)&questions_per_attempt=2&draw_by_theme=1&_glpi_csrf_token=$(csrf)" "$P/trainingquestion.form.php")"
    expect "programme : reglage sans droit de modifier" 403 \
      "$(code -d "save_programme=1&trainings_id=$(id training_bank)&cycle_months=12&cycle_due_days=30&_glpi_csrf_token=$(csrf)" "$P/trainingcycle.form.php")" ;;
  limited)
    expect "banque de questions : formation de B" 403 \
      "$(code -d "save_settings=1&trainings_id=$(id training_B)&questions_per_attempt=2&_glpi_csrf_token=$(csrf)" "$P/trainingquestion.form.php")"
    expect "programme : formation de B" 403 \
      "$(code -d "save_programme=1&trainings_id=$(id training_B)&cycle_months=0&_glpi_csrf_token=$(csrf)" "$P/trainingcycle.form.php")"
    expect "banque de questions : reglage de la formation de A" 302 \
      "$(code -d "save_settings=1&trainings_id=$(id training_bank)&questions_per_attempt=2&draw_by_theme=1&_glpi_csrf_token=$(csrf)" "$P/trainingquestion.form.php")" ;;
  admin)
    expect "programme : reglage de la formation de A" 302 \
      "$(code -d "save_programme=1&trainings_id=$(id training_bank)&cycle_months=12&cycle_due_days=30&_glpi_csrf_token=$(csrf)" "$P/trainingcycle.form.php")" ;;
esac

# Le quiz d'une autre personne : ni demarre, ni envoye (super-admin compris).
if [ "$ROLE" != none ]; then
  expect "quiz d'une autre personne : demarrer" 403 \
    "$(code -d "start=1&participations_id=$(id training_quiz)&_glpi_csrf_token=$(csrf)" "$P/trainingattempt.form.php")"
  expect "quiz d'une autre personne : envoyer" 403 \
    "$(code -d "submit_answers=1&attempts_id=$(id training_attempt)&_glpi_csrf_token=$(csrf)" "$P/trainingattempt.form.php")"
fi
