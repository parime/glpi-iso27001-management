### Follow the calibration of measuring equipment (ISO 9001)

With ISO 9001 active, the GRC menu has a **Quality (ISO 9001)** section. Its first page, **Measuring
equipment**, follows the instruments whose measurements must be reliable (requirement 7.1.5 of the
standard): scales, thermometers, analysers, test benches...

1. Give the right to your quality manager: **Administration > Profiles**, **GRC Manager** tab,
   **Quality, ISO 9001** row (read, create, update, delete), and the **Access** box of the
   **Standard: ISO 9001** row. At installation, only the Super-Admin has this right. The row is only
   offered when ISO 9001 is active.
2. Open the form of a peripheral, network device, computer or passive equipment, **Calibration** tab.
   The inventory is not copied: an asset becomes measuring equipment when it has a calibration plan.
   Give the **periodicity** (in months), the **alert delay** before the due date, the **responsible
   person** and, if needed, a first due date, then click **Follow as measuring equipment**.
3. Add the certificate in the **Documents** tab of the asset, then, in the **Calibration** tab, record
   the calibration or verification: date, result (**Conforming**, **Adjusted, then conforming**, **Not
   conforming**), laboratory or person, certificate reference and document. The next due date is the
   date plus the periodicity, unless you enter another one.
4. A **Not conforming** result offers the **Create a nonconformity** button: the nonconformity is
   linked to ISO 9001, with requirement 7.1.5, to check the measurements made since the last
   conforming calibration.

The **Quality (ISO 9001) > Measuring equipment** page lists the equipment of your entities: the
equipment whose last calibration is **Not conforming: do not use** first, then overdue, due soon, up
to date and without a due date; one card per status filters the list. The
**calibrationdue** automatic task warns daily the person responsible for equipment that enters the
alert delay or becomes overdue, then once a month while it stays so. The email only goes to people
who have the **Quality** section and access to ISO 9001 in the entity of the equipment; other
recipients can be added to the **Measuring equipment to calibrate** notification. When ISO 9001 is
not active, the section, the tab and the alert disappear, with no data lost.
