### Follow customer satisfaction (ISO 9001)

With ISO 9001 active, the **Quality (ISO 9001)** section of the GRC menu has a **Customer
satisfaction** page (clause 9.1.2 of the standard): it keeps track of what customers think of the
products and services, so that it is analysed and the actions decided are followed.

1. You need the **Quality, ISO 9001** right and access to the ISO 9001 standard (see
   {{step:0890-equipements-de-mesure}}).
2. Click **Record a customer feedback**. Give a **subject** (for example "Annual satisfaction survey"
   or "Complaint about a late delivery"), the **type of feedback** (satisfaction survey, complaint,
   compliment, suggestion), the **customer or segment**, the **date of the feedback** and, if needed,
   the GLPI ticket in which the customer expressed it.
3. For a survey, fill in the **Survey results** part: start of the period covered, number of
   **questionnaires sent**, of **respondents** and the **average score out of 5** (divide a score out
   of 10 by 2).
4. Analyse the feedback: **person in charge of the follow-up**, **analysis and actions decided**, then set the status to
   **Analysed, actions in progress**. A complaint is closed once the **date of the answer to the
   customer** is given. If the cause must be corrected, click **Create the nonconformity**: it is
   attached to ISO 9001, with clause 9.1.2, and its corrective action is followed in the
   nonconformity register.

Above the list, choose the **period of the indicators** (last 3, 6, 12 or 24 months): the number of
feedback items per type, the **average score of the surveys** (weighted by the number of
respondents), the feedback to analyse and the complaints not closed, each leading to the filtered
list.

The **Satisfaction surveys of GLPI tickets** frame shows, without entering anything again, the
surveys GLPI sends when the tickets of your entities are closed: surveys sent, answers and response
rate, average score brought back to 5, satisfied customers (4 or more) and dissatisfied ones (2 or
less). It requires the **Statistics** right of GLPI; surveys are enabled per entity (Administration >
Entities > Assistance). To keep these figures as evidence, click **Record these results**: a
prefilled survey opens, saved only when you add it.

The **Customer feedback to analyse** card can be added to the dashboard. Nothing changes
automatically: the status is always chosen by the user.
