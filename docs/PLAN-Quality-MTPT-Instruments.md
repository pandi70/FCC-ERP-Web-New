# Plan: Quality MT / PT registers and instruments

Source: `07.Quality` copied 28-12-2026. The desktop developer changed these screens between 8 and 18 December 2026.
The earlier plan (`PLAN-Quality-Stores-PPC-Release.md`) left MT/PT for later because the old registers were hidden
and had 0 rows. The new screens replace them, and the database scripts in `07.Quality/Quality/Scripts` give rights
to EMP0017, so Quality is starting to use them.

The running card part of the same copy (`25. Productionnew`) is already moved; see "Done 28-12-2026" at the end.

## What the desktop has now (about 17,000 lines of C#)

| Menu | Screen | Tables | Lines |
|---|---|---|---|
| Instrument | Instrument Master | QC_Equipmentdetails | 710 |
| Instrument | Instrument Details (calibration history) | QC_Equipmenthistory | 691 |
| Instrument | Instrument Request | Instrequest | 519 |
| Instrument | Excel of the master and history | | 191 |
| Masters | MT PT Type Master | PTTypeMaster | 389 |
| Masters | Test Standard / Acceptance Standard Master | PTTestStandard, PTAcceptanceStandard | 471 |
| Masters | PTMT Material Master: material code to its PT and MT setup | PTPTSMaster | 562 |
| MT PT | PT Batch Details: daily consumables and instruments | DPBatchDetails, PT_Instrumentdate | 602 |
| MT PT | MT Batch Details: particles, conditioner, light meter, thermometer, yoke | MTConsumable, PT_Equipment_Reference | 643 |
| MT PT | PT Register New, with print and Excel | PTRegisterMaster, PTRegisterDetails | 3,400 |
| MT PT | MT Register New, with print and Excel | MTRegister, MTLighteningpower, MTpolelegspace, SurfaceCondition | 1,800 |

Old screens the New ones replace: MT Register, PT Register, MT Report, PT Report.

## Steps

### Q1. Instruments (first: Batch Details and the running card need it)
- **Instrument master.** The INS running number is given on save. The record holds the FCC ID, description, make,
  model no, serial no, range, least count, accuracy, instrument and equipment type, location, calibration frequency,
  instrument and calibration resource part codes, and request id.
- **Calibration history.** The New list shows each instrument with its latest calibration. Add calibration records
  the last and next calibration dates, standard, calibrated by, certificate reference, source, error, verified by
  and status (Accepted / Rejected). Modify changes one record, never the whole history.
- **Instrument request.** Anyone can raise one; the Request No is numeric. When QC enters remarks, it closes.
- **Due status everywhere:** Rejected (red), Overdue, Due in N days. Excel of the list and of the history.
- **Then:** the running card's pressure-test Instrument cell picks only calibrated instruments (latest calibration
  Accepted, not overdue), as the desktop now does. PPC paint instruments can use the same list.

### Q2. MT / PT masters
- MT PT Type Master. The procedure no is the key and can't be changed after saving; it has test type MT/PT and issue.
- Test Standard and Acceptance Standard masters, which share one screen.
- PTMT Material Master: a material code gets one PT setup and one MT setup (type, test standard,
  acceptance standard). The registers use it to fill in the test details for a part.
- Small lists in `lookup_values`:
  - surface condition, with Welded and Forged added;
  - MT lifting power and pole spacing, each tied to the current type (AC / DC).

### Q3. Batch details
- **PT Batch Details:** one row a day for penetrant, remover and developer (batch, make, expiry), plus the
  instruments used. PT Register New does not open until today's row exists.
- **MT Batch Details:** saves particle and conditioner batches, and light meter, thermometer and yoke equipment.
  An existing batch is updated; a new one is added. MT Register New picks the latest of each.

### Q4. PT Register New
- **New:** choose a GRN and part. The castings grid lists each casting; the test details are filled from the
  material setup (Q2) and today's batch (Q3). Save gives each casting a PT No: P + year letter + 4 digits.
- **Modify:**
  - Each PT record has its own Date of Test, procedure and standards.
  - If the Date of Test changes, the record is copied as PT No + A (B, C ...) with the new date.
  - For the general "PT" procedure, the standards are typed in instead of picked.
- **View:** print the PT report, and Excel of every record in a date range.
- The desktop's old-data Excel upload is hidden there for all users, so it isn't moved.

### Q5. MT Register New
- Same flow as PT, from a GRN or SRN, but every value is stored on its own MT record.
- **Fields:**
  - magnetization type, wet particle volume, lighting, particle application, sensitivity check, post-cleaning,
    indicator type and heat number;
  - procedure issue, with old records keeping "W0103 Iss 2";
  - typed standards for the general "MT" procedure.
- The current (AC / DC) narrows the lifting power and pole size lists. Print the MT report, and Excel.

### Old data
Add a `quality:import-old-mtpt` reader, like the other imports. It covers instruments and history, masters,
batch rows and both registers, and runs once SQL access works again.

## Questions for Quality
1. Are MT PTS Master, PT PTS Master, MT Particle Calibration Master and WO Procedure Master still used? They are on
   the old Masters menu, the new screens don't read them, and this plan leaves them out.
2. Is "On Site Calibration" (Instrument menu) still used? It isn't in the copied code changes.

## Done 28-12-2026: running card changes from `25. Productionnew`
- **Material traceability:**
  - Valve type (Globe / Butterfly) names the rows, using the same names as the desktop `ValveComponents.cs`.
  - Butterfly hides the 4th and 8th rows, which are cleared when the type changes.
  - New: an 8th row and a Mat code column.
  - Up to 3 additional components (component, part, mat code, heat, FCC unique no, NDT no).
- **Part picker:** parts on the serial's issue orders come first; typing 3 letters searches the part master.
  Picking a part fills its mat code.
- **Pressure test "Witnessed by":** covers shell, seat, gasket, packing leak and actuator test. Shell, seat and
  gasket moved here from Functional tests, and old cards are read from the old place.
- **Functional tests:** sub assembly weight, observation and calibrated by.
- **Other fields:** actuator and positioner serial numbers on the valve tab; a 2nd expiry date on each paint coat.
- **Positioner calibration:** shows and prints one Deadband % column. Saved closing values are kept.
- **Prints:** the running card print and the VTC show all of the above.
- **Not done yet:** the Instrument picker, which waits for Q1.
