### Monitor a control every day with an automated test (clause 9.1, A.5.36)

A one-off effectiveness test proves that a control worked on the day of the test. An automated test
monitors it every day and keeps the evidence of this monitoring. It adds no new calculation: it
reads a risk indicator (KRI) that GRC already measures, from a GLPI saved search, data from a
connector or values entered by hand.

1. Prepare the indicator in **Risk indicators (KRI)** (risk section of the GRC menu), for example
   "Unencrypted laptops" (automatic source) or a KRI based on a saved search (step
   {{step:0670-kri-recherches-rapport-comite}}), with its orange and red thresholds.
2. Open the control (**GRC > Security controls (SoA)**, for example A.8.24), **Automated tests**
   tab.
3. In **Add an automated test**, describe what the test checks ("Every laptop is encrypted"),
   choose the **Indicator read** and the condition **The test fails when**: the indicator is in the
   red, orange or red, or the value reaches a **Threshold of the test** of its own. Click **Add the
   test**: a first result is computed at once.
4. Every day, the **controlautotest** automatic action measures the indicator and records the
   result, **Passed** or **Failed**. The **History (evidence of monitoring)** table shows each check
   with its value and the condition applied that day: this is the evidence to show the auditor.
5. When a test fails, the owner of the test plan (**Effectiveness tests** tab) receives the
   "Automated test of a control failed" notification. If it still fails after 7 days, the CISO group
   is warned too. Set this delay in **Setup > Plugins > GRC Manager**, **Controls, audits and
   evidence** tab, **Automated tests of the controls** box (0: never).
6. Nothing is corrected automatically: on a failed test, click **Create a ticket** or **Open a
   non-conformity (corrective action)**. The non-conformity carries the reference of the control and
   appears in the **What blocks this control** tab.

Only the people who can see the indicator see its value; the other readers of the control only see
**Passed** or **Failed**. To keep the history of a test you no longer need, deactivate it (**Change
the test**, **Active** box) rather than deleting it.
