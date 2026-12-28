### Alert the crisis team and follow the confirmations (control A.5.29)

1. Enable the feature, which is off by default: plugin configuration page, **Risks and incidents**
   tab, **Crisis alerts** box. Set the time left to confirm (15 minutes by default). Check that the
   GLPI e-mail notifications work: GLPI sends the message. **GLPI sends no SMS and makes no phone
   calls**: keep a phone procedure for the case where e-mail itself is down.
2. Prepare the directory in advance: in **Assistance > Crisis and continuity**, **Crisis message
   templates** tab, the **distribution list** of the template names each main contact and their
   deputies. People need an active GLPI account and a profile in the entity; the others are left out
   and counted on the screen.
3. Open the crisis room of an exercise or of a real crisis, or the **Crisis alerts** tab of a
   continuity plan, then click **Prepare an alert**. Nothing is sent at this step.
4. Check the subject and the message: everyone ticked reads them, even without any right on the
   incident. Untick the people not to call. From a plan, say whether it is an exercise or a real
   alert; an exercise is announced in the subject and at the start of each message.
5. Tick the confirmation and click **Launch the alert**. Each person receives an e-mail with a link.
   They log in to GLPI and answer **I am available**, **I have received the alert** or **I am
   unavailable**. The alert also appears in **My GRC space**. Nobody can answer for someone else.
6. Follow the answers on the alert page, refreshed every 30 seconds. The phone numbers come from the
   GLPI user records and are shown only to the people who manage the crisis.
7. When a main contact is unavailable or does not answer in time, the line changes to "Deputy to
   call": click **Call the deputy now**. If you ticked the automatic calls at launch, the GLPI
   scheduled task does it. Each person is called only once.
8. Click **End the alert** once the team is gathered. The alert also ends with the crisis room, and
   after 24 hours at the latest.
9. The **mobilisation time** (when every line has at least one confirmation) is in the PDF report of
   the exercise and in the crisis journal, without any name or number. Compare it from one exercise
   to the next.
