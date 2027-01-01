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

**A wrong file in the risk register.**

1. Open **Risks**, then the import page. At the bottom, **Latest imports** gives the date, the file and the person.
2. Click **See what can be undone**. Nothing is deleted at this step: you read the list of the risks that will be
   deleted, and the list of the risks kept with the reason.
3. Click **Undo the import** and answer the question.

A risk changed since, or to which an action, a document or a ticket was added, is kept. The risks that existed before
and that the file updated keep their new values: the former ones are in their **History** tab. The deletion is final.
