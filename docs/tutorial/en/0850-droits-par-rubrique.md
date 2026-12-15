### Giving a profile access to one section only: the training example (clause 7.2)

A person in charge of training and awareness does not need to see the risks, the audits or the
controls. From this version on, the **People and awareness** section has its own right: a profile
that only has it sees nothing else of the plugin.

1. Open **Administration > Profiles** and choose the profile to set up (or create one, standard
   interface).
2. Open the **GRC Manager** tab. A box reminds what each line opens:
   - **GRC plugin administration (settings)**: the plugin settings, and the few screens that have
     no line of their own;
   - **People and awareness (training, phishing simulations, skills, staff compliance)**: only this
     section;
   - the other lines add access to a sensitive register (risks, continuity, GDPR...) or the right to
     take a decision.
3. For a "training" profile: tick only the **People and awareness** line, **Read** to consult, with
   **Create**, **Update**, **Put in trashbin** and **Delete permanently** to manage the sessions,
   campaigns and skills. Leave **GRC plugin administration (settings)** unticked.
4. In the **Administration** tab of the same profile, give read access to **Users**: the compliance
   of each person and the declared skills need it.
5. Save. The people of this profile see in the **GRC & Compliance** menu the **People and
   awareness** section only (training, phishing, skills, staff compliance) and its dashboard cards;
   every other page of the plugin is refused to them.

To see the score and result of each participant, also tick **Read the results by person
(trainings)**; without it, only the overall rates are shown.

Nothing changes on upgrade: each existing profile receives, for the new line, the boxes it had for
**GRC plugin administration (settings)**, and so keeps exactly the same access. The other sections will get
their own line in the next versions.
