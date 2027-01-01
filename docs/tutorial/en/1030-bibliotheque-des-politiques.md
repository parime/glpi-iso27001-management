### Make policies available in "My policies"

"My policies" (a tab of each user's preferences, next to **Policies to read**) is the read-only
library of approved policies: everyone finds there, at any time, the policies meant for them, in
their version in force, without any right on the plugin.

1. In **Setup > Plugins > GRC Manager**, **People** tab, **Types of policies in "My policies"**
   block, tick the types you use and add your own, one per line.
2. On each policy form, choose its **Type of policy**, and give it a short **Code** (for example
   POL-SI-001) so that it is easy to find.
3. Choose its **Confidentiality**:
   - **Public**: every person logged in to the entity sees it, even without a distribution (IT
     charter, general security policy, health and safety);
   - **Internal** (default): only the people in its audience see it, once the policy has been
     distributed;
   - **Restricted**: the people in its audience, its owner and the people who can edit policies.
4. For a sensitive policy, tick **Log consultations**: each opening is then recorded (who, when,
   which version) in the **Consultation log** tab of the policy. These are personal data: tell the
   readers; the reading page reminds them.
5. Set the **retention period** of this log in the same configuration block (365 days by
   default, 0 for no limit, 3650 days at most). Every day, the automatic action
   **policyconsultationretention** deletes the older entries, and the entries of a user purged
   from GLPI go with them. Record this processing in your record of processing activities:
   purpose "prove that the readers had access to the sensitive policies", data subjects "readers
   of the policies", data "identifier, date and version read", recipients "policy managers",
   period "the one set here".

In "My policies", readers search by code, by name or by a word of the text (case and accents
ignored) and filter by type. An excerpt shows the passage found. Only the policies meant for them
are searched: a policy reserved for top management never appears, neither in the results nor in
the counts.

The audience (groups, profiles and entities of the **Reading acknowledgement** tab) is the current
one:

- a person who joins the group after the campaign was launched reads the policy and confirms it;
  they receive the request the next day at the latest, with the same period counted from their
  arrival;
- a person who leaves it can no longer open the text or the documents. Their confirmations remain
  recorded; if they had not confirmed, they are no longer counted in the rate nor reminded;
- to withdraw access to a policy, simply change its audience.

A document attached to a policy can be a file or a **web link** (**Web link** field of the document form,
address starting with http:// or https://): the link opens in a new tab and its consultation is recorded like
that of a file. If a file is no longer on the server, the readers see **Document not available** with whom to
tell, and the policy form shows it to the people who can edit the policy.
