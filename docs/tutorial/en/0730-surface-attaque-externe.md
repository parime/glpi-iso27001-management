### See your external attack surface without scanning anything

What the organisation publishes on the Internet is not always in the inventory: a forgotten test
site, an old application, a service opened by a contractor. TLS certificates are written in public
logs (certificate transparency): the published names can be found there, without contacting any of
your servers.

1. An administrator opens **Setup > Plugins > GRC Manager**, **Connectors** tab, **External attack
   surface** block. They enable the module (disabled by default; the tab only appears afterwards),
   then add the domains of the
   organisation, for example `example.org`, and enable the ones to search. Only the domain name is
   sent to the public service crt.sh.
2. In **Assets > Asset security**, **Backups and network** group, **External attack surface** tab,
   click **Search now** next to a domain. The public service is sometimes slow or unavailable: the
   message says so, try again later. The automatic task searches again every week, within the number
   of domains set.
3. Each name found has a badge: **Unknown to the inventory** (nothing in GLPI matches it),
   **Publication not declared** (the asset exists, but no "published on the Internet" flow in the
   network flow matrix), **Known and declared**, or **Reviewed**. The **In the inventory** column shows
   what was matched: computer, application, domain record, certificate, Traefik route of the Docker
   inventory, Uptime Kuma monitor.
4. For an unknown name, click **Declare the application** or **Declare the publication**, or mark it
   **as reviewed** with a reason (decommissioned site, test environment). Nothing is created or changed
   automatically.
5. Optional: if the team already has a **Shodan** export (`.json` or `.json.gz` file of the website
   or of the `shodan download` command) or a **Censys** export (JSON host records), import it at the
   bottom of the page. GLPI never queries these services. The exposed services are matched with the IP
   addresses of the inventory; an unknown address is reported. Importing the same file again updates
   the same lines.
6. On the record of controls A.5.9, A.8.20 and A.8.22, the evidence frame sums up the published names
   and those still unknown to the inventory.
