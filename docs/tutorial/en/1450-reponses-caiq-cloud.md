### Prepare your answers to the CAIQ cloud questionnaire (CSA CCM)

You offer an online service and your customers ask for a "CAIQ"? It is the questionnaire of the Cloud
Security Alliance (CSA), drawn from its cloud control matrix, the CCM. GRC helps you prepare your answers,
say who does what between you and your customers, and keep the evidence.

The CSA keeps the free version for internal reference and forbids modifying or redistributing it. **GRC
therefore holds no question**: you import the official file yourself. First read the
[licensing FAQ of the CSA](https://cloudsecurityalliance.org/artifacts/ccm-aicm-licensing-faq). Commercial
use, consulting and customisation need a licence.

1. In the plugin configuration, **Frameworks** tab, tick **CSA CCM (Cloud Controls Matrix)** and save.
2. In the **CSA CCM and CAIQ: your file and your services** block, follow the link to download the
   machine-readable bundle. Unzip it, then unzip the OSCAL archive it contains.
3. In **Create or import a custom framework**, choose the OSCAL catalog (the JSON file whose name ends with
   `oscal_catalog.json`). GRC checks the file and shows what will be added; confirm. Leave this custom
   framework unticked: it is only used here.
4. Back in the CSA CCM block, choose the imported file, confirm that your organisation is allowed to use it,
   set the entities that offer a service (IaaS, PaaS or SaaS), then save.
5. Open **Policies and procedures > CAIQ answers**. The questions are sorted by domain. Choose an answer and
   who implements the measure, then save the domain.
6. Click the number of a question to explain your answer, write what the customer must do, name an owner and
   attach the evidence in the **Documents** tab. A question that does not apply must be explained.
7. **Export CSV** gives your answers with the question numbers. Copy them into the official questionnaire.
8. To question a cloud provider, unfold **Ask a cloud provider the same questions**, tick a few domains and
   create the template. It joins your supplier questionnaire templates; it only holds the numbers, the
   supplier reads the questions in its own copy.

A new version of the CCM is out? Import it as a new version of the same framework, then save the CSA CCM
block again: your answers are kept and the new questions added.

These answers are your own statement. GRC does not check them, sends nothing to the STAR registry and gives
no certification.
