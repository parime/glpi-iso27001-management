### Added

- **Domaines UPN autorisés pour le suivi MFA d'Entra ID** (issue #1544). Le réglage du connecteur
  Microsoft Entra ID (configuration du plugin, onglet Connecteurs) accepte une liste de domaines UPN.
  Seuls les comptes dont l'UPN se termine exactement par l'un d'eux sont lus et comptés dans les
  indicateurs MFA : un locataire partagé entre plusieurs sociétés ne mélange plus les périmètres.
  La casse est ignorée ; un sous-domaine doit être listé à part. Les comptes déjà importés d'autres
  domaines ne comptent plus dans les indicateurs, et la lecture indique combien de comptes ont été
  écartés. Liste vide : tout le locataire, comme avant.
