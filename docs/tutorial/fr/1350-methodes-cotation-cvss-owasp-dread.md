### Coter un risque technique avec CVSS, OWASP ou DREAD (exigences 6.1.2 et 8.2)

Pour un risque technique ou applicatif, une méthode connue aide à justifier la probabilité et
l'impact. Le plugin fait le calcul, l'explique et le traduit dans les niveaux de votre matrice. Ce
n'est qu'une proposition : la cotation du risque ne change que si vous l'appliquez.

1. Un administrateur active les méthodes voulues dans Configuration > Plugins > GRC Manager, onglet
   **Risques**, cadre **Méthodes de cotation**. Aucune n'est active par défaut.
2. Ouvrez un risque : sous la cotation, la ligne **Méthode de cotation** indique le dernier calcul.
   Cliquez sur **Coter ce risque avec une méthode (CVSS, OWASP, DREAD)**.
3. Choisissez la méthode :
   - **CVSS 3.1 ou 4.0** : collez le vecteur de l'avis de vulnérabilité, ou saisissez le numéro d'une
     CVE déjà connue du plugin et cliquez sur **Utiliser son vecteur** ;
   - **OWASP Risk Rating** : répondez aux huit questions de vraisemblance, puis à l'impact métier ou,
     s'il n'est pas connu, à l'impact technique ;
   - **DREAD** : notez les cinq facteurs de 1 à 3.
4. Ajoutez une justification et cliquez sur **Calculer**. Le calcul est enregistré, le risque ne
   change pas.
5. Lisez la **Proposition** : résultat de la méthode, niveau proposé et explication de chaque axe.
   Gardez les niveaux proposés ou changez-les en donnant le motif, puis cliquez sur **Appliquer au
   risque**. Si la validation des modifications de cotation est active, le changement part en
   validation.
6. **Calculs précédents** garde chaque calcul, sa saisie, la proposition et la décision.

**Un score CVSS n'est pas un risque.** Il mesure la gravité d'une vulnérabilité, sans rien savoir de
votre activité ni de votre exposition. Il sert donc à l'impact seulement. La probabilité n'est
proposée que si le vecteur donne la maturité de l'exploitation (métrique E) ; sinon, jugez-la
vous-même. **DREAD** est simple mais subjectif : gardez-le pour comparer des menaces entre elles.

**Comment le résultat devient-il un niveau ?** Chaque niveau commence à une valeur, réglable dans
**Correspondance avec les niveaux de la matrice**. Par défaut :

| Méthode | Probabilité | Impact |
| --- | --- | --- |
| CVSS | Maturité de l'exploitation : premier niveau, niveau du milieu, dernier niveau | Limites officielles des gravités CVSS, sur le score sans la menace |
| OWASP | Moyenne des huit facteurs (0 à 9), échelle en parts égales | Moyenne de l'impact métier, sinon technique, échelle en parts égales |
| DREAD | Moyenne de l'exploitation et de la découverte (1 à 3), échelle en parts égales | Moyenne des dommages, de la reproductibilité et des utilisateurs touchés, échelle en parts égales |

Les réglages sont gardés pour chaque taille de matrice. Les changer ne modifie aucun risque.
