### Tenir le programme de tests de résilience (DORA)

La rubrique **GRC > Tests de résilience (DORA)** apparaît quand le référentiel DORA est activé
(**Configuration > Plugins > GRC Manager**, onglet **Référentiels**).

1. Dans **GRC > Processus métier**, onglet DORA de chaque processus, indiquez les fonctions critiques ou
   importantes : elles doivent être testées au moins une fois par an.
2. Ouvrez **Tests de résilience (DORA)**. Le tableau montre les fonctions sans test cette année ;
   **Prévoir un test** ouvre une fiche déjà liée à la fonction.
3. Choisissez le type de test, la date prévue, les systèmes testés et les testeurs. Cochez
   **Indépendance vérifiée** quand les testeurs n'exploitent pas ce qu'ils testent.
4. Une fois le test fait, notez sa date et son résultat, et joignez le rapport dans l'onglet
   **Documents** : seules les personnes qui peuvent ouvrir le test pourront le lire.
5. Dans l'onglet **Constats et corrections**, ajoutez chaque faiblesse avec sa gravité et son échéance.
   Chacune devient une non-conformité, avec son action corrective.
6. L'année suivante, **Reprendre le programme** recopie les tests, sans leurs résultats.

**Tests de pénétration fondés sur la menace (TLPT).** Ils ne concernent que les entités désignées par
leur autorité. Si c'est votre cas :

1. Cochez **Notre entité a été désignée** dans l'onglet **Référentiels** de la configuration, et adaptez au
   besoin la fréquence (36 mois) et le délai du rappel.
2. Donnez le droit « Tests de pénétration fondés sur la menace (DORA), confidentiels » à la seule équipe
   chargée du contrôle, dans l'onglet **GRC Manager** d'un profil. Personne ne l'a par défaut, pas même
   Super-Admin : les équipes qui défendent les systèmes ne doivent pas savoir que le test a lieu.
3. Créez le TLPT sous un nom de code et notez chaque étape : les échéances du règlement sont calculées et les
   retards signalés. Les constats se saisissent à partir de la clôture.
4. Notez la date de l'attestation et joignez-la dans **Documents**. L'échéance du test suivant est comptée
   depuis la fin du test actif ; un courriel prévient le chef de l'équipe avant cette date.

Textes officiels : [règlement (UE) 2022/2554](https://eur-lex.europa.eu/eli/reg/2022/2554/oj), articles 24 à
27, et [règlement délégué (UE) 2025/1190](https://eur-lex.europa.eu/eli/reg_del/2025/1190/oj).
