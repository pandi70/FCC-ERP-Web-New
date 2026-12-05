# Plan: Bill of Materials (rest of `03. Bill Of Materials`)

Prepared 2026-12-05 from the old code (`03. Bill Of Materials`, about 152,000 lines and 60 menu items) and the old databases (read-only).

## What is already in the web ERP

Part code, material code, batch code and part number masters, trees, clusters, approvals, reference lists, documents,
the Assembly BOM (new or copied, check, release, Planning release for indent, Type A amendment) and Spec Amendment Hold.

## What the old data says

| Area | Old rows | Decision |
|---|---|---|
| BOMs, lines, clusters | 157 BOMs, 2,833 lines, 1,083 cluster items | Already moved |
| Amendments, holds, checks | 69, 2, 72 | Step 1 |
| Spare BOMs | 65 of the 157 BOMs | Step 1 |
| Section progress ticks | 77 BOMs | Step 1 |
| ECO / ECR / deviation (DAR) | 1,103 requests, 1,028 documents, 2,072 part lines, 4 DARs | Step 2 |
| Standardization tables, trim material designation, cost book | about 150 tables; 148 trim designations; 15 cost rows | Step 3 |
| BOM automation per valve series (Globe, Butterfly, 4000, 5200, accessories) | driven by the standard tables | Step 4 |
| Remarks, spec receipt date, GAD status, critical / non-stock items | 0 rows each | Remarks in step 1; the rest later if wanted |
| Task management, timesheet, NPD plan, engineering input review | little or no data | Out of scope (as agreed) |
| Menu rights, login | | Replaced by Roles & Rights |

## Step 1: BOM lifecycle (done)

From `BOMAmendHoldOptions.cs`, `BOMAmendandHold.cs`, `BOMSparesD.cs`, `BOMRemarks.cs`, `BOMPrint.cs`, `BOMViewD.cs` and `BOMreportslist.cs`.

- **Amendment** names its type and one of the 6 old categories. Type A keeps the old BOM live until the new one is released.
  Type B stops MRP for the old BOM at once (process status 7, as MRP reads it).
- **Hold** (manufacturing process) is refused once an Assembly Order is raised. It sets the serial's status to 3, so Stores refuses an
  Assembly Order, and MRP carries on as in the old system. A held BOM goes on only through a Type B amendment: a live one gets a new
  revision, one not yet live reopens as a draft under the same number. The serial gets its status back.
- **Spare BOM**: the spare part itself with its tree or cluster, released at once without checking. Trading items and SD, SW, WE and WD
  orders are left out as in the old screen, so none of the 9 waiting spare serials qualify on the current data.
- **Progress ticks** per section, **remarks**, a **history** of each step, **print**, and five **BOM reports**.
- `bom:import-old-history` loads the old check, amendment and hold records, progress ticks, remarks and categories.

Not built: the "Applicable Group Selection" boxes on the old amend screen (hidden in the old screen), spec receipt date and GAD
status (no data), critical item / non-stock / sub-assembly order marking (no data), BOM cost print.

## Step 2: Engineering changes (done)

Built in `Modules/Bom` (EcoService, DarService, screens at /bom/ecos and /bom/dars, rights bom.eco.* and bom.dar.*):

- ECR: request against a released document (issue > 0, or issue 0 released), part reference needed for part drawings and PTS,
  one open request per document issue. Accept needs interchangeability confirmed; reject needs a reason.
- ECO: change text, category, customer approval, impact on supplied parts, the codes the document governs with shipped-recall flags,
  issue for approval, return for correction, approve (approver must not be the preparer), short close, verification.
  Approval moves the document to the next issue (old issue kept in revisions) and the part / material / batch codes with it.
- Change management: live quantities under order, under inspection, in stock and in WIP for every part number on the changed codes,
  an action for each (rework, scrap, use as is, cancel order for open orders only), issued and approved by a second person.
- DAR (from the old VB6 screen): raised against a PO line (and GRN if given), two approval levels with remarks up to 75 characters.
- Imported: `php artisan bom:import-old-eco {folder}` (1,103 requests, 1,028 ECOs, 2,072 codes, 2 disposition rows, 4 DARs).
- Sample data: `php artisan db:seed --class=DemoBomSeeder`, removed with `php artisan bom:demo-clear` (development PCs only).

Not built: ECO types B (GAD, "under development" in the old system) and C (tree and cluster, no old rows); FG quantities in change
management (finished goods are not tracked by part number yet). Old ECOs did not store the new issue number.

## Step 3: Standard tables (done)

Built in `Modules/Bom` (StandardTableService, TrimDesignationService, CostBookService; rights bom.std.view/edit and bom.cost.view/edit):

- Standard tables (/bom/standard-tables): the 47 A-code tables of the old screen (Series 10, 12-24", 20/21, 31), defined in
  `config/std_tables.php` with their parameters and parts. Filter by parameter, status, category and code; add and edit rows.
  A non-standard category needs remarks; part codes must exist in the masters unless the row is temporary; an active duplicate
  (same parameters, category and temp flag) is refused. Codes not found in any master are shown with a red badge.
- Trim material designation (/bom/trim-designations): designation built as TD + series + running number + suffix (old rule,
  series 21 prints TD30). Plug material comes from grades with code M03-. Globe series (10, 11) need the GA number.
  Old series 10 designations with the earlier "T..." pattern are kept as imported unless series, number or suffix change.
- Cost book (/bom/cost-book): cost per size, class, seat bore, trim type, balancing and body style for WCB, CF8M, LCB, A4, A6.
- Imported: `php artisan bom:import-old-standards {folder}` (4,171 rows, 148 trims, 15 costs; safe to rerun).

Not built: the older series tables (2B/2F/2H ...), left for step 4 automation. About half the old part codes in the
standard tables are not in any master; they were imported as they are and are flagged.

## Step 4: BOM automation

Step 1 batch code selection, step 2 standard BOM single and multiple for each valve series, step 3 special requirements.
