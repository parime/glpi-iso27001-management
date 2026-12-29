### Send GRC events to a team channel

GRC Manager can tell a team channel, for example in Microsoft Teams, when something needs action. It sends
an e-mail to the address of the channel, through the notifications of GLPI.

**Why not the webhooks of GLPI?** GLPI has a fixed list of the types of objects its webhooks accept
(tickets, computers...), and a plugin cannot add its own. A security incident, a risk or a non-conformity of
GRC Manager therefore cannot leave through a GLPI webhook. A GLPI webhook active on followups or solutions
even shows an error when one is added to an incident: the item is saved
({{step:0581-incidents-crisis-in-assistance}}).

Example with Teams:

1. In Teams, open the menu of the channel (**...**), then **Get email address**, and copy it. If the entry
   is missing, the Teams administrator has disabled e-mails to channels. In the advanced settings of that
   address, limit the senders to the domain of your GLPI if you can.
2. In GLPI, open **Setup > Plugins > GRC Manager**, **General** tab, **Team channel** frame, and paste the
   address.
3. Choose the **entity** whose events are sent, with or without its sub-entities. Policies are common to all
   entities: their approvals are sent only if the root entity is chosen.
4. Tick the **events to send**, then **Save**. To stop everything, empty the address.

| Event | When it is sent |
|---|---|
| Security incident qualified | The incident leaves the "New" status to be handled, only once |
| Risk above appetite | The risk exceeds the appetite of its category |
| Risk indicator (KRI) in alert | The indicator reaches the alert level you set |
| Evidence to renew | The validity date of a piece of evidence is close |
| Non-conformity opened | Creation, reopening, or observation turned into a non-conformity |
| Approval requested | A version of the statement of applicability or of a policy awaits a decision |

The message contains the event, the type, the identifier, the level or status and the link, never the
description nor the name of a person. All the members of the channel read it, even without a GLPI account; to
read the record, they must sign in to GLPI, with their own rights.

The **title** is not sent by default, because it is free text that can name a person or a weakness. You can
add it in the same frame. The title of a risk stays hidden as long as the e-mails of the sensitive registers
are without details, and the title of a non-conformity attached to a standard is never sent.

Never sent to the channel: incidents with a personal data breach or linked to an alert report, copies of these
incidents, exercises, indicators taken from a saved search, and everything from the registers of personal
data, breaches, alert reports and requests from authorities.

Lowering the appetite can push several risks above it at once: the channel then receives one message per
risk. Every change of these settings is written to the audit log.
