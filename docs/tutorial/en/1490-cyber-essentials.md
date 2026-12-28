### Following the Cyber Essentials requirements

Cyber Essentials is the security baseline recommended by the British NCSC: firewalls, secure
configuration, updates, accounts and malware protection. The plugin follows your answers and recalls what
GLPI already knows; the text of the requirements (version 3.3, April 2026) is free on the NCSC website.

1. In the plugin configuration, **Frameworks** tab, **National guides** family: tick **Cyber Essentials
   v3.3 (NCSC)** and click **Save**.
2. In the same tab, **Cyber Essentials: entities to follow** box: choose **Whole organisation** or
   **Separate sub-set, justified**, then save. Cloud services and user devices always stay in scope. A
   sub-entity without a choice follows its parent.
3. Open **Regulations > National guides > Cyber Essentials**. Choose the status of each requirement, then
   click **Save all the statuses**.
4. Click the code of a requirement, for example **UM-04** (updates within 14 days). The **Suggested
   evidence** box shows the figures already known, with a link to the page they come from. Check them:
   they cover the entities of your session and never change the status.
5. Name an owner, set a due date and attach the evidence (**Documents** tab). If the requirement does not
   apply, choose **Not applicable** and justify it. For malware, one of the options **MP-02** and
   **MP-03** is enough on each device.
6. Export the status of the register as PDF or CSV; the CSV adds the notes and the mappings.

The codes (FW-01, UM-04...) are those of the plugin: the NCSC only numbers the five themes. The mappings
are indicative, and only a certification body can issue a Cyber Essentials certificate.
