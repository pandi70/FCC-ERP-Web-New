# Plan: Quality, Stores, PPC and Product Release to Laravel

Prepared 2026-11-06 from the old code (`07.Quality`, `08.Stores`, `09.PPC`, `10.Product Release`, about 80,000 lines)
and the old databases (`FCC_Unittest`, `SVMASTER`, read-only).

## 1. What the old system holds

| Module | Live forms | Data in use | Main finding |
|---|---|---|---|
| Stores | 22 | 228 GRNs, 518 GRN lines, 8,418 stock rows (404 with stock), 8,412 rates, 31 issues, 10 subcontract DCs, 22 other DCs | The heart of the four modules. `UIL/Old`, `UIL/New`, `testing` are dead copies. |
| Quality | 9 | 2,794 QA rows, 44 QC status rows, 333 GRN register rows | Goods Acceptance Note (GAN) is the only busy form. MT/PT registers are hidden and have 0 rows. |
| PPC | 19 | 12 master lists filled (66 activities, 111 colours, 86 resource sub-groups); every transaction table has 0 rows | Masters are ready, transactions were never used. |
| Product Release | 4 | 1 IRN row; shipment lot and MS-6C have 0 rows | Small module. Reads invoice data that belongs to another module. |

## 2. How the pieces connect

```
Purchase PO --> GRN (Stores) --> GAN (Quality) --> stock on hand
                                     |--> reject/rework back to PO balance, Rework DC, NRDC, scrap
BOM Assembly save --> Issue order --> Issue slip (Stores) --> stock out --> Assembly --> AAN --> FG
Subcontract PO --> Subcontract DC (out) --> GRN (back) --> DC reconciliation
Work order serials --> PPC (AO, paint, validation, MS-5C) --> Release (lot, MS-6C) --> Invoice --> E-Invoice
Month end: stock closing --> non moving --> value closing
```

## 3. Structure in Laravel

Four new modules, built the same way as Sales, Planning, BOM and Purchase, each with its own menu, rights and tests:
`Modules/Stores`, `Modules/Quality`, `Modules/Ppc`, `Modules/Release`.

Tables, by prefix:

| Prefix | Tables | Old tables |
|---|---|---|
| `str_` | `str_stock`, `str_stock_movements`, `str_settings`, `str_grns`, `str_grn_lines`, `str_issue_orders`, `str_issue_order_lines`, `str_issues`, `str_issue_lines`, `str_dcs`, `str_dc_lines`, `str_dc_returns`, `str_dc_return_lines`, `str_part_changes`, `str_stock_adjustments`, `str_end_bits`, `str_month_closings` | StockMaster, ratemaster, Preferences, GRNMaster, GRNPartDetails, ISSOrder, ISSOrderPartDetails, IssIssMaster, ISSIssDetails, DCMaster, M_DCMaster, RWDcMaster, Manualdcmaster, RetDc, ChangePartNum, StockAccuracy, STR_EndBits, Monthlystock |
| `qc_` | `qc_inspections`, `qc_status_entries`, `qc_status_options`, `qc_delay_reasons`, `qc_register_entries`, `qc_cocs`, `qc_coc_lines` | grnqadetails, GRNQCstatus, QCstatusoption, GRNQCDelayreason, GRNRegister, COCMaster, COCdetails |
| `ppc_` | masters (one table each), `ppc_assembly_orders`, `ppc_assembly_order_lines`, `ppc_paint_index`, `ppc_validation_plans`, `ppc_resources`, `ppc_reschedules` | PPC_* , PlnValidation |
| `rel_` | `rel_shipment_lots`, `rel_reschedules`, `rel_invoice_irns` | SHI_*, Invoice_IRN |

### One change from the old design: a real stock ledger

