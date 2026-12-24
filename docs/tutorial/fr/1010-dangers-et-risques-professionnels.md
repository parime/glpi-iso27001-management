### Évaluer les dangers et risques professionnels (ISO 45001)

Avec ISO 45001 active (configuration du plugin, onglet **Général**, normes actives), le menu GRC a une
rubrique **Santé et sécurité au travail (ISO 45001)**. Sa première page, **Dangers et risques
professionnels**, est le registre des risques pour la santé et la sécurité des travailleurs (exigence
6.1.2 de la norme). En France, elle peut servir de document unique d'évaluation des risques : l'export
CSV ou PDF de la liste donne l'inventaire par unité de travail.

1. Donnez le droit à votre responsable santé et sécurité : **Administration > Profils**, onglet **GRC
   Manager**, ligne **Santé et sécurité, ISO 45001**, et la case **Accès** de la ligne **Norme : ISO
   45001**. À l'installation, seul le Super-Admin a ce droit. La ligne n'est proposée que si ISO 45001
   est active.
2. Cliquez sur **Enregistrer un risque**. Décrivez le **risque** (par exemple « Chute en portant des
   cartons dans l'escalier »), l'**unité de travail** (une équipe, un atelier, un métier ou une
   situation de travail), le lieu de GLPI au besoin, le **type de danger**, la **situation
   d'exposition** et le nombre de **personnes exposées**.
3. Cotez le risque sans tenir compte des mesures en place : **gravité** et **probabilité** de 1 à 4.
   Le score (gravité x probabilité) donne le niveau : élevé à partir de 9, moyen à partir de 4. Cette
   grille est un choix par défaut : l'employeur choisit sa méthode.
4. Décrivez les **mesures en place**, puis la **cotation résiduelle** (le risque qui reste avec ces
   mesures). Elle ne peut pas dépasser la cotation initiale ; le niveau actuel la suit dès qu'elle est
   donnée.
5. Prévoyez les **actions** de prévention avec leur **type**, du plus efficace au moins efficace selon
   les principes généraux de prévention : éviter le risque, le combattre à la source, remplacer ce qui
   est dangereux, protection collective, organisation et consignes, et en dernier les équipements de
   protection individuelle. Donnez l'**échéance** et le **responsable**, puis passez le statut à
   **Actions en cours**. Un risque est **Maîtrisé** quand les mesures en place et la cotation
   résiduelle sont renseignées. Un risque élevé traité seulement par la protection individuelle est
   signalé sur la fiche.
6. Indiquez la date de la **dernière mise à jour** : l'évaluation se revoit au moins une fois par an,
   et après tout changement important ou accident, avec les travailleurs concernés. Si une mesure manque
   ou une action n'est pas tenue, **Créer la non-conformité** la rattache à ISO 45001 (exigence 6.1.2).

Au-dessus de la liste, une carte par niveau actuel filtre la liste ; deux compteurs montrent les
actions en retard et les risques qui n'ont pas été mis à jour depuis plus de 12 mois. La carte
**Risques professionnels élevés** peut être ajoutée au tableau de bord. Rien ne change
automatiquement : le statut est toujours choisi par l'utilisateur. Sources publiques : INRS,
[évaluation des risques professionnels](https://www.inrs.fr/demarche/evaluation-risques-professionnels),
[document unique](https://www.inrs.fr/demarche/document-unique) et
[principes généraux de prévention](https://www.inrs.fr/demarche/principes-generaux).
