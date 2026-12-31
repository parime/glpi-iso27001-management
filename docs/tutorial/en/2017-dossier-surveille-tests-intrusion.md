### Read penetration test reports automatically

Do your ZAP, Nuclei, Nmap or Burp Suite scans run every night? Drop their reports in a folder of the server: GLPI reads
them on its own, with the same checks as an import by hand (see {{step:0625-tests-intrusion-analyses-applicatives}}).
This is off until you set a folder.

1. The person who administers the server creates a folder, outside the web folder and the files folder of GLPI. They
   give read access to the account that runs the automatic actions, then add one line to `config/local_define.php`:

   ```php
   define('PLUGIN_GRCMANAGER_SCAN_DIRS', ['/srv/grc-scans']);
   ```

   Automatic actions must run from the command line: a scheduled task of the server runs `php front/cron.php` every
   minute or every five minutes. Nothing is read from a web page.
2. In **Setup**, **Assets** tab, block **Penetration tests: watched folders**, click **Add a watched folder**.
   Give a name, the folder, the entity of the findings and, if you want, the penetration test of the compliance
   calendar. GLPI never guesses the entity or the test.
3. Choose what happens to a file once read: it stays where it is, or it is moved to the `imported` or `rejected`
   sub-folder. GLPI never deletes a file.
4. Turn on **Read this folder every hour** and save.
5. Open the scanner reports page: the **Reports read automatically** card shows each file, its result and the reason
   for a refusal.

A file is read once it has not changed for two minutes. The same report dropped twice creates no duplicate. A refused
file does not stop the next ones from being read. A failure is reported only once by the "Security test reports not
read" notification, set in Setup > Notifications.

Your decisions stay: an accepted risk, a false positive or a retest is never erased by a reading
(see {{step:2012-suites-des-constats-et-preuves}}).

**Vulnerabilities found by Nmap.** Run for example
`nmap -sV --script vuln,vulners --script-args vulns.showall -oX report.xml portal.example.test`. The plugin reads the
vulnerabilities reported by the scripts, with their CVE. Without `vulns.showall`, a script says nothing when the
vulnerability is gone: the finding then stays open until a retest.
