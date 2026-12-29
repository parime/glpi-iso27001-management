#!/usr/bin/env bash
# Suspend ou reprend les tâches planifiées du conteneur GLPI pendant le cycle désinstallation et
# installation du plugin. Sans cela, front/cron.php (lancé toutes les 60 s) peut charger le plugin au
# moment où ses tables n'existent pas : GLPI le désactive et l'étape suivante échoue au hasard.
#
# Usage : glpi-cron.sh pause|resume
# Variable : GLPI_CONTAINER (conteneur GLPI, par défaut « glpi »).
# L'image n'active pas supervisorctl : le planificateur est figé par un signal, puis relancé.
set -euo pipefail
C=${GLPI_CONTAINER:-glpi}
# Numéros des processus du conteneur dont la commande contient le texte donné (ni ps ni pkill requis).
pids() {
  # shellcheck disable=SC2016
  docker exec -u root "$C" sh -c '
    for d in /proc/[0-9]*; do
      [ "${d#/proc/}" = "$$" ] && continue
      line=$(tr "\0" " " < "$d/cmdline" 2>/dev/null) || continue
      case "$line" in "sh -c"*) ;; *"$1"*) echo "${d#/proc/}" ;; esac
    done' sh "$1"
}
signal() {
  local list; list=$(pids /opt/glpi/scheduler.sh)
  [ -n "$list" ] || { echo "::error::planificateur des tâches GLPI introuvable dans le conteneur $C"; exit 1; }
  # shellcheck disable=SC2086
  docker exec -u root "$C" sh -c 'sig=$1; shift; kill "-$sig" "$@"' sh "$1" $list
}
case ${1:-} in
  pause)
    signal STOP
    # Une tâche déjà commencée se termine avant de toucher aux tables.
    for _ in $(seq 1 60); do
      # Le planificateur contient aussi « front/cron.php » dans sa commande : il est écarté ici.
      [ -n "$(comm -23 <(pids front/cron.php | sort) <(pids /opt/glpi/scheduler.sh | sort))" ] || { echo "Tâches planifiées suspendues"; exit 0; }
      sleep 1
    done
    echo "::error::une tâche planifiée tourne encore après 60 s"; exit 1 ;;
  resume) signal CONT; echo "Tâches planifiées reprises" ;;
  *) echo "Usage : $0 pause|resume" >&2; exit 2 ;;
esac
