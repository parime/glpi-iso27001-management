### Prepare the certification audit with a target date

1. Open Dashboard > **Certification readiness**. The "What is this page for?" box explains what is
   expected.
2. Give a **target date**: either in the "Settings of the certification readiness" box (for
   instance 3 December), or by planning the audit itself. An audit whose type is "Initial
   certification audit", "Surveillance audit 1 or 2" or "Recertification audit", or an event of the
   compliance calendar of the same kind, is used automatically: nothing to enter twice.
3. Each step not done gets an **advised deadline**, counted back from the target date (the
   foundations first, then the internal audit, the management review and the treatment of
   nonconformities). A step whose deadline falls within 14 days is marked "At risk of being late"; a
   passed deadline is shown in red. This alert period is set in the "Alert (days)" field, and the
   "Advised deadlines per step" button opens the table of the number of days before the target date
   for each step (for instance internal audit 60 days, management review 30 days before an audit on
   15 March). A period set against the logical order (management review advised before the
   internal audit) is reported, never corrected for you.
4. Choose the **owner of the preparation** (otherwise, the owner of the target audit). The
   `certificationreadiness` automatic task sends them the "Certification step at risk" notification
   when a step approaches or passes its deadline, once per step and per state. Nothing is changed
   automatically. They must be able to read the plugin in every entity, since the state covers the
   whole ISMS.
5. The advised deadlines appear in the **compliance calendar** (and in the owner's planning), with a
   link to the step to complete.
6. Adjust the **thresholds** if needed: coverage target of the audit programme (100% by default, over
   the last three years) and share of trained participants (80% by default).
7. Once certified, enter the **certification date** (or complete the initial certification audit):
   the "Maintenance cycle" box shows the two annual surveillance audits and the recertification after
   three years, the target date follows the next one, and the steps to redo each year (risk
   assessment, SoA, internal audit, management review) are highlighted. Spreading the internal audits
   over the cycle stays in the **multi-year audit programme**.
8. The settings require the right to modify the plugin; the page stays readable with the read right.

The steps follow the active standards (**General** tab, **Active standards** box). Without
ISO/IEC 27001, the Statement of Applicability and the continuity exercises are no longer asked for:
the page keeps the steps of the harmonised structure (scope, context, policy, roles, risks,
objectives, competence, awareness, internal audit, management review, nonconformities), useful for
ISO 9001, 14001, 45001 or TAPA. When several certifiable standards are active, one indicator per
standard is shown under the score, computed on its own steps. GDPR has no indicator: it leads to no
certification.
