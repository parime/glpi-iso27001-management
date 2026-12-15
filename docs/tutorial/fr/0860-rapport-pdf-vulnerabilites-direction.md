### Rapport PDF des vulnérabilités du parc pour la direction (mesure A.8.8)

La page des vulnérabilités du parc se résume en un PDF de quelques pages pour la direction, à
verser comme preuve de la mesure A.8.8.

1. Ouvrez Sécurité technique > **Vulnérabilités du parc**. Choisissez si besoin un filtre :
   **Toutes**, **Prioritaires** ou **Délai dépassé**.
2. Cliquez sur **Rapport PDF pour la direction**, en haut à droite. Le rapport reprend les droits,
   les entités et le filtre affichés : une vulnérabilité que vous ne voyez pas sur la page n'est
   jamais dans le PDF.
3. En tête, le pourcentage d'installations à jour, en vert à partir de 90 %, en orange à partir de
   70 %, en rouge en dessous, et une phrase sur l'état du parc. Une vulnérabilité exploitée (CISA
   KEV) l'emporte sur le pourcentage : la phrase demande de la corriger d'abord.
4. Suivent les tuiles de la page (vulnérabilités connues, prioritaires, exploitées, versions
   vérifiées, délais de correction) et l'historique des six derniers mois : vulnérabilités
   détectées, corrigées et encore ouvertes à la fin de chaque mois.
5. **Que faire d'abord ?** liste dix logiciels, les plus urgents d'abord, avec la raison
   (exploitée, délai dépassé, CVSS critique), le nombre de postes, l'échéance CISA et le ticket.
6. Viennent ensuite les 10 vulnérabilités les plus graves, les exploitées d'abord avec leur
   échéance CISA, puis les logiciels qui demandent une action ou une mise à jour.
7. L'export est journalisé dans le journal d'actions du plugin. Rien n'est conservé ni envoyé :
   le rapport est calculé à la demande.
8. Sur la page, le nombre de postes d'une vulnérabilité ou d'une version installée ouvre la liste
   des postes qui ont le logiciel : version, architecture, adresse IP de contact de l'agent
   d'inventaire et date du dernier inventaire. L'adresse IP n'apparaît qu'avec le droit de lecture
   des ordinateurs. **Exporter en CSV** et **Exporter en PDF** reprennent les mêmes colonnes.
