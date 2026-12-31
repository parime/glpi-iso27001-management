### Decide what to do with a finding and keep the automated tests as evidence

A penetration test or a scanner found a problem. You cannot always fix it right away, and sometimes it does not
exist. Say so in GRC, with the reason: nobody will have to guess later.

1. Open the page of scanner reports and penetration tests
   (see {{step:0625-tests-intrusion-analyses-applicatives}}) and find the finding. Fictitious example: "Old TLS
   version" on `portal.example.test`.
2. Click **Accept the risk or false positive**, then choose:
   - **Accept the risk for a time**: write the reason and the review date. GRC creates a waiver. Another person must
     approve it; until then, the finding is still to be handled;
   - **False positive**: write why the vulnerability does not exist. The finding leaves the open findings. You can
     reopen it.
3. To follow a correction, click **Open a non-conformity**. There is only one per finding, and its form leads back to
   the finding.
4. After the correction, record a retest. Every retest stays visible under the finding; the most recent one decides
   whether it is closed.

An accepted risk still counts among the open findings. Once the review date has passed, the finding is to be handled
again.

**Automated tests as evidence.** On a control, **Automated tests** tab
(see {{step:0833-tests-automatiques-mesures}}), click **Add the history to the evidence**. A PDF of the last twelve
months joins the documents of the control and the evidence pack. GRC can also suggest an effectiveness test from this
history: read it, then record it. Nothing is recorded without your click.

To be told when a test passes again, enable the "Automated test of a control back to green" notification in Setup >
Notifications. It is disabled at first.
