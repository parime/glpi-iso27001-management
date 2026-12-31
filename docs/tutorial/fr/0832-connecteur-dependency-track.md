### Relier OWASP Dependency-Track (lecture seule) pour l'analyse des composants des applications

Dependency-Track, logiciel libre de l'OWASP, analyse en continu les nomenclatures logicielles
(SBOM) de vos applications et trouve leurs composants vulnérables. Le plugin lit ses résultats,
sans jamais rien y modifier, pour les montrer à côté de vos applications.

1. Dans Dependency-Track, **Administration > Access Management > Teams** : créez une équipe pour
   GLPI et donnez-lui seulement les droits **VIEW_PORTFOLIO**, **VIEW_VULNERABILITY** et
   **VIEW_POLICY_VIOLATION**. Générez une clé d'API pour cette équipe et copiez-la aussitôt.
2. Dans Configuration > Plugins > GRC Manager, onglet **Connecteurs**, carte **Connecteur OWASP
   Dependency-Track** : saisissez l'adresse du serveur d'API (en HTTPS), collez la clé, puis
   **Enregistrer**. Un serveur sur une adresse interne demande d'autoriser les adresses internes
   (carte **Connexions sortantes**).
3. Cliquez **Tester la connexion** : la version du serveur, l'équipe de la clé et l'état de chaque
   droit s'affichent. Une clé qui pourrait aussi modifier Dependency-Track est signalée.
4. Activez **Lire Dependency-Track automatiquement** pour une lecture par jour, ou ouvrez une
   application (Parc > Applications), onglet **SBOM et VEX**, et cliquez **Lire maintenant**.
5. Dans ce même onglet, choisissez le projet Dependency-Track de l'application (celui qui porte le
   même nom est proposé) et cliquez **Rattacher**. L'onglet montre ensuite les vulnérabilités par
   gravité, les constats avec leur état d'analyse (non analysé, en cours de tri, exploitable, faux
   positif, non affecté, résolu) et les règles enfreintes. **Créer un ticket** ouvre un ticket lié
   à l'application pour un constat.
6. La page **Vulnérabilités du parc** liste les constats ouverts de toutes les applications
   rattachées, avec les signaux KEV et EPSS. Sur les mesures A.8.28 et A.8.30 de la SoA, le cadre
   **Analyse de la composition logicielle (Dependency-Track)** résume les applications analysées,
   les constats critiques ou élevés ouverts, ceux qui ne sont pas encore analysés et les violations
   bloquantes des règles.
7. Pour suivre ce nombre dans le temps, créez un indicateur de risque (KRI) avec la source
   **Constats critiques ou élevés ouverts des applications (Dependency-Track)**, ou ajoutez la carte
   du même nom à un tableau de bord. Seules les applications rattachées à un projet déjà lu comptent.
