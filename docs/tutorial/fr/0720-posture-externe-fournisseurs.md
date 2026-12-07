### Regarder la posture externe d'un fournisseur

Avant de confier des données ou un service à un fournisseur, on peut voir en un clic ce que tout le
monde voit de lui depuis Internet, sans rien lui demander et sans rien tester d'intrusif :

1. Un administrateur active la fonction dans **Configuration > Plugins > GRC Manager**, onglet
   **Connecteurs**, bloc **Posture externe des fournisseurs** (elle est désactivée par défaut car
   elle interroge le DNS, le port 443 et le registre public RDAP). Il y choisit aussi combien de
   domaines la tâche automatique relit à chaque exécution.
2. Sur la fiche du fournisseur (**Gestion > Fournisseurs**), onglet **Sécurité**, le bloc
   **Posture externe** propose son domaine d'après son site web. Saisissez un nom de domaine seul,
   par exemple `example.com` (pas d'adresse complète), puis **Enregistrer** et **Vérifier
   maintenant**. Le même bloc est dans l'onglet **Posture externe** de chaque évaluation du
   fournisseur.
3. Le tableau montre SPF et DMARC (un fournisseur sans DMARC appliqué peut être usurpé par de faux
   e-mails, par exemple de fausses factures), le certificat de son site (reconnu, date
   d'expiration, protocole), la date d'expiration de son domaine et la présence de CAA. Chaque
   écart a une gravité et un conseil ; reprenez ceux qui comptent dans le questionnaire ou le plan
   de traitement du risque fournisseur.
4. La tâche automatique relit les domaines tous les 30 jours. Sur la fiche des mesures A.5.19 à
   A.5.22, le cadre de preuve résume le nombre de fournisseurs vérifiés et ceux qui ont un écart à
   corriger.
