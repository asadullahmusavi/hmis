# Finance interaction upgrade

The finance workspace now groups navigation into overview, transactions,
controls, planning/setup and reports. Each link remains a native server route.
The overview distinguishes period performance from balances as of the end date.
All cards link to existing working papers. Date presets follow the Kabul server
calendar. The signed six-month graph uses only posted ledger data; an exact
monthly table retains cash movement, amounts, and posting counts. A zero-posting
interval is shown as an empty state rather than a fabricated graph.

The searchable report library preserves the selected dates. Date presets do
not override as-of reports or accounting-period-based budget reports. Report
section links support long working papers. Export and print permissions remain
unchanged.

Journal and supplier forms start with the minimum useful number of lines.
Per-line journal feedback and signed bank-side reconciliation previews are
client-side assistance, not authorization or proof of valid accounting.
Server validation, independent approval, closing controls, source coverage,
currency precision, ledger data and existing schema are unchanged.

The existing palette, HCI scripts, intake workflows and native forms are
retained. The signed SVG chart has a text description and exact data table;
no external chart library or network calls are added. All new visual rules
are scoped to accounting and preserve the separate report print layout.
