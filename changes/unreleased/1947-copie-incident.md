### Fixed

- **Dupliquer un incident de sécurité donne un nouvel incident, avec sa propre référence** (issue #1947).
  La copie gardait la référence de l'original (par exemple `SEC-2026-0014` deux fois), son statut, ses
  dates et ses notifications aux autorités. Elle reçoit maintenant la prochaine référence de l'année et
  s'ouvre au statut « Nouveau », ou « En cours » si un technicien y est attribué. La détection prend la
  date et l'heure de la copie : à corriger si besoin, car les délais réglementaires en partent. Ne sont
  plus repris : phases de réponse, clôture, durées, cause et enseignements, dates de notification (NIS2,
  RGPD, DORA, CRA, AI Act), alertes déjà envoyées, classement DORA « majeur », fournisseur d'IA
  injoignable et identifiant externe. La description, la gravité, le risque lié, les autres régimes
  auxquels l'incident est soumis et la marque « exercice » sont gardés. Un incident clos peut toujours
  être dupliqué. Les références déjà en double ne sont pas modifiées : le journal de mise à jour de GLPI
  (`files/_log/migration_to_<version>.log`) les signale, avec le numéro des incidents.
- **Canal d'équipe** (issue #1947) : règles d'exclusion renforcées. La copie d'un incident suit celles de
  son original.
