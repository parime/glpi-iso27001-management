### Import Lynis results and drop them in a watched folder (control A.8.9)

Lynis (CISOfy, free software) audits the configuration of a Linux or Unix machine. The configuration
compliance page reads its results like those of OpenSCAP ({{step:0420-measure-configuration-compliance-with-openscap}}):
it runs no scan and changes nothing on the machines.

1. On the machine, run `lynis audit system --quiet`. Lynis writes the report
   `/var/log/lynis-report.dat` and the log `/var/log/lynis.log`; either can be imported.
2. Open Technical security > **Configuration compliance**. In **Import scan results (OpenSCAP,
   Lynis)**, choose the file and click **Import**. A fictitious Lynis example file can be
   downloaded. The format is recognised from the content of the file.
3. Each Lynis warning becomes a high severity rule, each suggestion a low severity rule. The rate is
   the share of the executed tests without finding; the Lynis hardening index is shown as the score
   of the tool in the detail of the scan.
4. To import without the browser, open Setup > Plugins > GRC Manager, **Connectors** tab, block
   **Configuration compliance: watched folder**. Give a folder relative to the GLPI files folder
   (for example `_plugins/grcmanager/configscan`), tick **Import automatically every hour** and save:
   the `configscanimport` automatic action, disabled by default, is then enabled. You need the right
   to update the plugin and the GLPI setup.
5. Drop the files in this folder (scheduled copy from the machines, share...). Each file read is
   moved into `imported` or `rejected`. The **Import the folder now** button runs a pass at once.
   Results without a computer of the same name go to the root entity, to be matched on the page.
6. On the dashboard, add the card **Computers with a high severity configuration rule failed**: a
   click opens the list reduced to these computers.

CIS-CAT: the ARF reports of CIS-CAT Pro follow the standard SCAP format read by the page, but no
real CIS-CAT file was checked; the CSV and JSON exports of CIS-CAT are not read.
