### Changed

- **Normes actives : le groupe RSSI sans ISO/IEC 27001** (issue #1567, quatrième lot). Quand
  ISO/IEC 27001 n'est pas une norme active, le groupe RSSI (lecture de tous les audits, alertes)
  s'appelle **Groupe d'accès à tous les audits** et se choisit dans le bloc **Audits internes** de
  l'onglet **Mesures, audits et preuves** (issue #1671), où renvoient les aides. Ce nom remplace
  « groupe RSSI » dans les destinataires des notifications de GLPI (groupe et adresse générique),
  les aides de l'alerte de sauvegarde attendue, de la surveillance des fuites de données, du rapport
  des vulnérabilités du parc, des alertes d'indicateurs de risque, des tests de reprise d'un
  processus et des copies de quiz de formation. Le profil prêt à l'emploi « Audit interne » et la
  page des compétences sans fonction ne parlent plus du SMSI ni du RSSI. Un champ absent du
  formulaire des rôles ne remet plus le groupe ou l'adresse d'un rôle à zéro. Avec ISO/IEC 27001
  active, rien ne change.
