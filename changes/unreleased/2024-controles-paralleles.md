### Changed

- **Contrôles automatiques plus rapides** (intégration continue, sans effet sur le plugin installé) : les vérifications
  dans un vrai GLPI 11 et 12 (matrice d'accès, XSS, erreurs JavaScript, accessibilité, anciennes adresses, purge)
  tournent dans des jobs parallèles au lieu d'un seul job d'une heure par version. Les mêmes contrôles sont exécutés.