The old system keeps only running totals in `StockMaster` and rebuilds history at month end from 15 document types.
The new system posts **every** stock change through one service into `str_stock_movements` (date, part, in, out,
balance, document). `str_stock` stays as the fast current balance. Benefits: Product Ledger is a simple query, each
balance can be proved, and month-end closing no longer has to recompute. Old balances come in as one opening
movement per part at cut-over; old documents stay viewable on their own screens.

## 4. Form by form

Decision key: **Build** now, **Blocked** waits for a module not moved yet, **Drop** not carried over (reason given).

### Stores

| Old form | Decision | Notes |
|---|---|---|
| Goods Receipt Note | Build | PO pending lines, invoice, gate entry, casting/batch number, all old checks |
| View Stock | Build | Balance per part, with ledger |
| Product Ledger, Stock Reports, Stores Reports | Build | From the movements ledger |
| Issue Slip (Assembly Issue) | Build | Issue against imported issue orders; new orders wait for Assembly BOM |
| Delivery Challan (returnable, non-returnable, rework, subcontract, manual, e-way bill) | Build | One DC table with a type |
| DC Reconciliation (absorption, return) | Build | |
| Return Note | Build | |
| Inventory Accuracy | Build | Stock add/remove with reason |
| Change Part Number + Implementation | Build | Request, then implement |
| End Bits + Approval | Build | |
| Store Stock Closing, Non Moving, Value Closing | Build | Closing date rule used by all stock documents |
| Internal Unit Stock Transfer | Built | The old menu item was switched off and left no table or rules, so this is a new design |
| Assembly Acceptance Note, Dis Assembly | Blocked | Needs the Assembly module |
| Virtual Stock | Later | MRP is done; screen not moved yet |
| Shop Receipt Note | Blocked | Hidden; needs shop orders |
| Scrap, Cycle Count, Part Locations, Cost Updation, Material Substitution | Drop | Hidden in the old menu, 0 rows |
| Menu Rights | Drop | Replaced by Roles & Rights |

### Quality

| Old form | Decision | Notes |
|---|---|---|
| Goods Acceptance Note | Build | Accept, quarantine, rework, reject, scrap, NRDC; QC status per quantity; updates stock and PO balance |
| Quality Reports | Build | |
| Certificate of Conformity | Build | Hidden menu parent but live |
| GRN Status to Supplier | Build | Report |
| MT/PT Registers, MT/PT Masters, Batch Details, WO Procedure | Later | Hidden and 0 rows; confirm with Quality if still wanted |
| Menu Rights | Drop | Replaced by Roles & Rights |

### PPC

| Old form | Decision | Notes |
|---|---|---|
| 12 masters + List of Master Tables | Build | One generic masters screen, with old data |
| Assembly Order (Production Orders) | Build | Activities and lead days from masters |
| Paint Index | Build | |
| Design Validation Plan | Build | |
| Manufacturing Resource Plan | Build | |
| Rescheduling MS-5C | Build | Reads the Manufacturing Schedule |
| Reports (MS-5C, capability, seat leak, name plate) | Build | Seat leak / name plate blocked until assembly tests |
| Menu Rights | Drop | Replaced by Roles & Rights |

### Product Release

| Old form | Decision | Notes |
|---|---|---|
| Shipment Lot | Build | |
| Rescheduling MS-6C | Build | |
| E-Invoice Bridge | Blocked | JSON needs invoices, which live in another module; IRN entry can be built with it |
| Reports | Build | Those not needing invoices |
| Menu Rights | Drop | Replaced by Roles & Rights |

## 5. Build order

Status: steps 1 to 4 are done, including MRP, Assembly BOM and Machine Shop. Step 5 is still to do.

### Assembly BOM (added after step 1, `Modules/Bom`)

New serials now reach MRP from the web ERP: new BOM (typed or copied), check, release, Planning release for indent, amend as -NN.
Not moved: the spec-driven BOM Automation forms per valve series, BOM print, BOM spares, the hold and cancel flows.

### MRP (added to step 1, `Modules/Mrp`, desktop `05.MRP`)

