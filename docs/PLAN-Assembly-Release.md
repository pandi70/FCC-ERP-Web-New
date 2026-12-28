# Plan: Assembly, Assembly Acceptance Note and Product Release

Prepared 2026-12-27 from the old code: the VB6 desktop (`98.ERP23JAN2023`, menus Assembly, Quality, Stores and Plan),
`25. Productionnew` (C#) and `10.Product Release` (C#). The old databases could not be reached on this date (off the office
network), so row counts are still to be checked before each step is imported.

Decision (2026-12-27): build Assembly and the AAN first, then Product Release. Invoicing (invoice, tax invoice, proforma /
packing list, sales return, Tally export) stays in the VB6 desktop for now.

## Why this order

Product Release lists only serials that are manufactured (QA accepted through the AAN) and not yet despatched or invoiced.
None of that exists in the web ERP yet:

| Needed by Product Release | Old source | Web ERP today |
|---|---|---|
| Completed, accepted, returned and stores-received quantity per assembly order | `ISSOrder.compqty / accqty / retqty / storerecdqty`, written by the AAN | `str_issue_orders.comp_qty` only |
| Quantity through assembly per serial and its status (5 partly, 10 complete) | `WODetails.SpareIssQty`, `Sstatus`, written by the AAN | not kept |
| Despatched / invoiced quantity per serial | `WODetails.despatchqty`, `invoice`, `invoicedetails` (VB6 invoicing) | not kept |

## The old screens

| Old screen (menu) | Form | Decision |
|---|---|---|
| Assembly Inspection Request (Assembly) | `Airaanfrml` mode 1 | Step 1 |
| Assembly Acceptance Note (Quality): initial inspection, final inspection after TPI, certification pack | `Airaanfrml` mode 2 | Step 1 |
| Assembly Acceptance Note (Stores) | `Airaanfrml` mode 3 | Step 1 |
| Sub Assembly AAN (report) | `SubAssemblyAAN` | Step 1 |
| TPI Schedule (Plan) | `wonumfortpischedule`, `TPISchedule` | Step 1 (the final inspection follows it) |
| Assembly Return Note (Stores) | `AssReturnNoteView` | Already in the web ERP as the Stores Return Note; step 1 adds the check that a pending return blocks the AIR |
| Assembly WIP | `Assembly_WIP_Details` | Step 2 |
| Assembly Test Details, Assembly Job Card | `assemblytestdetails`, `Assemblyjobcard` | Step 2 |
| Packing Box Ready | `Packingboxready` | Step 2c (built) |
| Packing Details, Packing Slip | `packingdetails`, `Packslip` | With invoicing (later) |
| Valve Test Certificate, Valve Test Report, Assembly Running Card, Actuator list, OTD, MS-6B vs invoice date | `25. Productionnew` | Step 2 |
| Assembly Order - Sub Assembly | `Aorequest` | Step 2 (check use first) |
| Shipment Lot, Rescheduling MS-6C, Reports (MS-6C report, shipment schedule) | `10.Product Release` | Step 3 |
| E-Invoice Bridge, Pending E-Invoices report | `10.Product Release` | Waits for invoicing |
| Running card, job card, painting details, surface preparation, painter log, temperature log (VB6) | | Hidden in the old menu: not moved |

## Step 1: AIR and AAN (built 2026-12-27, old data import still to do)

From `Airaanfrml.frm`, `DBPATH.bas` (`Savewoissqty`, `Chkaomrissqty`) and the TPI schedule forms.

Built in `Modules/Assembly` (AanService, TpiService; screens /assembly/inspection-requests, /assembly/aan-quality,
/assembly/aan-stores, /assembly/tpi-schedule; table `asm_aans` with `asm_tpi_orders` / `asm_tpi_serials`; new columns
`str_issue_orders.acc_qty / ret_qty / store_recd_qty` and `mrp_serials.fg_qty / despatch_qty`; lookup list `aan_delay_reason`).

