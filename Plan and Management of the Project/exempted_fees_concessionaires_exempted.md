# Fee Concession Approval Workflow

## Goal

Add a controlled, auditable approval step for every non-`None` admission concession without recording a fake payment.

## Rules

- `Quarter`, `Half`, and `Full` retain their existing tuition discount calculations; `Exempted` waives every eligible session invoice.
- Admission staff submit any non-`None` concession with a reason. ScholarAIMS generates an immutable `FEX-YYYY-######` request number; an existing written office-order reference is optional.
- Only a user with `approve_fee_exemption` may approve or reject a request.
- Approval is limited to the request's institution, student, admission, and academic session.
- Approval is all-or-nothing. It is blocked if an invoice has a payment, a partial/paid state, or an applied late fee; those cases require the existing refund/credit workflow.
- Until approval, invoices remain undiscounted and challans stay hidden. Approval applies the requested itemized discount atomically; `Exempted` becomes net zero with status `exempted`. No payment row is created.
- The approval and its canonical audit event commit in the same database transaction.
- Reports and CSV exports identify the concession reason, generated request number, optional external office order, requesting user, approving authority, and approval time.

## Delivery Checklist

- [x] Tenant-scoped `fee_exemptions` persistence and `exempted` invoice status migration
- [x] Explicit RBAC permission for approval/rejection
- [x] Admission request fields and pending-request creation
- [x] Authority approval/rejection queue
- [x] Atomic invoice/item concession application and immutable audit events
- [x] Concession register and CSV authority evidence
- [x] Syntax, migration, RBAC, service, and HTTP security verification

Implemented and verified on 2026-10-06.

## State Model

`pending -> approved` or `pending -> rejected`

An approved record is retained as financial evidence and is not deleted. A rejected request remains available for audit. Reversal after approval is intentionally excluded: once financial documents are waived, correction must be performed through a separately authorized finance adjustment/refund workflow.
