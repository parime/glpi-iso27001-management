### Added

- **Perte annuelle attendue des risques** (issue #1183, lot 2, exigence 6.1.2). À partir des
  événements de perte reliés à chaque risque : fréquence annuelle des pertes réelles sur les trois
  dernières années multipliée par la perte moyenne par événement, dans la devise de l'organisation
  (la même que pour les montants des événements). Affichée sur l'onglet **Événements de perte** de
  la fiche du risque, colonne **Perte annuelle attendue** du registre des risques (triable et
  filtrable, par exemple « >10000 »), carte **Perte annuelle attendue par catégorie de risque** du
  tableau de bord. Vide tant qu'aucune perte réelle n'est enregistrée sur la période ; recalculée à
  chaque saisie et chaque nuit (tâche automatique `lossexpectancy`).
