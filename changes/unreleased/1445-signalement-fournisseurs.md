### Added

- **Signalement de risques et d'incidents par les fournisseurs et les partenaires** (issue #1445,
  article 6.1.2, mesures A.5.19 à A.5.22). Nouveau réglage **Signalement de risques et d'incidents
  par les fournisseurs** (désactivé par défaut) dans l'onglet **Général** de la configuration,
  après le lien des questionnaires. Activé, l'onglet **Signalements des fournisseurs** de la fiche
  Fournisseur de GLPI crée un lien personnel propre à ce fournisseur (jeton aléatoire dont seule
  l'empreinte est gardée, 90 jours par défaut et 365 au plus, 10 envois par défaut et 50 au plus,
  révocable). Sa page publique, sans compte GLPI, demande seulement le type (risque ou incident),
  un titre, une description bornée à 5 000 caractères, une gravité ressentie et un contact
  facultatif ; aucune pièce jointe ; le fournisseur et l'entité viennent du lien, jamais du
  formulaire. Les signalements se trient dans **Gestion > Sécurité des fournisseurs > Signalements
  des fournisseurs** : sur clic, risque fournisseur créé, incident de sécurité créé (source
  « Fournisseur ou partenaire », lié au fournisseur), rattachement à un risque fournisseur
  existant sans le modifier, ou rejet motivé. Rien n'est créé automatiquement et un signalement
  n'est jamais une preuve. Tables `glpi_plugin_grcmanager_supplierreportlinks` et
  `glpi_plugin_grcmanager_supplierreports` ajoutées.

### Security

- La page publique du signalement par les fournisseurs (`front/supplierreport.public.php`) répond
  404 tant que la fonction est désactivée ; elle reprend les protections du lien des
  questionnaires : jeton CSRF, limitation de débit par adresse IP, par jeton et pour les jetons
  faux, en-têtes CSP, `no-store`, `noindex`, `X-Frame-Options: DENY`, `Referrer-Policy:
  no-referrer`. Création, ouverture, envoi, révocation et décision sont inscrits dans le journal
  d'audit sécurité.
