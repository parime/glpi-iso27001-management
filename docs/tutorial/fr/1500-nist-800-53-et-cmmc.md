### Suivre le NIST SP 800-53 et le CMMC (référentiels américains)

Le NIST SP 800-53 est demandé par les agences fédérales américaines, le CMMC par le département de la Défense
des États-Unis à ses fournisseurs et à leurs sous-traitants. Les deux référentiels sont désactivés par défaut.

**À ne jamais faire** : écrire ou joindre dans GLPI une information classifiée ou une information contrôlée
non classifiée (CUI). Dites ce qui est fait et où se trouve la preuve, sans la recopier.

1. Dans **Configuration > Plugins > GRC Manager**, onglet **Référentiels**, cochez **NIST SP 800-53 Rev. 5** ou
   **CMMC**, puis enregistrez. Un bloc **Référentiels américains** apparaît dans le même onglet.
2. Pour le **CMMC**, choisissez le niveau écrit dans vos contrats : niveau 1 (15 exigences) ou niveau 2
   (110 exigences). Enregistrez : le registre est prêt.
3. Pour le **NIST SP 800-53**, faites une seule fois :
   - téléchargez le fichier indiqué dans le dossier officiel du NIST ;
   - importez-le comme référentiel personnalisé, sans l'activer : il ne fournit que les textes ;
   - revenez au bloc, choisissez le référentiel importé et la ligne de base (LOW, MODERATE ou HIGH).
4. Ouvrez **GRC > Réglementations > Filières et produits**, puis le registre. Choisissez une famille à gauche,
   donnez un statut à chaque ligne et cliquez sur **Enregistrer les statuts de cette famille**.
5. Cliquez sur **Évaluer** pour écrire comment l'exigence est respectée et joindre un document. « Non
   applicable » demande toujours une justification.

Au niveau 2 du CMMC, le score part de 110 et perd 1, 3 ou 5 points par exigence non satisfaite ; il peut être
négatif. Une exigence pas encore évaluée compte comme non satisfaite. Sans plan de sécurité du système
(CA.L2-3.12.4), le règlement ne donne aucun score. Le niveau 1 n'a pas de score : tout doit être satisfait.

Une entité suit l'évaluation de son entité parente. **Créer l'évaluation propre à cette entité** en fait une
copie, modifiable séparément. Changer de ligne de base ou de niveau ne supprime jamais une évaluation.

Le score et les taux sont des aides : ils ne valent ni conformité, ni certification, et rien n'est envoyé à
l'administration américaine. Une personne vérifie les preuves et conclut. Les intitulés du CMMC sont résumés
par GRC Manager, les textes du SP 800-53 sont ceux du NIST, en anglais. Le niveau 3 du CMMC n'est pas couvert.
