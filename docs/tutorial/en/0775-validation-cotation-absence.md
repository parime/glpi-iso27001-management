### Have a rating validated while a validator is absent

When the only validator of a step is on leave, rating changes are not blocked: his substitute
decides on his behalf, with the same mechanism as the other delegable decisions.

1. The administrator opens the GRC Manager **Setup**, **People** tab, and in the **Delegation during
   an absence** box ticks **Risk rating validation**, then clicks **Save**.
2. Before leaving, the validator opens his **Preferences** in GLPI, **Authorized substitutes** tab,
   chooses his substitute and fills in the **Substitution start date** and the **Substitution end
   date**.
3. During the absence, the substitute is notified like the validators of the step and finds the
   request in **GRC > My space**, marked **On behalf of ...**. In the **Rating validation** tab of
   the risk, he approves the step or rejects it with a reason.

Fictitious example: Vera Valideuse, the only member of the risk committee, is away from 1 to
15 August; Simon Suppleant approves in her place the higher probability of the air conditioning
failure. The history of the request shows "Simon Suppleant on behalf of Vera Valideuse".

The person who made the request never validates it, not even as a substitute or on behalf of an
absent person, and the same person never decides two steps, in his own name or by delegation. Each
decision of the substitute also appears in the **ISMS organisation > Responsibilities > Delegated
decisions** page and in the audit log of the plugin.