Each run reads live serials and approved resource requirements, covers each need from stock, then goods under inspection,
then open POs, explodes made parts into their trees, and writes shortages and indents. Indents are recalculated each run
instead of being adjusted day by day. Serials, assembly BOMs and issue orders are imported read-only: new ones cannot be
made in the web ERP until the Assembly BOM is moved, so `php artisan mrp:import-old` must be rerun to refresh them.

Compared with the old run on the same data: the same 43 serials; 346 of 374 parts have the same to-order total for work orders;
381 parts have the same indent.

Known differences:
- The old report repeats resource requirement rows (x4, x16, x25, x169). The new run counts each once.
- Cover from Shop Receipt Notes and shop orders is missing until Machine Shop moves; DCs, line rejections and assembly orders until step 2 or later.
- 91 parts are indented only by the new run (58 of them are also short in the old shortage report; the other 33 are not explained yet).

1. **Stores core + Quality GAN**: stock ledger, closing date, GRN, GAN, stock view, ledger. Fills PO received quantities, so Purchase GRN reports become possible.
2. **Stores outward**: issue slip, delivery challans, DC reconciliation, return note, adjustments, part change, end bits.
3. **Month end and reports** for Stores and Quality; COC.
4. **PPC**: masters, then Assembly Order, Paint Index, Validation, Resources, MS-5C.
5. **Product Release**: lot, MS-6C, reports.

Each step: migrate, import old data read-only, tests, check on real data.

## 6. Modules still needed for the blocked items

| Blocked item | Needs |
|---|---|
| New issue orders, AAN, Dis Assembly | Assembly BOM (rest of `03. Bill Of Materials`) and Assembly |
| Virtual Stock | Old screen not moved; MRP itself is done |
| Shop Receipt Note | Shop orders (`11.MachineShop`) |
| E-Invoice Bridge, invoice reports | Invoice and packing |

## Step 2: Stores outward (done)

Built: issue orders and issue slips, return notes, all five DC types with DC reconciliation and print, inventory accuracy, change part number, end bits, and an importer for the old documents (`stores:import-old-outward`). The importer moves no stock, because the imported balances already include those documents.

Rules found in the old code and how they were built:

- **Assembly orders (SysGen=1)** are written by the VB6 form `issueReqSlipnew.frm` (Issue Requisition Slip), opened from `frmIssueSlipView.frm`. They are raised by hand, not at BOM release: 19 of 109 live BOMs have one. The new Assembly Order screen lists the same BOMs as the old one (19 on the test data). Generated lines match 18 of 19 old orders exactly; on the last one 13 lines had been removed by hand, which the form allows.
- **Reversal.** An order with nothing left issued can be reversed (old ISSOrderCompleted=5), which frees the BOM for a new order. This is how an amended BOM gets its new order.
- **MRP and returnable DCs.** Goods on returnable DCs dated in the last year count as on order (`Main.cs`, `lastyearcurdate`). Older ones do not.
- **MRP and line rejections.** Rejected quantity not yet scrapped, sent non-returnable or used as is counts as on order, for line rejections of the last year.
- **MRP subtracts partial issues.** What was already issued to a serial is no longer demanded. The old MRP counts it twice, because it leaves stock and stays in demand. This one is a deliberate difference.
- **Line rejection (LR).** Stock source: stock falls when raised. Assembly source: the order line reopens for a replacement. Quality then splits the quantity into rework, scrap, NRDC, returnable DC and use as is. Only use as is returns to stock at that point.
- **Non-returnable DCs** need a debit note number and a value above zero. Those against a line rejection, or sent to someone other than the GRN supplier, are numbered FCC_DNL.
- **Old DC returns.** The old `retqty` column was never kept up on returnable DCs, so the importer takes returned quantity from the return details.

Nightly MRP: `scripts/nightly-mrp.bat` runs it and starts MySQL if needed. Run `scripts/install-nightly-task.ps1` once to schedule it for 02:00.

