### Notify the person concerned by a data breach

When a work address appears in a breach, the CISO and the DPO are notified (step
{{step:0624-surveiller-fuites-xposedornot}}). GRC Manager can also write to the person (controls A.5.7
and A.5.17). This message is **disabled by default**.

1. If monitoring has just been set up, let it go through all your users first: otherwise everyone gets
   a message about old breaches that are new to the register.
2. Open **Setup > Notifications > Notifications**, then "GRC Manager - Data breach: message to the
   person concerned", and set **Active** to Yes. Exposures already in the register are not sent.
3. On each run, a person receives **a single message**, in their language, for all their new
   exposures: the breach, the site, the date, the types of data and what to do. An exposure is never
   sent twice.
4. To notify someone of an existing exposure, open **GRC > People and awareness > Data breach
   exposures**, tick the rows, then **Actions > Notify the user**.
5. The **User notified on** column and field keep the sending date, as evidence of treatment. Without
   a date, the record says why: no GLPI user, no address, message not enabled. Contact these people
   another way. The date is when the message entered the GLPI queue; a failure of your mail server
   shows in **Administration > Notification queue**.

To adapt the text, edit the template of the same name. The tags `##breachexposure.subject##`,
`##breachexposure.intro##` and `##breachexposure.advice##` give a ready-made, translated text; replace
them with your own if needed (internal phone number, reporting address). To tell the two cases apart:

```
##IFbreachexposure.passwords=Yes## Change your passwords. ##ENDIFbreachexposure.passwords##
##ELSEbreachexposure.passwords## Stay alert. ##ENDELSEbreachexposure.passwords##
```

The list of exposures goes between `##FOREACHexposures##` and `##ENDFOREACHexposures##`, with
`##exposure.breach##`, `##exposure.site##`, `##exposure.date##`, `##exposure.data##` and
`##exposure.passwords##`. Only the person concerned receives this message, even if other recipients are
added to the notification.

In the CISO notification, the `##breachexposure.unreached##` tag gives the number of new exposures
whose user could not be notified.
