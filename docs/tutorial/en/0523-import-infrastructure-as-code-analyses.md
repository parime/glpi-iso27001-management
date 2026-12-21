### Import the infrastructure as code analyses of an application (controls A.8.9, A.8.27 and A.8.32)

Your infrastructure files (Terraform, CloudFormation, Kubernetes, Dockerfile...) can be analysed by
free tools: **Checkov**, **KICS** or **Trivy**. GLPI runs no analysis: you import the report produced
by the tool, and the plugin follows its findings from one report to the next. You need the right to
update the Asset security section and to read the applications.

1. Produce the report in the folder of the repository of the application:
   - Checkov: `checkov -d . -o sarif` (file `results.sarif`);
   - KICS: `kics scan -p . -o .` (file `results.json`), or `--report-formats sarif`;
   - Trivy: `trivy config --format json -o trivy.json .`, or `--format sarif`;
   - any other tool that produces SARIF 2.1.0.
2. Open Technical security > **Code security**, box **Infrastructure as code analyses**, or
   the **Code security** tab of the application.
3. Choose the **application** (on the page only), the **report file** (.json or .sarif), then click
   **Import the report**. The message gives the findings that appeared, are still present and were
   corrected.
4. The open findings join the list of **open alerts** with the **Infrastructure as code** badge, the
   tool, their severity (coloured badge) and their deadline, computed by the vulnerability
   remediation policy. A badge tells whether they are **new in the last report** or **still
   present**.
5. After the fix, import the next **full report** of the same tool: a missing finding is marked
   **corrected** (list **Recently corrected findings**); if it comes back, it is reopened. The same
   file imported twice and a report older than the last one are refused, without changing anything.
6. On the form of controls **A.8.9**, **A.8.27** and **A.8.32**, an evidence box gives the number of
   applications analysed, of open findings and of findings past their deadline, and of findings
   corrected in the last 90 days. The bin button of the history deletes the results of a tool for an
   application.
