# shellcheck shell=bash
# Issue #1958 : un risque signale attend dans "Mon espace GRC" des seules personnes qui peuvent le trier
# (lire, creer et modifier les risques) dans son entite : ni le lecteur du registre, ni le profil general,
# ni l'auteur sans droit, ni le gestionnaire de A pour un signalement de B. Un signalement deja trie n'y
# est plus. Jeu de donnees : setup.d/872-reported-risks.php.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
report_waits=non; case $ROLE in limited|admin) report_waits=oui ;; esac
report_space=$(body "$P/myspace.php")
contains "Mon espace GRC : signalement de A a trier" \
  "reportedrisk.php?status=new#grc-reportedrisk-$(id reportedrisk_A)\"" $report_waits "$report_space"
contains "Mon espace GRC : signalement de B" \
  "#grc-reportedrisk-$(id reportedrisk_B)\"" "$SEE_B" "$report_space"
contains "Mon espace GRC : signalement deja trie" \
  "#grc-reportedrisk-$(id reportedrisk_merged)\"" non "$report_space"
contains "Mon espace GRC : jamais la description d'un signalement" "Situation fictive de controle d acces" non "$report_space"
