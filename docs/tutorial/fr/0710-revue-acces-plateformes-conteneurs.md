### Revoir les accès à Portainer et à Kubernetes dans une campagne

Les plateformes de conteneurs ont leurs propres comptes et rôles, hors des profils GLPI. Avec le
plugin Inventaire Docker (0.20.0 ou plus récent), ils entrent dans la revue des accès.

1. Dans le plugin Inventaire Docker, lancez un import des connexions Portainer et Kubernetes, pour
   que la lecture soit récente.
2. Ouvrez la rubrique Accès et comptes > **Revues des accès**, puis lancez la campagne de l'entité. Les
   comptes Portainer et les sujets Kubernetes de ses entités sont copiés dans l'onglet
   **Comptes des plateformes de conteneurs**, chacun avec une suggestion : retirer (utilisateur GLPI
   désactivé) ou examiner (administrateur, personne sans utilisateur GLPI, accès à tous les
   environnements, écart grave).
3. En haut de l'onglet, vérifiez la date de dernière lecture de chaque plateforme : un avertissement
   signale une lecture de plus de 7 jours au lancement.
4. Pour chaque accès, cliquez sur **Garder** ou **Retirer** (un commentaire est demandé pour garder un
   compte que les règles proposent de retirer). Le plugin ne change rien sur les plateformes : suivez
   le lien **Agir sur la plateforme** pour retirer l'accès dans Portainer ou Kubernetes.
5. Sur la fiche des mesures A.5.18 et A.8.2, le cadre **Revue des comptes des plateformes de
   conteneurs** résume la dernière campagne (comptes revus, à revoir, à retirer) comme preuve.