Still to do for step 1:

- **Import the old AANs** (`Aan`, `AanV1inspdetail`, `AANARCdetails`, `AANcertificationpack`, `Aantraceability`), the TPI schedule
  and `AANdelayreason`, and set the order and serial quantities from them. Needs the office network. Until then imported orders keep the
  old completed quantity but no AAN rows, so an AIR on a part-completed old order would recount from the new rows only.
- The serial's quantity through assembly is kept in the new `fg_qty`, not in `issued_qty`: the web MRP and Stores already use
  `issued_qty` for "kit fully issued", which the desktop also wrote into `SpareIssQty`.
- The delay reason is optional until the assembly test details (step 2) give the "assembly completed date" its 10-day rule reads.
- Stores receipt is entered once; the desktop's change of a received AAN (with its stock and invoice checks) is not moved.
- The AAN print (`prntaan`) is not built yet.

- **AIR** (Assembly): against an assembly order with quantity pending (issued - completed + returned - line rejected).
  Quantity up to the pending quantity; for a valve order the serial's total AIR quantity cannot pass its order quantity, and a
  single-quantity serial gets one AIR. Assembled by / tested by with dates, actuator serial number (must be new) and actuator test
  details for actuator orders, a delay reason when the order was completed more than 10 days ago, a warning when a spec amendment is
  pending. Sets the order's completed quantity.
- **AAN, Quality**: initial inspection (accepted + returned = AIR quantity, date not before the AIR), then final inspection after TPI
  (accepted + returned = initial accepted). Function checks (QC, sales, assembly, engineering), traceability, remarks,
  certification pack. Refused while the work order unit value is TBA or a spec amendment is pending. Sets the order's accepted and
  returned quantities; for a valve order the serial's assembly quantity becomes the accepted total, and its status 10 when complete,
  else 5. Returned quantity goes back for a new AIR.
- **AAN, Stores**: stores received quantity must equal the accepted quantity, date not before the inspection. Sub-assembly, spare and
  special purpose orders (types 3, 4, 6) add the part to stock through the stock ledger; valve orders become finished goods.
  Changing it is refused once the stock month is closed or an invoice is raised.
- **Numbers**: AAN + financial year + five digits, as the old `CreateNewaanno` (one sequence for AIR and AAN).
- **Rights**: assembly.air.*, quality.aan.*, stores.aan.* (with a spares-only AIR right, as the old right 21).

Open:

- **Cutover with VB6 invoicing.** The old invoice reads `ISSOrder.accqty`, `storerecdqty` and `WODetails.SpareIssQty`. If the AAN is
  used in the web ERP while invoices stay in VB6, those quantities must be written back to the old database (or invoicing moved).
  To decide before go-live of step 1.
- The old final-inspection lists branch on the date 15-Oct-2016 (TPI and non-TPI rules). Only the rule after that date is moved.

## Step 2: Assembly floor and production documents

Assembly WIP, assembly test details and job card, packing details / slip / box ready, valve test certificate and report, assembly
running card, actuator list, OTD and MS-6B vs invoice date. Each form is read before it is built; screens with no rows are dropped.

Read 2026-12-28. Already in the web ERP: Assembly Order, Return Note, Line Rejection. Split in three:

### 2a: Running card and Assembly WIP (built 2026-12-28, old data import still to do)

