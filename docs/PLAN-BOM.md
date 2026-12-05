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

## Step 2: Engineering changes

ECR, ECO creation, change management, status updation, DAR / deviation authorisation, tree and cluster change update. Import the old
ECO data.

## Step 3: Standard tables

One screen over the standardization tables, trim material designation and the cost book, with the old data imported.

## Step 4: BOM automation

Step 1 batch code selection, step 2 standard BOM single and multiple for each valve series, step 3 special requirements.
