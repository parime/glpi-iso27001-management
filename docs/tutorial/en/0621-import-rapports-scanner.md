### Import the reports of a vulnerability scanner

The vulnerabilities of the fleet first come from the inventoried software. A network scanner finds
others: exposed services, obsolete protocols, sensitive files. The plugin reads the reports of the
free Greenbone Community Edition (OpenVAS), and those of Tenable Nessus, Qualys VM and Rapid7
InsightVM. It only reads files: it starts no scan and calls none of these tools. To turn them into
evidence for control A.8.8:

1. Export the report of a finished scan:
   - **Greenbone**: open the report, choose **Download** and the **XML** format;
   - **Nessus**: in the scan, choose **Report**, then the **Nessus** format (`.nessus` file);
   - **Qualys**: generate a host-based scan report in the **XML** format, then download it;
   - **InsightVM**: create a report in the **CSV Export** format with at least the columns
     **Asset IP Address**, **Vulnerability ID** and **Vulnerability Test Result Code** (add
     **Asset Names**, **Vulnerability Title**, **Vulnerability CVE IDs**, **Vulnerability CVSSv3
     Score**, **Service Port** and **Vulnerability Test Date** for a complete finding).
2. In GLPI, open **Assets > Asset security**, card **Vulnerabilities**, then **Vulnerability scanner
   reports**. The **Download an example file** links give a fictitious report for each tool.
3. Choose the file and click **Import**: the format is recognised automatically. Each finding is
   matched to the GLPI computer with the same name or IP address. Hosts that are not recognised are
   listed in **Scanned hosts not matched to a computer**: choose the computer and click **Match**;
   the next imports reuse this choice.
4. Handle the critical and high findings first. The **Remediation deadline** column compares each
   finding with the deadlines of the plugin (**Configuration**, **Fleet** tab, vulnerability
   remediation deadlines). The **Propose a ticket** button creates a ticket linked to the computer,
   with the finding and its solution. Nothing is created without this click.
5. After the next scan, import the new report. The **Follow-up** column shows whether each finding
   **Appeared**, has been **Present for** some days or is **Fixed**. The **Import history** counts,
   for each scan, the findings that appeared, are still present and were fixed.

A finding whose CVEs are already known in the fleet for the same computer (software watch or EDR)
carries the **Already known in the fleet** badge; a finding also reported by another scanner
carries the **Also seen by** badge. Neither is counted twice in the **Security 360°** tab of the
computer. Open findings also appear on the form of control A.8.8; the KRI "Open critical or high
scanner findings" tracks their number over time.
