### Status of the installed versions: up to date, to update, action required (control A.8.8)

Each installed version of a watched software is compared with a reference version, with the reason
for its status on each line. You need the plugin's "Sensitive registers" right.

1. Open Setup > Plugins > GRC Manager, **Fleet** tab, **Status of the installed versions** block.
   The vendor versions switch is on by default; it is used when NVD enrichment is enabled. The
   **deployment delay** is 7 days (from 0 to 90).
2. Once a day, the "parkvulnerabilitysync" automatic action reads the stable Chrome version rolled
   out to all users (Google VersionHistory API) and the stable Edge version (Microsoft update list),
   for Windows, macOS and Linux. An unexpected answer, or a list whose last release is more than
   45 days old, is ignored: the block says so next to the date of the last reading. Nothing from the
   inventory is sent.
3. Open Assets > Asset security > **Fleet vulnerabilities**, **Status of the installed versions**
   frame. The **Why** column explains each status:
   - Chrome or Edge older than the version published for the platform of the machines: "to update"
     until the end of the delay, then "action required";
   - no delay when an exploited vulnerability (CISA KEV) or a vulnerability scored 7 or more (CVSS)
     affects this exact version: "action required" at once;
   - other software: compared with the most recent version found in GLPI. An older version is "to
     update", never "action required", because this reference does not tell whether the vendor
     published a fix;
   - "unknown" when there is no reference, or when the version number cannot be compared (for
     instance a Debian package `1:2.3-1~deb12u1`).
