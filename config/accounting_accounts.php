<?php
declare(strict_types=1);

// Starter chart only. Review with the hospital's accountant before use.
// Classifications are stable; do not repurpose a posted account code.
return [
    // asset current
    '1000' => ['name'=>'Cash on hand','section'=>'asset_current','is_cash'=>1],
    '1010' => ['name'=>'Bank operating account','section'=>'asset_current','is_cash'=>1],
    '1020' => ['name'=>'Mobile money clearing','section'=>'asset_current','is_cash'=>1],
    '1030' => ['name'=>'Petty cash','section'=>'asset_current','is_cash'=>1],
    '1100' => ['name'=>'Patient receivables control','section'=>'asset_current','is_cash'=>0],
    '1110' => ['name'=>'Insurer and corporate receivables','section'=>'asset_current','is_cash'=>0],
    '1120' => ['name'=>'Allowance for credit losses','section'=>'asset_current','is_cash'=>0],
    '1130' => ['name'=>'Other receivables','section'=>'asset_current','is_cash'=>0],
    '1200' => ['name'=>'Medicine inventory','section'=>'asset_current','is_cash'=>0],
    '1210' => ['name'=>'Clinical supplies inventory','section'=>'asset_current','is_cash'=>0],
    '1220' => ['name'=>'Inventory valuation allowance','section'=>'asset_current','is_cash'=>0],
    '1300' => ['name'=>'Prepaid expenses','section'=>'asset_current','is_cash'=>0],
    '1310' => ['name'=>'Supplier advances','section'=>'asset_current','is_cash'=>0],
    '1400' => ['name'=>'Recoverable taxes','section'=>'asset_current','is_cash'=>0],

    // asset noncurrent
    '1500' => ['name'=>'Land','section'=>'asset_noncurrent','is_cash'=>0],
    '1510' => ['name'=>'Buildings','section'=>'asset_noncurrent','is_cash'=>0],
    '1520' => ['name'=>'Medical equipment','section'=>'asset_noncurrent','is_cash'=>0],
    '1530' => ['name'=>'Furniture and office equipment','section'=>'asset_noncurrent','is_cash'=>0],
    '1540' => ['name'=>'Vehicles','section'=>'asset_noncurrent','is_cash'=>0],
    '1550' => ['name'=>'Information technology equipment','section'=>'asset_noncurrent','is_cash'=>0],
    '1560' => ['name'=>'Construction in progress','section'=>'asset_noncurrent','is_cash'=>0],
    '1590' => ['name'=>'Accumulated depreciation','section'=>'asset_noncurrent','is_cash'=>0],
    '1600' => ['name'=>'Intangible assets','section'=>'asset_noncurrent','is_cash'=>0],
    '1690' => ['name'=>'Accumulated amortisation','section'=>'asset_noncurrent','is_cash'=>0],
    '1700' => ['name'=>'Long-term investments','section'=>'asset_noncurrent','is_cash'=>0],

    // liability current
    '2000' => ['name'=>'Supplier payables','section'=>'liability_current','is_cash'=>0],
    '2010' => ['name'=>'Accrued operating expenses','section'=>'liability_current','is_cash'=>0],
    '2020' => ['name'=>'Payroll payable','section'=>'liability_current','is_cash'=>0],
    '2030' => ['name'=>'Withholding and other taxes payable','section'=>'liability_current','is_cash'=>0],
    '2040' => ['name'=>'Income tax payable','section'=>'liability_current','is_cash'=>0],
    '2050' => ['name'=>'Current borrowings','section'=>'liability_current','is_cash'=>0],
    '2060' => ['name'=>'Current lease liabilities','section'=>'liability_current','is_cash'=>0],
    '2100' => ['name'=>'Patient advances','section'=>'liability_current','is_cash'=>0],
    '2200' => ['name'=>'Deferred service revenue','section'=>'liability_current','is_cash'=>0],
    '2210' => ['name'=>'Refund obligations','section'=>'liability_current','is_cash'=>0],

    // liability noncurrent
    '2500' => ['name'=>'Long-term borrowings','section'=>'liability_noncurrent','is_cash'=>0],
    '2510' => ['name'=>'Non-current lease liabilities','section'=>'liability_noncurrent','is_cash'=>0],
    '2520' => ['name'=>'Long-term provisions','section'=>'liability_noncurrent','is_cash'=>0],

    // equity
    '3000' => ['name'=>'Contributed capital / funds','section'=>'equity','is_cash'=>0],
    '3100' => ['name'=>'Accumulated surplus / retained earnings','section'=>'equity','is_cash'=>0],
    '3200' => ['name'=>'Other reserves','section'=>'equity','is_cash'=>0],
    '3300' => ['name'=>'Owner distributions','section'=>'equity','is_cash'=>0],

    // operating income
    '4000' => ['name'=>'Hospital service revenue','section'=>'operating_income','is_cash'=>0],
    '4010' => ['name'=>'Outpatient service revenue','section'=>'operating_income','is_cash'=>0],
    '4020' => ['name'=>'Inpatient service revenue','section'=>'operating_income','is_cash'=>0],
    '4030' => ['name'=>'Laboratory revenue','section'=>'operating_income','is_cash'=>0],
    '4040' => ['name'=>'Radiology revenue','section'=>'operating_income','is_cash'=>0],
    '4050' => ['name'=>'Pharmacy revenue','section'=>'operating_income','is_cash'=>0],
    '4060' => ['name'=>'Surgery revenue','section'=>'operating_income','is_cash'=>0],
    '4070' => ['name'=>'Maternity service revenue','section'=>'operating_income','is_cash'=>0],
    '4090' => ['name'=>'Revenue deductions','section'=>'operating_income','is_cash'=>0],
    '4100' => ['name'=>'Other operating income','section'=>'operating_income','is_cash'=>0],

    // operating expense
    '5000' => ['name'=>'Medicines consumed','section'=>'operating_expense','is_cash'=>0],
    '5010' => ['name'=>'Clinical supplies consumed','section'=>'operating_expense','is_cash'=>0],
    '5020' => ['name'=>'Laboratory consumables','section'=>'operating_expense','is_cash'=>0],
    '5030' => ['name'=>'External clinical services','section'=>'operating_expense','is_cash'=>0],
    '5100' => ['name'=>'Salaries and wages','section'=>'operating_expense','is_cash'=>0],
    '5110' => ['name'=>'Employee benefits','section'=>'operating_expense','is_cash'=>0],
    '5120' => ['name'=>'Staff training','section'=>'operating_expense','is_cash'=>0],
    '5200' => ['name'=>'Rent and occupancy','section'=>'operating_expense','is_cash'=>0],
    '5210' => ['name'=>'Electricity and utilities','section'=>'operating_expense','is_cash'=>0],
    '5220' => ['name'=>'Water and sanitation','section'=>'operating_expense','is_cash'=>0],
    '5230' => ['name'=>'Maintenance and repairs','section'=>'operating_expense','is_cash'=>0],
    '5240' => ['name'=>'Cleaning and laundry','section'=>'operating_expense','is_cash'=>0],
    '5250' => ['name'=>'Security services','section'=>'operating_expense','is_cash'=>0],
    '5260' => ['name'=>'Communications and internet','section'=>'operating_expense','is_cash'=>0],
    '5270' => ['name'=>'Office and administration','section'=>'operating_expense','is_cash'=>0],
    '5280' => ['name'=>'Transport','section'=>'operating_expense','is_cash'=>0],
    '5290' => ['name'=>'Professional fees','section'=>'operating_expense','is_cash'=>0],
    '5300' => ['name'=>'Insurance','section'=>'operating_expense','is_cash'=>0],
    '5310' => ['name'=>'Depreciation expense','section'=>'operating_expense','is_cash'=>0],
    '5320' => ['name'=>'Amortisation expense','section'=>'operating_expense','is_cash'=>0],
    '5330' => ['name'=>'Inventory impairment','section'=>'operating_expense','is_cash'=>0],
    '5340' => ['name'=>'Receivables impairment','section'=>'operating_expense','is_cash'=>0],
    '5350' => ['name'=>'Other operating expenses','section'=>'operating_expense','is_cash'=>0],

    // investing income
    '6000' => ['name'=>'Investment income','section'=>'investing_income','is_cash'=>0],
    '6010' => ['name'=>'Gain on investment disposal','section'=>'investing_income','is_cash'=>0],

    // investing expense
    '6100' => ['name'=>'Investment losses','section'=>'investing_expense','is_cash'=>0],

    // financing income
    '6200' => ['name'=>'Financing income','section'=>'financing_income','is_cash'=>0],

    // financing expense
    '6300' => ['name'=>'Finance costs','section'=>'financing_expense','is_cash'=>0],
    '6310' => ['name'=>'Bank borrowing charges','section'=>'financing_expense','is_cash'=>0],

    // tax expense
    '7000' => ['name'=>'Income tax expense','section'=>'tax_expense','is_cash'=>0],
];
