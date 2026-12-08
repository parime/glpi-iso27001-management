### Protocoles applicatifs, chiffrement et sites des flux

Suite de {{step:0760-vpn-matrice-des-flux}} : chaque flux indique son protocole applicatif, s'il
est chiffré et entre quels sites il circule.

1. Ouvrez Parc > Sécurité du parc > **Matrice des flux**, puis un flux. Le bloc **Protocole
   applicatif et sites** propose le protocole d'après le port (443 : HTTPS, 23 : Telnet...) ;
   laissez vide pour garder cette proposition ou choisissez un autre protocole.
2. **Chiffrement** : vide, il est déduit du protocole quand celui-ci chiffre toujours (HTTPS, SSH)
   ou jamais (HTTP, Telnet). Pour un protocole dont le chiffrement est une option (LDAP, SMTP, bases
   de données), précisez **Chiffré** ou **Non chiffré** : sans cela, aucun contrôle ne s'applique.
3. **Site source** et **Site de destination** : des lieux GLPI. Vides, ce sont les lieux des actifs
   liés au flux. Deux sites différents affichent le badge **Flux inter-sites**.
4. Les écarts apparaissent dans la colonne **Contrôles** : **Protocole non chiffré exposé sur
   Internet** et **Protocole d'administration non chiffré**. Remplacez le protocole (HTTPS, SSH,
   SNMPv3...) puis mettez à jour la fiche.
5. Bouton **Matrice par zone**, regroupement **Site × site (lieu GLPI)** : la matrice range chaque flux
   par site ; le filtre de site ne garde que les flux qui touchent ce site ou ses sous-lieux. Cliquez
   une case pour lister ses flux et voir les flux inter-sites.
6. Import : un CSV peut porter les colonnes protocole_applicatif, chiffre, site_source et
   site_destination ; une sauvegarde pfSense crée aussi un flux par serveur OpenVPN actif, avec ses
   algorithmes (la version minimale de TLS reste à saisir sur la fiche).