## Machine Shop and the step 2 follow-ups (done)

`11.MachineShop` itself holds only the WPS masters. The shop order flow lives in VB6 (`98.ERP23JAN2023`): `Shoporder.frm`, `Daily_Production_log_sheet.frm`, `SRNProduction.frm`, `SRNQuality.frm`. Both are in `Modules/MachineShop`.

- **Shop order:** Planning raises, Production accepts, Engineering advises when asked, Stores issues raw material (stock falls), Production sets the route. Cancelling after issue goes through Stores, which takes the material back.
- **Daily Production Log** updates the shop order as soon as it is saved. The old screen had a separate "Update Shop Order" button.
- **SRN:** Production raises against a shop order or a line rejection, Quality splits the quantity, Stores receives (stock rises, line rejection rework is marked done). Quality's returns can be raised again against the returned SRN.
- **MRP** now counts open shop orders, SRNs not yet received and DC returns waiting for QA, as the old MRP does.
- **Kit request.** Valve assembly orders cannot be issued until Planning requests the kit (`stores.kit`). Spares and manual orders do not need it.
- **DC Return QA.** Goods back on returnable DCs enter stock only when Quality accepts them.
- **FG to Components.** Serial assemblies only. Stock rises when Stores receives. It blocks a new assembly order once the whole serial quantity is converted.
- **Spec Amendment Hold.** A small register, not the full Spec Amendment module: an open entry blocks the assembly order until the amended BOM is released for indent.

## Sub-contract Order Placement (done)

From `POMasterSub.frm`, `DCForm.frm`, `Returndcnote.frm` and `GRNDetails.cs`. The screen is under Purchase.

- A shop order request becomes a PO with `shop_order_no`. It carries only the order's part, for no more than was requested and not yet ordered.
- **Input materials** (old POSubDCPartDetails) are in `pur_order_sub_materials`, keyed on the base PO because an amendment creates a new PO row.
- **Shop order POs move no stock.** The DC raises the shop order's sent quantity and is limited by what the shop has ready. A return goes back to the shop. The GAN updates the shop order. The goods reach stock through the SRN.
- **Plain sub-contract POs** still move stock at the DC and the return.
- One change from the old code: the GAN updates the shop order for any step, so work can continue after a middle step. The old update only ran when the sub-contract ended at the last step.
- MRP leaves shop order POs' GRNs and DCs out of cover, because the shop order already counts.

Not built yet:

- **Sub-contract extras:** direct sub-contract, MSR-based material, the cutting order material map, and hand-editing input materials on a PO. Plain sub-contract POs take their materials from the BOM tree, or the part itself.
- **FG to Components for sub-assembly orders** (old SysGen 2; only 2 such orders exist).
- **Daily log for line rejection and GRN quarantine work:** shop orders only. Rework from a line rejection still comes back through its SRN.
- **Stellite parts on the log, operator leave check, the indent quantity warning on a new shop order.**
- **Shop CAN and CRN documents, MSR, SRN QC status details, Machine Hour Ledger:** the old tables are empty or unused on the test data.
- **`PlnBOMList` change requests** do not feed the Spec Amendment Hold.
- **Tax invoice for unit transfers**, which waits for Invoicing.

## Step 3: Month end, reports and COC (done)

From `StoremonthendStockclosing.cs`, `Nonmoving.cs`, `Monthlyvalueclosing.cs`, `StoresReports.cs`, `Stockreports.cs`, `QualityReports.cs`, `StatusofGRNtoSuppliers.cs`, `COC.cs`, and VB6 `CloseStock.frm`.