- **Assembly Running Card** (C# Production, the visible one; the VB6 `Assembyrunningcard` is hidden): one card per valve serial,
  numbered financial year + 5 digits (as `ARC_AssemblyRunningCardMaster`), made on the first save (the C# made it on picking the
  serial). Tabs: valve details (spec sheet, read only), material traceability, factory acceptance tests, positioner calibration,
  functional tests with the done-by sign-offs (kit released ... valve calibration), valve painting, actuator painting (certification,
  weather condition, coating report each). The ten `ARC_*` tables are kept as one JSON column, laid out in `config/running_card.php`;
  the valve calibration by / date is also a column, for the completed date.
- **Assembly WIP** (VB6 `Assembly_WIP_Details`, table `Assembly_Testdetails`): New / Modify / View per valve serial: assembly receipt,
  technician allocated, actuator painting and valve painting (each with not applicable), valve primer (lookup `valve_primer`, old
  `Valveprimemaster`), remarks. New lists serials not yet through assembly; Modify those not fully despatched. The desktop hid hydro,
  valve/actuator assembly, accessories, inspection and TPI status on New and Modify (the running card took them over): old values go in
  `old_stages` on import and are shown read only.
- **Assembly completed date**: the running card's valve calibration date, or the valve painting date when later; calibration alone when
  valve painting is not applicable. The AIR on a valve order now needs a delay reason when it is 10 or more days after that date.
- Not moved: the WIP check against Painting Details / Painter Log (hidden screens); the desktop's WO suffix filter (EX, DM, ...); the
  running card prints (ARC report, actuator / valve paint reports) come with 2b.
- To import: `ARC_*` (old and new numbering), `Assembly_Testdetails`, `Assembly_Testdetails_valveprime`, `Valveprimemaster`.

### 2b: Valve test certificate and reports (built 2026-12-28)

- **Valve Test Certificate** (/assembly/test-certificates, right `assembly.vtc`): the C# form is a copy of the running card form
  editing the same `ARC_*` tables, so the web certificate keeps only what it adds: the number `VTC/<WO>/001` (count on the work order
  + 1, as the C#; one per serial, needs the running card) and the additional inspection / testing checks (name plate, dimension,
  visual, weight, paint: reference document and result, `VTC_AdditionalTestingDoc`). Test values are changed on the running card.
- **Prints** (HTML, print to PDF): running card (every tab, names for the sign-offs) and valve test certificate (valve details,
  material traceability, FAT, positioner calibration, functional / stroke tests, additional checks). The Crystal layouts (`ARC.rpt`,
  `VTC.rpt`, `ACTPaint.rpt`, `ValvePaint.rpt`) are binary: the web layout is new; the paint reports are the painting tabs of the
  running card print.
- **Assembly Reports** (/assembly/reports, screen and CSV):
  - Assembly WIP (desktop `Assy_Wip_Rpt`): open valve serials (not status 3/4/10, not fully through assembly, released) with MS-4B in the
    period; the desktop's "Assembly status" ladder a. to j. mapped to the running card sign-offs, AIR and AAN; lead days from the
    assembly receipt grouped 1-10 / 11-30 / > 30.
  - Actuator list (C#): parts 1060/1062/1063 on the BOMs of serials not yet despatched, with the sub assembly order quantities.
  - Spare part numbers (C#): parts issued per serial plus the BOM cluster (X) lines, with the customer part code (part code kind C).
  - Sub assembly serial numbers (desktop `Actuatorserialnumrep`): AIRs of order types 3, 4, 6 with the valve order using the part.
- Valve-only screens use the serial's spare flag (`mrp_serials.spare`, desktop `Spareflag`), so imported serials without web work
  order lines are included.
- Dropped: `Valve_Test_Report` (empty form). Moved to step 3, as they read invoices: OTD, MS-6B vs invoice date, Packing list raised -
  invoice not raised. The desktop Assembly reports Assembly Order Status, Return Note Reasons and Return Note - Reissue were built
  in 2c.
- To import: `VTC_ValveTestCertificateMaster`, `VTC_AdditionalTestingDoc`.

### 2c: Packing box ready and the Assembly order reports (built)

Decision (28-12-2026): Packing Details and Packing Slip move later, together with invoicing. Packing Details is the invoice "other
details" form (`invotherdetails` aeflag 20) and writes `packingdetails`, which the invoice reads (invqty, packid); the Packing Slip
lists those rows. So they only make sense with the web invoice.

- **Packing Box Ready** (`asm_packing_box_ready`, right `assembly.packing-box`): New / Modify / View per WO; valves only (spare flag
  off). New refuses a serial already marked; Modify of an unticked box takes the mark off. Ready by (employee code) and date are
  required. The WIP details screen shows a "Packing box ready" badge.
- **Assembly Reports**, three more (with an option select):
  - Assembly order status (desktop `assyrep`): pending orders raised in the period, or orders completed in it, one row per AIR.
    Completed date: valve order, last AAN final inspection once accepted qty reaches order qty; sub / change assembly order, last
    stores receipt once stores received qty reaches order qty; miscellaneous order, the order date once fully issued (the web
    keeps no issue-completed date).
  - Return note reasons: all / stores received / not received.
  - Return note lines ("Return Note - Reissue - No"), by return date or stores received date; value = qty x the stores issue line
    unit value (not the WAC of the day).
- Differences: web return notes have a free-text reason, no list of stores reasons and no reissue flag, so the reissue column is
  not shown.
- To import: `Packingboxready`; RETMaster reasons and reissue flags when the return notes are imported.
- The VB6 Assembly Test Details (`Assemblyspecialtestdetails`) hangs off the hidden VB6 running card: check its rows before moving it.

## Step 3: Product Release

From `10.Product Release` (C#): `ShipmentLot.cs`, `ReschedulingMS6C.cs`, `Reports.cs` (checked 2026-12-28). Its menu: Shipment Lot,
Rescheduling MS-6C, Reports (MS-6C report, Shipment schedule, Pending E-Invoices), E-Invoice Bridge, Excise report (empty form).

What the web ERP already has: MS-4B / PPC lead days / MS-6B per serial (`ppc_schedule_dates`), MS-4C / MS-5C / shipment lot plan
(`manufacturing_schedule_lines`), MS-5C reschedules (`ppc_ms5c_reschedules`), hold and manufacture status, `fg_qty` (from the AAN)
and an empty `despatch_qty` on `mrp_serials`. Missing: the shipment lots (`SHI_ShipmentLot`), MS-6C reschedules
(`SHI_MS6CRescheduleDate`), the FG-to-ship days per order type (`SHI_FGtoShipDays`) and the despatched quantity.

### Built 2026-12-28 (3a and 3b)

`Modules/Release` (ReleaseService, ReleaseReportService; screens /release/shipment-lot, /release/ms6c, /release/ship-days,
/release/reports; tables `rel_shipment_lots`, `rel_ms6c_reschedules`, `rel_fg_ship_days`, `rel_despatches`, new column
`ppc_schedule_dates.shipment_days`; rights `release.view`, `release.shipment-lot`, `release.ms6c`, `release.masters`).
Old data: `scripts/export-old-release.ps1` (read-only) writes the CSVs, `php artisan release:import-old <folder>` loads them.
`scripts/nightly-mrp.bat` runs both before the MRP run when the Windows environment variables FCC_OLD_DB_SERVER and
FCC_OLD_DB_NAME are set (FCC_OLD_DB_USER / FCC_OLD_DB_PASSWORD for a SQL sign-in). Not yet run against the old database:
needs the office network.

Differences from the desktop, decided while building:
- Shipment Lot: tick serials, type the lot, Save (the Freeze step is gone). Spares are included, as in the desktop.
- FG-to-ship days are keyed on the WO type code at the end of the WO number (VD, VE, DE, ES ...); the imported old rows keep
  their EXP / DOM codes, so days have to be entered per web code.
- Rescheduling MS-6C lists every finished valve; the desktop also hid serials whose schedule already gave an MS-6C, which
  would leave the list empty under the web dates rule.
- Shipped quantity for the reports: EXP invoices count once the ARE number is given (on the shipment date), SUP never, other
  invoices on the invoice date, net of sales returns. `mrp_serials.despatch_qty` is copied from WODetails.despatchqty.
- Consolidated MS-6C weeks are labelled year + week (the desktop used the week number alone, mixing years).
- Shipment schedule: "l. Packing list" is not shown (packing details wait for invoicing); region, customer, terms, milestones,
  legalisation, SCOMET and PED come from the web work order and contract review, so imported orders without them show blanks.
- OTD gained On time / Days late against MS-6B. "MS-6B vs invoice date" was dropped: its desktop form is commented out.

### 3a: Shipment Lot, Rescheduling MS-6C, despatched quantity

- **Masters**: FG-to-ship days per order type (FG to pack days, pack to ship days); order type = export / domestic from the WO
  type (the old code used the WO prefix EXP / DOM, which no web WO has).
- **Despatched quantity**: until invoicing moves, a read-only import of the old `invoice` / `invoicedetails` less `salesretdetails`
  (EXP invoices count once the ARE number is given; FCC / FOC / TRD on the invoice date) into `mrp_serials.despatch_qty`, with the
  last shipment date. Added to the nightly task, so it needs the office network.
- **Shipment Lot** (`rel_shipment_lots`, right `release.shipment-lot`):
  - New: serials manufactured, released (hold R), not cancelled / closed, not fully despatched, with no lot. Tick serials,
    Freeze, type one lot number (> 0) for the frozen set, Save.
  - Modify: serials of a WO that already have a lot; change the lot number.
  - View (all WOs or one, "with lot only" tick): customer, description, partial shipment, final destination, site location,
    ship-to, SCOMET, MS-4C/4B, MS-5C, planned lot, lot, MS-6B, MS-6C, BOA-6C (FG-to-pack + pack-to-ship days), expected shipment
    date (latest MS-5C in the WO's lot + BOA-6C), last updated by / on. CSV export.
- **Rescheduling MS-6C** (`rel_ms6c_reschedules`, right `release.ms6c`): valves fully through assembly (fg_qty = qty), accepted,
  not despatched, not on hold / cancelled. New / Modify / View; a new date must be today or later; one serial typed in or many
  from an uploaded CSV (WO, serial, date), all or nothing. Same screen shape as the PPC MS-5C rescheduling. The old single save
  checked `WoNum = ''` and so always inserted: the web updates the existing row.
- Fix on the way: the old MS-5C column was MS-4C + (MS-4C - MS-5A). The web uses the PPC rule everywhere: MS-5C = rescheduled
  MS-5C, else MS-4C (or MS-4B) + PPC lead days; MS-6C = rescheduled MS-6C, else MS-5C + shipment days.

### 3b: Product Release reports

- **MS-6C report**: consolidated (valve quantity per MS-5C week x MS-6C week, quantity = qty less shipped before the 1st of this
  month) and detailed (per serial: MS-5C, MS-6C, week, issued, completed, shipped before / after the 1st). Valves only.
- **Shipment schedule** (MS-4C / 4B in a date range): WO, serial, V/S, items in WO, region, CR engineer, customer, destination,
  payment terms and milestones, price / delivery basis, SCOMET, legalisation, PED, MS-4B, MS-4C matched / MS-4C, issued status,
  hold, MS-5C, MS-6C, value (INR and crores), FG date, invoice date, kit receipt, the a.-m. assembly status, TPI date, MS-6B,
  ex-works date, tag, description, size, rating, series. Most of it comes from Sales / CR / Assembly already in the web.
- Moved here from 2b (they read invoices, so they use the imported invoice dates): OTD, MS-6B vs invoice date, "Packing list
  raised - invoice not raised" waits for web packing details.
- **Not moved now**: Pending E-Invoices and E-Invoice Bridge (wait for invoicing); Excise report (empty form).
- To import: `SHI_ShipmentLot`, `SHI_MS6CRescheduleDate`, `SHI_FGtoShipDays`, the PPC `ShipmentMS6` days (not yet in
  `ppc_schedule_dates`).
