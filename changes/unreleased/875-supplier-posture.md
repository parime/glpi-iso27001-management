### Added

- **Posture externe passive des fournisseurs** (issue #875, mesures A.5.19 à A.5.22). Sur la fiche
  d'un fournisseur (onglet **Sécurité**) et sur chacune de ses évaluations (onglet **Posture
  externe**), on saisit le domaine du fournisseur (proposé d'après son site web) puis on clique sur
  **Vérifier maintenant** : protection de ses e-mails contre l'usurpation (SPF, DMARC), serveurs de
  messagerie (MX), autorités de certification autorisées (CAA), certificat présenté par son site sur
  le port 443 (émetteur, expiration, protocole négocié) et date d'expiration du domaine dans le
  registre public RDAP. Lecture passive seulement : aucun balayage de ports, aucune page lue, rien
  d'envoyé au fournisseur. Écarts signalés avec leur gravité et un conseil, preuve sur les mesures
  A.5.19 à A.5.22. Désactivée par défaut : elle s'active dans **Configuration > Plugins > GRC
  Manager**, onglet **Connecteurs**, avec le nombre de domaines relus par exécution de la tâche
  automatique de revue périodique (tous les 30 jours). Les adresses internes suivent la politique
  des connexions sortantes du plugin.
