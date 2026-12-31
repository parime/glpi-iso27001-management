### Added

- **Être prévenu quand un connecteur échoue.** Un message au premier échec de la lecture automatique d'un connecteur,
  un autre à son retour à la normale, rien entre les deux. À activer dans Configuration > Connecteurs ; destinataires et
  textes se règlent dans les notifications de GLPI (modèles en anglais, français, italien, allemand, espagnol, polonais
  et portugais). Les dossiers surveillés des rapports de tests d'intrusion gardent leur propre notification.
- **Colonnes d'un import CSV gardées** pour le suivant : export d'un EDR et résultats d'une simulation d'hameçonnage.
  Elles sont proposées à l'étape de vérification et restent modifiables ; un bouton revient à la reconnaissance
  automatique. Seuls les noms des colonnes sont gardés.
- Comparaison d'un fichier de réglages : chaque réglage a un nom et une valeur lisibles (« Uptime Kuma : Adresse »,
  « Oui »). Le nom technique et la valeur enregistrée restent accessibles sous chaque ligne.

### Fixed

- Supprimer un risque retire aussi ses liens vers les mesures de l'Annexe A : ils restaient en base.