- **Store Stock Closing** refuses while goods on returnable, rework or sub-contract DCs are out past 180 days at the month end, or while the ledger does not prove a balance. It then keeps each part's opening, receipts, issues and closing in `str_month_stock`, and the WIP and quarantine registers in `str_month_registers`.
- The 180 day date follows VB6 (end of the month being closed). The C# copy measures two months earlier, which looks like a slip.
- **Non moving** runs inside the closing: stock with no movement in the month, already non moving, or with no receipt or issue for 18 months. History before the opening balance comes from `stores:import-old-last-moved`.
- **Monthly Value Closing** sets the weighted average cost: (opening x last rate + value received) / (opening + quantity received). A part with no rate takes its last PO price. Sub-contract GRNs add the material sent. Receipts with no value must get one first.
- The C# value closing form closes itself unless the server date is April 2020, so that copy never runs.
- **Reports:** 16 Stores reports and 4 Quality reports. The supplier rating adds 5 to every supplier, as the desktop does, because its NCR and deviation check always finds a row without one.
- **COC:** parts from a serial's general or detailed BOM, with heat numbers, numbered per work order. The old save could not run (its number SQL has a stray `END`), which explains 0 rows. The Crystal print layout cannot be read, so the wording needs Quality's check.

Not built:

- **Value closing:** machine shop cost (salary and machine hour), assembly cost (AAN), freight and other landed cost on the GRN, last bill pass value, special purpose PO values. GRN bill pass is shown as a count and does not block, because bill pass is not moved.
- **Stock closing:** finish goods register (needs despatch), currency ledger, MPP plan freeze, order backlog ledger.
- **Reports:** Shelf Life, Store Receipt, Bills Accounted. Supplier detail covers GRNs only: SRN, line rejection and production rework sections are not in it.
- **GRN status to suppliers:** report only. The old mail code was already switched off.

## Step 4: PPC (done)

From `09.PPC`: `AssemblyOrder.cs`, `Paintindex.cs`, `ValidationPlan.cs`, `Manufacturingcapablityplan.cs`, `Rescheduling.cs`, `Reports.cs`, `PaintInstDetails.cs` and the masters. The module is `Modules/Ppc`. All old PPC transaction tables are empty, so only masters and reference data are imported (`ppc:import-old`).

- **Production Orders:** pick the serials of a work order, validate them, adjust the steps, and raise one order per serial. Number: AO, financial year, unit, five digits.
- **Reference data:** valve size from `ppc_serial_specs` or the web work order, the actuator list from `ppc_actuator_parts`, old schedule dates from `ppc_schedule_dates`.
- **Paint Index and Rescheduling** can be typed in or uploaded from Excel. An upload is all or nothing.
- **Masters:** the Purchase masters screen now serves both modules.

Changes from the old code, each because the old rule could not work:

- **One order per AO type:** the old list hides a serial after any order, though its save checks by type and the print shows a flow through all six types.
- **Special actuator:** the old check needs BOM lines with key 00 or XX, and there are none, so AO types 1 to 3 could never be raised. A part on the actuator list is now standard. Anything else is special: one serial, with its size chosen.
- **Lead days:** the first step list always used the 6 to 14 inch column. It now follows the valve size.
- **16 inch valves:** the old check refused exactly 16 inch. Allowed now.
- **14 to 16 inch standard time:** the old print used the 10 to 12 column. It now uses 14 to 16.
- **Reschedule list:** the old filter wants WOs starting EXP or DOM, and none do. The filter is dropped, so 92 serials are listed.
- **Validation requests:** these come from Planning Output, which is not moved, so tests are added on the Validation Plan screen.

Not built:

- **AAN figures:** the FG columns of the MS-5C report and the AAN check on order eligibility, until Assembly moves.
- **AO status:** nothing in the old code changes it, so orders stay Raised until Assembly moves.
- **Accessories standard time:** the column is chosen by hand. The old print works it out from tube size.
- **Test flange and fastener resources:** the old tabs were never finished. **Seat Leak and Name Plate reports:** the old screens have no query.
- **Paint instruments:** equipment is typed in, because the instrument master is empty.

