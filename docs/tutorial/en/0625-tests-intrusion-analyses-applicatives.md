### Follow the findings of penetration tests and application scans

A penetration test or a web application scan finds flaws that the network scanner does not see:
injection, missing security headers, exposed files, services open for no reason. The plugin reads
the results of **ZAP**, **Nuclei** and **Nmap** (free), of **Burp Suite** Professional and of a
**generic CSV** file for any other tool or the report of a provider. GLPI never runs a scan: it only
reads the files you import. To make them evidence of control A.8.29 (security testing):

1. Export the results:
   - **ZAP**: **Traditional JSON Report** or **Traditional XML Report** (Report menu, or the `-J`
     or `-x` option of the packaged scans);
   - **Nuclei**: run the scan with `-jsonl -o results.jsonl` (or `-json-export results.json`);
   - **Nmap**: run the scan with `-oX results.xml`; each open port becomes a low finding to review
     (expected service or not);
   - **Burp Suite**: select the issues, then **Report issues**, **XML** format;
   - **Generic CSV**: one line per finding, columns `host`, `name` and `severity` (critical, high,
     medium, low, or a CVSS score), and optionally `port`, `test_id`, `cve`, `solution`,
     `location`, `tool` and `date` (YYYY-MM-DD). Comma or semicolon separator.
2. Open **Assets > Asset security**, card **Vulnerabilities**, then **Vulnerability scanner
   reports**. Import the file: the format is recognised automatically. The **Download an example
   file** links give a fictitious file for each tool.
3. For a report delivered as a document, unfold **Add a finding by hand**: host or web address,
   title, severity, date found, and if needed the address concerned, the tool or provider, the
   CVEs, the computer and the solution.
4. In the list of findings, the **Source** filter set to **Penetration tests and application
   scans** shows only these findings. Each one shows the address concerned, the confidence given by
   the tool and its remediation deadline according to the deadlines by severity of the plugin
   (**Setup**, **Assets** tab). **Propose a ticket** creates a ticket with the finding and its
   solution, even without a linked computer; nothing is created without this click.
5. Once fixed, click **Record a retest**: date, result (**Fixed** or **Still present**) and
   comment. "Fixed" closes the finding at that date; the retest badge stays visible in the
   **Follow-up** column.

By default, a finding is also closed when a later report of the same tool on the same host no
longer shows it. If the tests are done by a provider, tick in **Setup**, **Assets** tab, **Close a
security test finding only after a dated retest**. The form of control A.8.29 shows the open
findings by severity, those past their deadline, the fixed findings and the number of retests in
the last twelve months.
