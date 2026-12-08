### Ansible inventory of the computers to update (control A.8.8)

To move on to the fix, the fleet vulnerabilities page gives the list of the computers to update as
an Ansible inventory. You need the right to read computers.

1. Open Assets > Asset security > **Fleet vulnerabilities**, **Status of the installed versions**
   frame. The **Ansible inventory** button appears when at least one version is "to update" or has
   an "action required".
2. The downloaded file follows the INI format of the Ansible documentation: one section per
   software, for instance `[grc_update_google_chrome_12]`, with one computer per line, then the
   `[grc_updates:children]` parent group.
3. Only the GLPI name of the computer is written, without address or variable. A computer whose
   name is not a valid host name (space, accent, underscore) is left out: fix its name in GLPI so
   that it appears.
4. The export follows your entities and is written to the plugin audit log.
5. Example: `ansible-playbook -i inventaire-ansible-mises-a-jour.ini -l grc_update_google_chrome_12
   update.yml`.
