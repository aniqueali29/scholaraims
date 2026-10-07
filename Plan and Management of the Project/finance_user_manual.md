# ScholarAIMS Finance User Manual

> **Welcome to the ScholarAIMS Finance User Manual!**  
> This guide is written for school accountants, cashiers, administrative clerks, payroll officers, and principals. It explains everyday financial tasks in plain, simple English with clear step-by-step instructions.

---

## Quick Navigation
1. [User Roles & Responsibilities](#1-user-roles--responsibilities)
2. [Finance Dashboard Overview](#2-finance-dashboard-overview)
3. [Fee Management & Student Invoices](#3-fee-management--student-invoices)
4. [Collecting Fee Payments & Printing Receipts](#4-collecting-fee-payments--printing-receipts)
5. [Printing Bank Deposit Challans](#5-printing-bank-deposit-challans)
6. [Importing Bank Collection Scrolls](#6-importing-bank-collection-scrolls)
7. [Expense Management & Vendor Bills](#7-expense-management--vendor-bills)
8. [Managing Vendors & Suppliers](#8-managing-vendors--suppliers)
9. [Expense Approvals & Bill Payments](#9-expense-approvals--bill-payments)
10. [Staff Payroll & EOBI Welfare](#10-staff-payroll--eobi-welfare)
11. [Bank Transfers & Cheque Salary Registers](#11-bank-transfers--cheque-salary-registers)
12. [Daybook & Accounts Ledger Basics](#12-daybook--general-ledger-basics)
13. [Financial Reports & Analytics](#13-financial-reports--analytics)
14. [Status Dictionary (What Each Status Means)](#14-status-dictionary-what-each-status-means)
15. [Daily, Weekly & Monthly Finance Checklist](#15-daily-weekly--monthly-finance-checklist)
16. [Troubleshooting Guide (If Something Goes Wrong)](#16-troubleshooting-guide-if-something-goes-wrong)

---

## 1. User Roles & Responsibilities

| Role | Primary Screen | Main Responsibilities |
| :--- | :--- | :--- |
| **Cashier** | **Fee Management** | Receives student fees at the counter, issues official receipts, checks cash on hand at the end of each day. |
| **Accountant** | **Daybook** & **Reports** | Verifies bank deposits, enters supplier bills, posts accounting vouchers, and reconciles cashbooks and bankbooks. |
| **Admin Clerk** | **Invoices** & **Vendors** | Creates student bills, adds new vendor contact details, prints bank challans, and enters itemized purchase receipts. |
| **Payroll Operator** | **Staff Payroll** | Sets up staff salaries, tracks monthly leave deductions, computes monthly salaries and EOBI, and exports bank salary lists. |
| **Principal / Reviewer** | **Approvals** & **Rollup Dashboard** | Reviews submitted vendor purchases, approves or rejects high-value bills, and monitors the institute's overall financial health. |

---

## 2. Finance Dashboard Overview

When you open the financial overview, you see a top-level summary of your institution's money.

```
┌─────────────────┐ ┌─────────────────┐ ┌─────────────────┐ ┌─────────────────┐
│  TOTAL BILLED   │ │ TOTAL COLLECTED │ │ PENDING DUES    │ │ TOTAL EXPENSES  │
│  Rs. 1,250,000  │ │  Rs. 950,000    │ │  Rs. 300,000    │ │  Rs. 420,000    │
└─────────────────┘ └─────────────────┘ └─────────────────┘ └─────────────────┘
```

### What the Cards Mean:
- **Total Billed**: The total value of all invoices issued to students for the selected period. This is money expected, **not** money in hand.
- **Total Collected**: The actual cash, cheque, and bank transfer payments received from students. **This is real money received.**
- **Pending Dues / Defaulters**: Fees that have not yet been paid by students.
- **Total Expenses**: Approved and paid operational expenses (utilities, supplies, maintenance).
- **Net Operating Margin**: Money collected minus money spent (payroll + operational expenses). If positive, the institute is running at a surplus.

> **Helpful Tip:** Use the date selector at the top (e.g. *Today*, *This Week*, *This Month*, *This Year*, or *Custom Dates*) to view figures for any specific timeframe.

---

## 3. Fee Management & Student Invoices

Fee Management is where you configure fee structures and issue invoices to students.

```
Fee Plans (Tuition, Lab, Exam) ──> Generate Invoices ──> Issue Printable Challan
```

### How to Create or Assign an Invoice
1. Go to the left navigation sidebar and click **Fee Management**.
2. Click the **Invoices** tab.
3. Click the blue **Create Invoice** button.
4. Select the **Class / Program**, **Academic Session**, and the **Student**.
5. Select the **Fee Plan** (or enter manual fee heads such as Tuition Fee, Lab Fee, Examination Fee).
6. Set the **Due Date** (the deadline for payment before late fines apply).
7. Click **Save Invoice**.

### Before You Save:
- [ ] Confirm you selected the correct academic session.
- [ ] Ensure the due date is realistic (usually 10 to 15 days from issuance).
- [ ] Double-check that fee concessions or scholarship discounts are entered in the discount field.

### Common Mistakes to Avoid:
- **Mistake:** Generating invoices for the wrong term or academic year.  
  *Fix:* Always check the active session filter at the top of the screen before creating bulk invoices.
- **Mistake:** Entering total amounts without breaking them into fee heads.  
  *Fix:* Itemize the fee heads (e.g., Tuition: Rs. 10,000; Exam: Rs. 2,000) so your annual reports remain accurate.

---

## 4. Collecting Fee Payments & Printing Receipts

When a student or parent pays fees at the counter, follow these steps to record the payment immediately:

```
Search Student ──> Enter Payment Amount ──> Choose Cash/Bank ──> Click Save ──> Print Receipt
```

### Step-by-Step Payment Recording
1. Open **Fee Management** and click the **Record Payment** button.
2. Search for the student by typing their **Roll Number**, **Student Name**, or **Challan Number**.
3. The screen will automatically display their unpaid invoices and remaining balance.
4. Enter the **Amount Received**:
   - If the student pays the full amount, the invoice status changes to **Paid**.
   - If the student pays a partial amount, the invoice status changes to **Partial**, and the remaining balance stays on their record.
5. Select the **Payment Method**:
   - **Cash**: Select this if the student pays physical currency at the counter.
   - **Bank Transfer / Deposit**: Select this if they show a verified bank deposit slip.
   - **Online / Card**: Select this if payment came through an online portal.
6. Enter the **Payment Date** (the date the money was physically handed over or deposited).
7. Enter any reference or receipt notes.
8. Click **Save Payment**.
9. Click **Print Receipt** to give an official stamped slip to the student.

### Before You Save:
- [ ] Verify the money counted matches the exact number typed into the amount field.
- [ ] Make sure the payment method is accurate. Selecting "Cash" adds money to your physical cashbox; selecting "Bank" adds it to your bank ledger.

### If Something Goes Wrong:
- **Entered the wrong amount?** If a receipt has not yet been reconciled into the Daybook, contact the senior accountant to void or correct the payment receipt with a written reason.

---

## 5. Printing Bank Deposit Challans

Most institutions allow students to deposit fees directly into the institute's bank account using official multi-copy challans.

```
┌──────────────────┐  ┌──────────────────┐  ┌──────────────────┐
│   BANK COPY      │  │   STUDENT COPY   │  │  ACCOUNTS COPY   │
│ (Retained by Bank│  │ (Student keeps)  │  │(Returned to Colg)│
└──────────────────┘  └──────────────────┘  └──────────────────┘
```

### How to Print Challans:
1. In **Fee Management**, open the **Invoices** tab.
2. Find the student or class you wish to print challans for.
3. Click the **Print Challan** button next to a student's name, or choose **Bulk Print Challans** to print an entire class.
4. The system opens a clean printable view containing three or four copies:
   - **Bank Copy**: Kept by the bank teller.
   - **Accounts Copy**: Returned by the student to the college cashier.
   - **Student Copy**: Retained by the student for their personal record.
   - **Administration Copy** (optional, based on settings).
5. Press **Ctrl + P** to send the document to your printer.

> **Note:** The challan format, number of copies, and header text adjust automatically based on your institution's configuration.

---

## 6. Importing Bank Collection Scrolls

If your bank collects fees and provides a daily or weekly collection statement (a spreadsheet or CSV file), you can import all payments at once rather than typing them by hand.

### Step-by-Step Bank Scroll Import:
1. In **Fee Management**, click the **Bank Scroll** tab.
2. Click **Upload Bank Scroll**.
3. Choose the CSV file provided by your bank.
4. Select the matching bank account.
5. Click **Process File**.
6. The system reviews the file:
   - **Matched Rows (Green)**: The challan numbers and amounts match unpaid student invoices perfectly.
   - **Unmatched Rows (Yellow/Red)**: The challan number was invalid or the amount did not match.
7. Review the preview list, then click **Confirm & Post Payments**.
8. All matched invoices will instantly update to **Paid**, and bank receipts will be generated automatically.

### Common Mistakes to Avoid:
- **Uploading the same file twice**: Always check the date and batch number of the scroll. The system will warn you if a payment has already been recorded.
- **Ignoring unmatched rows**: If rows fail to match, click **Export Exceptions CSV** to see which students need manual review.

---

## 7. Expense Management & Vendor Bills

Expense Management tracks all institutional spending—such as lab equipment, electrical maintenance, exam stationery, and cleaning supplies.

```
┌───────────────────┐
│ Expense Record    │ ──> Header: Vendor Name, Bill Number, Date, Total
│   with Line Items │ ──> Items:  Item Name, Quantity, Unit Price, Line Total
└───────────────────┘
```

### How to Record a Multi-Item Purchase Bill:
1. In the sidebar, click **Expense Management**.
2. Click the green **Record Expense** button.
3. Fill in the top section (the **Bill Header**):
   - **Vendor**: Select the supplier from the dropdown (e.g. *Apex Science Supplies*).
   - **Bill / Invoice Number**: Type the invoice number printed on the vendor's physical bill.
   - **Expense Category**: Choose the category (e.g. *Laboratory Consumables*, *Office Supplies*, *Utilities*).
   - **Bill Date**: Enter the date printed on the vendor's receipt.
   - **Payment Method**: Select *Cash*, *Bank Transfer*, or *Cheque*.
   - **Bill Total**: Type the total amount charged by the vendor (e.g. `Rs. 15,000`).
4. Fill in the **Itemized Rows** below:
   - Row 1: Item description (e.g. *Glass Beakers 500ml*), Quantity (`10`), Unit Price (`500`). Row Total: `Rs. 5,000`.
   - Click **+ Add Item Row**.
   - Row 2: Item description (e.g. *Bunsen Burners*), Quantity (`5`), Unit Price (`2,000`). Row Total: `Rs. 10,000`.
5. Check the live total: The sum of the rows (`Rs. 15,000`) must match the Bill Total (`Rs. 15,000`) exactly.
6. Click **Save Expense**.

### Before You Save:
- [ ] Make sure the physical receipt is on your desk.
- [ ] Check that the sum of line items matches the bill header total. If they do not match, the system will prevent saving to protect your accounts.

---

## 8. Managing Vendors & Suppliers

A clean vendor catalog makes expense tracking simple and protects institutional audit history.

### How to Add a New Vendor:
1. In **Expense Management**, click the **Vendors / Suppliers** subtab.
2. Click the **Add Vendor** button.
3. Enter the vendor's information:
   - **Vendor Name** (e.g. *Metro Stationery Mart*)
   - **Contact Person Name**
   - **Phone Number** & **Email Address**
   - **Physical Address**
   - **NTN / Tax Number** (if registered for tax)
4. Click **Save Vendor**.

### Can I Delete an Old Vendor?
- If a vendor was entered by mistake and has **never** had any bills recorded against them, you can delete them permanently.
- If a vendor has **past bills**, the system will **not** allow permanent deletion. Instead, the system soft-deactivates the vendor (`Inactive` badge). This ensures your historical audit reports and past purchase receipts remain complete and intact.

---

## 9. Expense Approvals & Bill Payments

ScholarAIMS includes a built-in review workflow so that junior staff can enter bills while administrators or principals authorize them.

```
Draft / Submitted ──> Supervisor Reviews ──> Approved ──> Disbursed & Posted to Accounts
```

### The Approval Process:
1. **Entering the Bill**: The clerk enters the bill and sets the status to **Submitted**.
2. **Reviewing**: The Principal or Finance Manager opens **Expense Management**. They see a yellow warning banner showing how many bills are pending review.
3. **Inspecting**: Click the eye icon next to any bill to inspect the itemized lines and purchase reason.
4. **Action**:
   - **Approve**: Click the green **Approve** button. The bill is now sanctioned.
   - **Reject**: Click the red **Reject** button and type a brief explanation (e.g. *"Wrong unit price on glassware; please re-verify with vendor"*).
5. **Paying & Posting to Daybook**:
   - When the cashier hands cash to the delivery person or issues a bank cheque, they open the approved bill and click **Mark as Paid**.
   - Ensure the **Post to Accounts** checkbox is ticked. This automatically generates the official accounting voucher in your accounts ledger.

---

## 10. Staff Payroll & EOBI Welfare

The Payroll module handles monthly staff salaries, government welfare deductions (such as EOBI and Social Security), income tax withholdings, and loan repayments.

```
Salary Structure ──> Monthly Draft ──> Deductions & Loans ──> Finalize & Lock
```

### Salary Split Explained
When you hire an employee and enter their Gross Monthly Salary, the system automatically breaks it into standard salary parts:
- **Basic Salary**: 63%
- **House Rent Allowance**: 17%
- **Medical Allowance**: 10%
- **Conveyance Allowance**: 5%
- **Utility Allowance**: 5%

> *Example:* If an employee's Gross Salary is Rs. 100,000:
> - Basic = Rs. 63,000
> - House Rent = Rs. 17,000
> - Medical = Rs. 10,000
> - Conveyance = Rs. 5,000
> - Utility = Rs. 5,000

### EOBI Retirement Contributions
- **Employee Share (1%)**: Deducted from the employee's monthly pay slip.
- **Institution / Employer Share (5%)**: Contributed directly by the college/school.
- Both rates are calculated automatically according to the official minimum wage set in your payroll settings.

### How to Run Monthly Payroll:
1. In the sidebar, click **Payroll**.
2. Click the **Payroll Runs** tab.
3. Click the **Generate Monthly Payroll** button.
4. Select the **Month** and **Year** (e.g. *September 2026*).
5. Click **Compile Draft**.
6. The system creates a draft register:
   - Staff who joined midway through the month have their salaries automatically pro-rated.
   - Excess leaves beyond the allowed limit are deducted.
   - Active loan/advance installments are deducted.
   - EOBI, social security, and income tax withholdings are calculated.
7. **Inspect the Draft**: Review every staff member's net payable amount.
8. When everything is verified, click **Finalize Payroll**.

> **IMPORTANT:** Once you click **Finalize Payroll**, the monthly payroll run is **Locked**. It becomes an official permanent record and cannot be accidentally modified.

---

## 11. Bank Transfers & Cheque Salary Registers

After payroll is finalized, you must distribute salaries to staff according to their preferred disbursement mode:

### 1. Bank Transfer Staff (Direct Deposit)
- In the Payroll screen, click the **Bank Disbursement** tab.
- Click **Export Bank Scroll CSV**.
- Send this CSV file to your commercial bank. The bank will credit each employee's personal account directly.

### 2. Cheque Payment Staff
- Click the **Cheque Disbursement** tab.
- Click **Print Cheque Register**.
- This opens a formal register showing staff names, CNIC numbers, cheque numbers, net amounts, and legal sign-off signature blocks for the Principal and Accountant.

### 3. Cash Payment Staff
- Click **Print Cash Disbursement Sheet**.
- Staff sign or thumbprint next to their name when receiving their cash envelope.

### Posting to Daybook:
Click **Disburse & Post to Accounts**. The system automatically creates:
- A **Cash Payment Voucher (CPV)** for all staff paid in cash.
- A **Bank Payment Voucher (BPV)** for all staff paid via bank transfer or cheque.

---

## 12. Daybook & Accounts Ledger Basics

The **Accounting Daybook** is the finance diary of your institution. Every single rupee that enters or leaves the campus should be recorded here.

```
┌──────────────────────────────────────────────────────────────┐
│                    THE 5 VOUCHER TYPES                       │
├─────────┬────────────────────────────┬───────────────────────┤
│ Voucher │ Name                       │ When to Use           │
├─────────┼────────────────────────────┼───────────────────────┤
│ **CRV** │ Cash Receipt Voucher       │ Cash fee collected    │
│ **BRV** │ Bank Receipt Voucher       │ Money received in bank│
│ **CPV** │ Cash Payment Voucher       │ Cash spent / petty exp│
│ **BPV** │ Bank Payment Voucher       │ Cheque / bank transfer│
│ **JV**  │ Journal Voucher            │ Non-cash corrections  │
└─────────┴────────────────────────────┴───────────────────────┘
```

### The Golden Rule of Accounting:
Every voucher must **balance**:
$$\text{Total Debits (Left Side)} = \text{Total Credits (Right Side)}$$

- When you receive cash: **Debit** Cash in Hand, **Credit** Fee Revenue.
- When you pay a vendor by bank transfer: **Debit** Expense Account, **Credit** Bank Account.

> **Good News:** When you use Fee Management, Expense Management, or Payroll, the system **creates these vouchers for you automatically**. You only need to enter manual vouchers in the Daybook for unusual adjustments or initial opening balances!

---

## 13. Financial Reports & Analytics

Access all reports by clicking **Finance Reports** in the left sidebar.

```
┌─────────────────────────────────────────────────────────────────────────┐
│                          FINANCE REPORTS HUB                            │
├───────────────────────┬─────────────────────────────────────────────────┤
│ Tab                   │ What it Shows                                   │
├───────────────────────┼─────────────────────────────────────────────────┤
│ **Collections**       │ Daily fee payments and overdue student lists    │
│ **Bank Reconciliation**│ Compares bank statements against college receipts│
│ **Fee Heads**         │ Tuition vs. Exam vs. Auxiliary income           │
│ **Accounts Ledger**    │ Trial Balance, Cash Book, and Bank Book         │
│ **Finance Rollup**    │ Executive 6-card summary and audit health check │
└───────────────────────┴─────────────────────────────────────────────────┘
```

### Understanding the Posting Check:
On the **Finance Rollup** tab, look at the Posting Check indicator:
- **Healthy (Green Checkmark)**: Perfect! Every student fee collected, bill paid, and salary disbursed has a corresponding Daybook accounting voucher.
- **Warning (Yellow)**: A slight difference or pending item exists (e.g. a cheque that has not yet cleared).
- **Action Required (Red Alert)**: A cashier or clerk recorded a payment or expense bill without ticking "Post to Accounts". Click the audit button to view the unposted transactions and post them with one click.

---

## 14. Status Dictionary (What Each Status Means)

| Status | Simple Meaning | Does it affect Cash Balance? | Can you edit it? |
| :--- | :--- | :--- | :--- |
| **`Draft`** | Incomplete work in progress. Still being typed. | **No** | **Yes** |
| **`Submitted`** | Sent to the supervisor/principal for review. | **No** | Admin/Reviewer only |
| **`Approved`** | Authorized by management; awaiting payment. | **No** (until paid) | Must be rejected to alter |
| **`Rejected`** | Declined by management with an explanation. | **No** | Can be reopened to fix |
| **`Paid`** | Money has been received from student or sent to vendor. | **Yes** (if posted) | **No** (Permanent) |
| **`Posted`** | Recorded permanently in the Accounts Ledger Daybook. | **Yes** | **Immutable** (Void only) |
| **`Locked`** | Sealed for the month (used for Payroll cycles). | **Yes** (upon payout) | **Immutable** |

---

## 15. Daily, Weekly & Monthly Finance Checklist

Print this checklist and keep it on your desk:

### Daily Checklist (Cashier & Accountant)
- [ ] Open **Fee Management** and record all counter cash collections before 3:00 PM.
- [ ] Issue printed, stamped fee receipts for every transaction.
- [ ] Count physical cash in the cash drawer and ensure it equals the Daybook Cash Summary for today.
- [ ] Deposit excess counter cash into the college bank account.

### Weekly Checklist (Accountant & Admin Clerk)
- [ ] Download the bank collection scroll and import it via the **Bank Scroll** tab.
- [ ] Resolve any unmatched bank scroll exceptions with the bank teller.
- [ ] Review pending vendor bills in **Expense Management** and submit them for approval.
- [ ] Check the **Finance Rollup** tab to ensure the Posting Check status is **Healthy**.

### Monthly Cutoff Checklist (Payroll Officer & Principal)
- [ ] **25th of the month**: Enter all staff unpaid leave counts and loan adjustments.
- [ ] **28th of the month**: Click **Compile Monthly Draft** in Payroll.
- [ ] Inspect staff gross, deduction, and net salary columns.
- [ ] Click **Finalize Payroll** to lock the month.
- [ ] Export the bank scroll CSV and deliver it to the bank.
- [ ] Print the Cheque Register and obtain the Principal's signature.
- [ ] Submit the monthly EOBI and SESSI statutory returns and deposit the payment challans.
- [ ] Review the monthly **Trial Balance** and **Cashflow Rollup** with the Principal.

---

## 16. Troubleshooting Guide (If Something Goes Wrong)

### Q1: "The system will not let me save my expense bill. It says the totals do not match."
- **Why this happens**: The Bill Total at the top of the form does not equal the sum of the line items below.
- **How to fix it**: Check your math. If the Bill Total is `Rs. 5,000`, your line items (e.g. `Rs. 3,000` + `Rs. 2,000`) must equal exactly `Rs. 5,000`. Adjust either the line items or the header total so they match.

### Q2: "I accidentally recorded a fee payment for the wrong student."
- **How to fix it**: Do not delete the student or create dummy invoices. Inform the chief accountant immediately. If the voucher has not been locked in a closed month, the accountant can void the payment receipt with an audit note explaining the error, then re-record the fee against the correct student.

### Q3: "Why is an unapproved expense bill not showing up in my monthly expense total?"
- **Why this happens**: This is an intentional safety feature! Bills marked **Draft** or **Submitted** have not yet been approved by management. The system will not count them as spent money until they are approved and paid. Look at the **Pending Expense Warnings** card to see unapproved bills.

### Q4: "I finalized payroll, but now I realize an employee had an extra deduction."
- **Why this happens**: Finalized payroll runs are strictly locked to prevent illegal tampering with salary records.
- **How to fix it**: Do not panic. Do not attempt to force changes into the finalized month. Record the adjustment in the **Staff Loan / Advance / Adjustment** screen; the system will automatically apply the deduction to the employee's upcoming month's payroll.

### Q5: "The Posting Check card on the Rollup tab is showing an 'Action Required' warning."
- **Why this happens**: Someone recorded a fee payment, paid an expense bill, or disbursed payroll, but the "Post to Accounts" step was skipped.
- **How to fix it**: Click the audit card. The system will display the unposted transaction. Click **Post Missing Voucher**; the Daybook voucher will be generated immediately, and the indicator will turn green (**Healthy**).

---
*ScholarAIMS Finance User Manual — Simple, Reliable, and Auditable.*

