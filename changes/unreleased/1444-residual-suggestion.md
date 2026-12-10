### Added

- **Risque résiduel proposé d'après les mesures liées et le plan de traitement** (issue #1444,
  exigences 6.1.3 et 8.3). Sur la fiche du risque, sous la cotation, une ligne **Risque résiduel
  proposé** donne la cotation résiduelle suggérée et indique si elle diffère de la cotation
  actuelle ; le nouvel onglet **Risque résiduel proposé** l'explique mesure par mesure (état de
  mise en œuvre, dernier test d'efficacité, maturité de la dernière campagne, effet retenu),
  avec l'avancement du plan de traitement et la formule. Une proposition seulement : le
  propriétaire du risque (ou, sans propriétaire, une personne qui peut le modifier) l'accepte d'un
  clic, et la modification passe par la validation des modifications de cotation (#885) quand
  elle est active ; sinon rien ne change. Une **alerte** s'affiche quand une mesure liée échoue à
  son test alors que le risque était jugé acceptable (accepté ou dans l'appétence), un message
  prévient à l'enregistrement du test, et la carte **Risques acceptables avec une mesure en
  échec** les compte sur le tableau de bord. Réglages dans l'onglet **Risques** de la
  configuration : affichage de la proposition (actif par défaut) et baisse maximale de la
  probabilité (2 crans par défaut). Aucune table ajoutée.

### Changed

- **Surface d'attaque externe** : dans l'onglet **Connecteurs** de la configuration, la mention
  « Résultats : Parc > Sécurité du parc > Surface d'attaque externe » est maintenant un lien vers la
  page, que le menu masque tant que la recherche est désactivée.
