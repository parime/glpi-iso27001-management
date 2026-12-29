### Suivre les exigences Cyber Essentials

Cyber Essentials est le socle de sécurité recommandé par le NCSC britannique : pare-feu, configuration
sécurisée, mises à jour, comptes et protection contre les logiciels malveillants. Le plugin suit vos
réponses et rappelle ce que GLPI sait déjà ; le texte des exigences (version 3.3, avril 2026) est gratuit
sur le site du NCSC.

1. Dans la configuration du plugin, onglet **Référentiels**, famille **Guides nationaux** : cochez
   **Cyber Essentials v3.3 (NCSC)** et cliquez sur **Enregistrer**.
2. Dans le même onglet, cadre **Cyber Essentials : entités à suivre** : choisissez **Toute
   l'organisation** ou **Sous-ensemble séparé, justifié**, puis enregistrez. Les services cloud et les
   appareils des utilisateurs restent toujours dans le périmètre. Une sous-entité sans choix suit sa
   parente.
3. Ouvrez **Réglementations > Guides nationaux > Cyber Essentials**. Choisissez l'état de chaque exigence,
   puis cliquez sur **Enregistrer tous les états**.
4. Cliquez sur le code d'une exigence, par exemple **UM-04** (mises à jour en 14 jours). Le cadre
   **Preuves proposées** montre les chiffres déjà connus, avec un lien vers la page d'origine.
   Vérifiez-les : ils couvrent les entités de votre session et ne changent jamais l'état.
5. Nommez un responsable, fixez une échéance et joignez les preuves (onglet **Documents**). Si l'exigence
   ne s'applique pas, choisissez **Non applicable** et justifiez-le. Pour les logiciels malveillants, une
   seule des options **MP-02** et **MP-03** suffit sur chaque appareil.
6. Exportez l'état du registre en PDF ou en CSV ; le CSV ajoute les notes et les correspondances.

Les codes (FW-01, UM-04...) sont ceux du plugin : le NCSC ne numérote que les cinq thèmes. Les
correspondances sont indicatives, et seul un organisme de certification peut délivrer un certificat Cyber
Essentials.
