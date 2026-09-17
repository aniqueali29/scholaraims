# 1Bill / Bank Alfalah Fee Collection Notes

## Simple Idea

1Bill is useful only if every student voucher gets a unique payment reference and Bank Alfalah sends payment confirmations back to ScholarAIMS.

If the student pays through that reference, the payment can be marked automatically.
If the student deposits money without that reference, it will remain manual.

## Main Question To Ask Bank Alfalah

Will payments made against our 1Bill fee voucher/reference be reported back to us automatically through API, webhook, MIS file, or daily settlement report?

This must include:

- Mobile banking payments
- Internet banking payments
- ATM payments
- Over-the-counter branch payments
- Any wallet/app payment supported by 1Bill

## Must-Ask Questions

1. Does each ScholarAIMS voucher get a unique 1Bill reference number?
2. Can students pay that reference from any bank app, ATM, or branch?
3. If a student pays at a physical bank counter, will ScholarAIMS receive confirmation automatically?
4. What integration method do you provide?
   - Real-time API
   - Webhook/callback
   - Daily MIS/CSV/Excel file
   - Settlement report only
5. How fast is payment status received?
   - Instant
   - Same day
   - Next working day
6. What fields are returned?
   - Voucher/reference number
   - Paid amount
   - Payment date/time
   - Bank/channel used
   - Transaction ID
   - Settlement date
7. Can partial payment happen, or must the exact voucher amount be paid?
8. Can expired vouchers still be paid?
9. Can duplicate payments happen on the same voucher?
10. What happens if the student pays the wrong amount?
11. What are the charges separately for:
    - 1Bill
    - Raast QR
    - Card gateway
    - Over-the-counter branch payment
12. Is the 2.5% charge for all channels or only card payments?
13. Is there any fixed monthly fee, setup fee, settlement fee, or tax?
14. Do you provide a sandbox/test account before going live?
15. Do you provide technical API documentation?

## ScholarAIMS Required Flow

1. ScholarAIMS generates voucher.
2. Voucher includes 1Bill/reference number.
3. Student pays using that reference.
4. Bank Alfalah/1Bill sends payment confirmation.
5. ScholarAIMS matches payment by voucher/reference number.
6. ScholarAIMS marks invoice as paid.
7. Student/admission status updates automatically if required.

## Important Rule

Automatic payment depends on reference-based confirmation.

1Bill reference used = automatic update possible.
Normal cash deposit without reference = manual checking required.

## Best Setup For College

- Keep current bank voucher flow.
- Add 1Bill reference on every voucher.
- Accept physical bank payments too, but only if they are paid against the 1Bill reference.
- Use daily auto-reconciliation if real-time API is not available.
- Keep manual payment entry as backup.

## Red Flags

- Bank says branch payments are not included in API/report.
- Bank only gives total settlement amount, not voucher-wise detail.
- Bank charges 2.5% for Raast/1Bill without explaining channel-wise pricing.
- Bank does not provide sandbox or technical documentation.
- Bank allows partial/wrong amount payments without clear handling.

## Final Decision Logic

Use 1Bill if:

- Voucher-wise payment data is available.
- Branch payments are included.
- Exact amount validation is possible.
- Charges are reasonable.
- Technical documentation is available.

Do not rely on 1Bill if:

- Payments still need manual bank statement checking.
- Only card payments are automated.
- Voucher-wise reporting is missing.
