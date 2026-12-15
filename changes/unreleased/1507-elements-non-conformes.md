### Added

- **Éléments de sortie non conformes** (issue #1507, lot 5, ISO 9001 exigence 8.7). Nouvelle page de
  la rubrique **Qualité (ISO 9001)**, qui reçoit une page d'accueil maintenant qu'elle a deux écrans.
  Chaque produit ou service non conforme est enregistré avec sa date de détection, qui l'a détecté, la
  quantité ou le lot, une description et, au besoin, le logiciel, l'application, le matériel ou le
  contrat de GLPI concerné. Une personne habilitée (droit **Qualité, ISO 9001** et accès à la norme
  dans l'entité) est désignée et prévenue par la notification **Décision attendue sur un élément de
  sortie non conforme** ; elle enregistre la décision (reprise ou correction, dérogation ou acceptation
  par le client, rebut, retour ou rappel, autre), sa date et sa justification. Le statut (ouvert,
  décidé, clos) est choisi par l'utilisateur : un élément ne peut pas être clos sans décision
  complète, une dérogation doit être justifiée, une dérogation ou un rappel suppose le client informé.
  Le bouton **Créer la non-conformité** crée une non-conformité rattachée à ISO 9001 (exigence 8.7),
  une seule fois, ou une non-conformité existante peut être liée ; sa fiche montre alors l'onglet des
  éléments liés aux personnes qui ont la rubrique et l'accès à ISO 9001. Un étalonnage non conforme
  propose **Ouvrir un élément non conforme** pour vérifier les mesures déjà faites. La liste a des
  compteurs par statut, les filtres et l'export CSV ou PDF du moteur de recherche, et la carte
  **Éléments de sortie non conformes ouverts** du tableau de bord. Sans le droit de la rubrique,
  l'accès à ISO 9001 ou la norme active, rien n'apparaît.

### Changed

- **Équipements de mesure** (issue #1507) : retirer le suivi d'un équipement demande confirmation, et
  un matériel supprimé définitivement emporte son plan d'étalonnage et son historique.
