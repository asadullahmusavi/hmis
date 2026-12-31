# HMIS document and printing center

## Install/update
Back up the existing database and original APP_KEY. From the repository run
scripts/upgrade-printing.php with PHP and --apply, or use the Windows update
helper with -ApplyPrinting. Migration 005_print_settings adds one settings
table and a migration marker; it never deletes or rewrites hospital records.
Before migration, default document previews and audit logging remain available.

## Configure
Open /printing/settings as an administrator. Enter the verified organization
identity, local-language name, license/registration number (if applicable),
address, phone, email and footer. Upload PNG/JPEG logo (512 KB, maximum 1800
pixels per side), choose its position and width. No remote images, SVG or raw
HTML/CSS are accepted. Each of 15 document types has an independent default
paper size, font, text size (9–14 pt), margin, portrait/landscape, tone and
optional blank signature lines. A3/A4/A5, Letter, Legal, 58/80 mm receipt rolls
and custom dimensions (70–420 × 90–600 mm) are supported; roll page length is
200 mm. Printer settings may override page settings. RTL adjusts reading
direction but does not translate stored text or fixed English labels. Use the
actual installed system fonts and choose monochrome for most official papers.
Administrative changes require current password verification and reject stale
revisions.

## Print
Open /printing for 15 fictional sample previews and links to authorized record
modules. Record pages expose Print / PDF; hospital reports and accounting
papers have their own print preview links. The original server validations,
release/approval statuses and exact stored values remain authoritative.
Unreleased diagnostic findings are deliberately omitted. Void and draft
documents retain their source status. Prescriptions reproduce stored
instructions, never generate treatment or authorization. Financial reports use
existing report calculations, and paginated reports identify the displayed
page, not a full-report claim. A preview may override paper settings without
modifying saved defaults.

The dedicated print button records an authenticated request through a
session-bound token and CSRF check, then opens the browser print dialog. Choose
Save as PDF or a configured printer; HMIS does not retain exported files or
certify physical output. Browser-native Ctrl+P, dialog cancellation and completed
printing/PDF saving cannot be reliably detected. Turn off browser-generated
headers/footers if unwanted. Receipt thermal drivers and custom page breaks
need physical verification.

## Audit and privacy
/printing/audit supports date, document, actor and action filters, a printable
page report and formula-safe CSV for authorized exporters. Finance auditors
are limited to accounting print events. Previews, print requests and
settings changes go to existing audit_logs; no PDF bytes, patient names,
diagnostic text or medication instructions are logged. Direct preview
permissions follow the source module; the request rechecks granted permissions
and source record versions where available. Printing uses current data, not an
immutable signed snapshot or statutory certification. Previously generated
PDFs are not automatically updated. Keep downloaded clinical documents secure.

All sample documents are prominently marked as samples. Only the actual
hospital's verified identity should be entered in the letterhead; no fake
official seal or signature is generated. This remains an evaluation release.

## Billing and thermal printing update

Both invoices and payment receipts support A4, A5, 80 mm and 58 mm presets.
Use Printing center's fictional samples to verify your actual printer before
opening source records. Thermal layouts are portrait and monochrome, with
5 mm margins and a small logo. Narrow invoices show each service as a stacked
item with its exact quantity, unit price and line total, rather than shrinking
four columns. Receipts show the amount actually received, not a new payment.
All source totals, timestamps, status, confidentiality notes and audit controls
remain in place. Save and print opens a source preview after the existing
idempotent save, never a second payment. Printer driver settings may override
200 mm page length; test physical output, margins and paper cutting locally.
No silent printing, raw hardware communication or automatic PDF retention.
