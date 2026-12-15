### Fleet vulnerabilities PDF report for management (control A.8.8)

The fleet vulnerabilities page can be summed up in a PDF of a few pages for management, to file
as evidence for control A.8.8.

1. Open Technical security > **Fleet vulnerabilities**. If needed, choose a filter: **All**,
   **Priority** or **Past the deadline**.
2. Click **PDF report for management**, at the top right. The report follows the rights, the
   entities and the filter shown: a vulnerability you do not see on the page is never in the PDF.
3. At the top, the percentage of installations up to date, green from 90 %, orange from 70 %, red
   below, and a sentence on the state of the fleet. An exploited vulnerability (CISA KEV) wins
   over the percentage: the sentence asks to fix it first.
4. Then come the tiles of the page (known, priority and exploited vulnerabilities, checked
   versions, remediation deadlines) and the history of the last six months: vulnerabilities
   detected, fixed and still open at the end of each month.
5. **What to do first?** lists ten software, the most urgent first, with the reason (exploited,
   deadline passed, critical CVSS), the number of machines, the CISA deadline and the ticket.
6. Next come the 10 most severe vulnerabilities, the exploited ones first with their CISA
   deadline, then the software requiring an action or an update.
7. The export is recorded in the action log of the plugin. Nothing is kept or sent: the report is
   computed on demand.
8. On the page, the number of machines of a vulnerability or of an installed version opens the
   list of the computers that have the software: version, architecture, contact IP address of the
   inventory agent and date of the last inventory. The IP address only appears with the right to
   read computers. **Export to CSV** and **Export to PDF** use the same columns.
