### Be warned of a failing connector, repeat or undo an import

**A message when a connector fails.**

1. Open **Configuration**, tab **Connectors**. Under the table of the status of the connectors, tick **Warn at the first
   failed automatic reading**, then save.
2. Click **Recipients and text: Failure** to choose who is warned. By default, it is the CISO group. A recipient gets
   nothing without the right to read the page of the connector in its entity.
3. Do the same for **Reading restored**.

You get a single message per failure, then another one when the reading works again. GRC checks every fifteen minutes. A
failure already in progress when you enable the alert is reported at the first check. A tool read on click only, or
whose automatic reading is stopped, is never reported.

**Columns that GRC does not recognize.** When you import an EDR export or the results of a phishing simulation, choose
the column of each field and leave **Keep these columns for the next import** ticked. With the next file, your choices
are already made: check, change if needed, import. The button **Use automatic recognition instead** goes back to the
proposal of GRC.

**A wrong file was imported.** Risk register, statement of applicability, custom framework, EDR / XDR alerts, phishing
simulation, SBOM or VEX: the steps are the same.

1. Open the page where you imported the file. At the bottom, **Latest imports** gives the date, the file and the person.
   For a framework, this list is at the bottom of the page **Assessment by framework**.
2. Click **See what can be undone**. Nothing changes at this step. You read three lists: what will be deleted, what will
   be put back as before (former and new value of each field), and what will be kept with the reason.
3. Click **Undo the import** and answer the question.

An item added by the import goes only if nobody has touched it: changed, assessed or linked to something else since, it
is kept. A field changed by the import gets its former value back only if it still has the one of the file. You need the
right to delete to delete, and the right to update to put a value back. The deletion is final.

| Import | What undoing does |
| --- | --- |
| Risk register | Deletes the added risks; puts back the fields, controls and assets of the others. A field that requires a signature or a validation is changed from the form of the risk. |
| Statement of applicability | Puts back the former values of each control. Nothing is deleted. |
| Custom framework | Deletes the added framework, unless it is enabled, assessed or linked to evidence. For a new version, goes back to the previous one requirement by requirement. |
| EDR / XDR alerts | Deletes the created incidents. An existing incident completed by the file stays as it is. |
| Phishing simulation | Empties the campaign, which stays. Not possible if the file replaced earlier results: no second copy of this personal data is kept, import the right file. |
| SBOM and VEX | Deletes the SBOM and its VEX statements; puts back the replaced statements. |

A control of the statement of applicability now has a **Historical** tab: it keeps each value replaced by an import, by
its undoing or by hand.
