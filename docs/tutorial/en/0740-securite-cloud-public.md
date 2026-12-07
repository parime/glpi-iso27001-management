### Follow the security of your cloud accounts with Prowler or ScoutSuite

Prowler and ScoutSuite are two free tools that read the configuration of your AWS, Azure or Google
Cloud accounts and report what departs from good practice (CIS, ISO/IEC 27001). GRC Manager never
connects to your accounts: you run the tool yourself and import its report.

1. Run the tool with a read-only account, for example `prowler aws -M json-ocsf` (the
   `*.ocsf.json` file is in the `output` folder) or `scout aws` (the file
   `scoutsuite-report/scoutsuite-results/scoutsuite_results_*.js`).
2. Open **Assets > Asset security**, **Hardening** group, **Public cloud security** tab. In
   **Import a cloud report**, choose the file then **Import**. To try it without a cloud account,
   the **Download an example file** link gives a fictitious report.
3. The **Open findings by account and service** table shows where the gaps are. The severity
   badges go from Critical (red) to Information; each finding tells whether it is **New** in the
   last report or **Still present**.
4. In **Cloud accounts**, link each account to its supplier from the register (the plugin
   suggests one from the name: check it) then **Link**. The supplier form, **Security** tab, then
   shows the open findings of its accounts.
5. Click a finding to see the detail, the remediation advised by the tool and its references.
   **Propose a non-conformity** or **Propose a treatment action** (on a chosen risk) creates the
   record, which you complete with an owner and a due date.
6. Once fixed, run the tool again and import the new report: the findings that are gone are
   marked **Fixed**. Controls A.5.23 and A.8.9 show these results as evidence.
