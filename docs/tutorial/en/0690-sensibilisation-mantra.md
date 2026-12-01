### Follow the awareness training and phishing of Mantra (clause 7.3, control A.6.3)

If your staff follow their awareness lessons and receive their phishing simulations in Mantra
(LibraCyber), GLPI can bring their results in, in read only.

1. Ask Mantra for a client ID and a client secret of its public API.
2. In Setup > Plugins > GRC Manager, **Connectors** tab, **Connection to Mantra** card, enter them,
   choose the entity of the trainings and campaigns created (only its users are matched), then
   **Save** and **Test the connection**. If the client ID gives access to several companies, the
   message lists them: enter the right one in **Company ID**.
3. For an automatic synchronization, turn the switch on and choose the **frequency** (once a day by
   default).
4. Open People and awareness > **Awareness (Mantra)** and click **Synchronize now**. Each lesson
   becomes an online training (scored out of 100, pass mark of Mantra), with the progress of each
   person; the phishing simulations become one campaign per month, with the rates of opening,
   clicking, data entered and reporting.
5. The **People to support** frame lists those who dropped off or have not started; the frame of the
   **Mantra addresses without GLPI user** shows the addresses to fix in GLPI.
6. On a user form, the **Awareness (Mantra)** tab shows their progress, their lessons and, with the
   right on the sensitive registers, their phishing simulation results.
7. The dashboard cards (training completion and pass rates, phishing trend, Mantra drop-offs) and
   the evidence of control A.6.3 count these data.
