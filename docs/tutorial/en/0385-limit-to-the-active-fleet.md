### Limit the fleet security to the active equipment

By default, the Assets > Asset security pages take the whole GLPI inventory, including equipment in
stock, retired or lost. You can limit them to the equipment actually in service, according to one
or more GLPI statuses. You need the right to modify the Asset security section.

1. Open Setup > Plugins > GRC Manager, **Fleet** tab, **Active equipment** box.
2. In **Statuses of the active equipment**, choose one or more statuses (for example "In use"). A
   parent status includes all its sub-statuses, including those created later: choosing "In use"
   also keeps "In use > Loan".
3. The **Also count equipment without status** box is ticked by default: a newly inventoried
   machine often has no status yet and so stays visible. Untick it if all your equipment in service
   has a status.
4. Save. Fleet vulnerabilities, the most exposed machines, software to watch, end of life and
   warranties, technical checks, encryption, patches, logging, monitoring, management controllers,
   backups, EDR coverage, endpoint compliance and virtualisation, and their indicators, then count
   only this equipment. These pages show "Fleet limited to the statuses: ...", with a link to the
   setting for those who can change it.
5. On the form of equipment outside the active fleet, the **Security 360°** tab stays complete and
   says so. To go back to the whole inventory, empty the list of statuses.
