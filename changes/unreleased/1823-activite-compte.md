### Added

- **Activité d'un compte** (issue #1823, ISO/IEC 27001 A.8.15 et A.5.28) : nouvel onglet
  **Accès et comptes > Comptes > Activité d'un compte** (onglet replié avec l'hygiène des comptes) pour une enquête (incident de sécurité, compte
  compromis, départ conflictuel) ou un audit de la journalisation. Il lit tels quels, sans copie,
  l'historique natif des éléments (créations, modifications, mises à la corbeille, liens, y compris
  sous une identité prise), le journal des événements du cœur (connexions réussies, échouées,
  refusées, prises d'identité ; avec le droit natif de lire les journaux) et les téléchargements de
  documents. Filtres par compte, période, type d'élément et type d'action ; seuls les éléments que
  la personne qui consulte peut lire sont détaillés, les autres sont comptés sans être nommés.
  Exports CSV et PDF (avec l'empreinte SHA-256 du CSV) et bouton **Joindre à l'incident** : l'extrait
  figé devient une preuve scellée de l'incident de sécurité, réservée à ses lecteurs. Réservé au
  droit des registres sensibles avec la lecture des utilisateurs ; chaque consultation, chaque
  export et chaque refus est inscrit au journal d'audit de sécurité.
- **Journal des téléchargements de tous les documents** (issue #1823), facultatif et désactivé par
  défaut (configuration du plugin, onglet Personnes et politiques) : document, compte, adresse IP et
  date ; durée de conservation de 1 à 1095 jours (180 par défaut), comptes techniques exclus, tâche
  quotidienne `documentdownloadretention`, lignes d'un utilisateur supprimées à sa purge.
