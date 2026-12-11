### Connect Tenable Security Center (read only) to follow the vulnerabilities of the fleet

Tenable Security Center (formerly Tenable.sc) gathers the results of your Nessus scanners. The
plugin reads its vulnerabilities and its hosts, without ever changing anything there, and links them
to the GLPI computers: no more exporting `.nessus` files by hand.

1. In Tenable Security Center (version 5.13 or later), an administrator allows API keys:
   **System > Configuration > Security**, **Allow API Keys**
   ([Tenable documentation](https://docs.tenable.com/security-center/Content/APIKeyAuthentication.htm)).
2. Create a user for GLPI whose role can only view the data (no scan, no change), with access to the
   repositories to read. Generate its API keys and copy the **access key** and the **secret key** at
   once.
3. In Setup > Plugins > GRC Manager, **Connectors** tab, card **Tenable Security Center
   connector**: enter the address (HTTPS, without `/rest`), paste both keys, choose the entity of the
   findings, then **Save**. Keep **Check the certificate of the server** ticked, except for a
   self-signed certificate on a trusted network. A server on an internal address requires allowing
   internal addresses (card **Outgoing connections**).
4. Click **Test the connection**: the version, the account of the keys and its role, and the status
   of each reading are shown. The list of repositories appears: tick nothing to read them all, or
   choose the repositories to follow and save.
5. Turn on **Read Tenable Security Center automatically** for one reading a day, or open
   **Assets > Asset security**, card **Vulnerabilities**, **Vulnerability scanner reports**, and click
   **Read now** in the **Tenable Security Center** card.
6. The vulnerabilities (low to critical) appear in the **Findings** with the scanner **Tenable
   Security Center**, matched to the computer with the same name or IP address, with the date of
   first detection, the remediation deadline and **Create a ticket**. A vulnerability that Security
   Center no longer sees is marked **fixed** at the next reading. The **Tenable Security Center** card
   lists the scanned machines that have no computer in GLPI: add them to the inventory (measure
   A.5.9).

Only readings are sent to Tenable Security Center. Its documentation has no GET request for the
vulnerabilities: the plugin uses its analysis query (`POST /rest/analysis`), which changes nothing,
and no other POST request.
