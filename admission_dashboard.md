# Admission Dashboard Improvement Plan

## Goal

Replace the legacy online-application dashboard with a tenant-safe operational overview of the real admission lifecycle.

The dashboard must answer:

1. How many candidates are confirmed or blocked?
2. Which records require action now?
3. Which programs are filling up?
4. How much required admission payment is outstanding?

## Authoritative Sources

- Workflow stages and payment readiness: `AdmissionWorkflowReportService`
- Student profile readiness: `StudentService`
- Required admission and first-tuition invoices: `AdmissionPaymentGateService`
- Seat capacity rules: the same occupancy definitions used by `ProgramCapacityService`
- Online applications: `reg_submissions`, displayed separately from institutional admissions

## Dashboard Layout

### 1. Operational KPIs

- Confirmed admissions
- Awaiting initial fees
- Details missing
- Ready to confirm
- Active seat holds
- Holds expiring within 24 hours

### 2. Admission Workflow

Show the four canonical stages and their share of the session lifecycle:

`Awaiting Payment -> Details Missing -> Ready to Confirm -> Confirmed`

### 3. Priority Action Queue

Order actionable candidates by:

1. Expired hold
2. Hold expiring within 24 hours
3. Ready to confirm
4. Details missing
5. Awaiting payment

Each row must link to the matching operational student admission record.

### 4. Program Capacity

For each technology show capacity, confirmed seats, provisional/held seats, online reservations, available seats, and utilization. Unlimited-capacity programs must be labelled clearly.

### 5. Fee and Channel Health

Show outstanding required initial fees, hold health, history coverage, and a compact online-application summary. Online applications must never be added to confirmed admissions.

### 6. Quick Actions

Use only real operational destinations:

- Admission Intake
- Admission Queue
- Collect Fees
- Admission Reports

## Implementation Checklist

- [x] Add a dashboard snapshot method to `AdmissionWorkflowReportService`.
- [x] Replace legacy registration KPIs with canonical workflow KPIs.
- [x] Replace the review queue with a prioritized operational queue.
- [x] Add program capacity and shift-aware admission distribution.
- [x] Keep online applications visibly separate.
- [x] Update dashboard quick actions and responsive styling.
- [x] Add service and UI regression checks.
- [x] Verify tenant isolation, permissions, SPA navigation, and load time.

## Verified Result

- Workflow service: 59 checks passed.
- Dashboard UI: 12 checks passed.
- Workflow report UI: 17 checks passed.
- Dashboard access matrix: 30 checks passed.
- Chromium E2E: 10 scenarios passed, including admissions-role access, tenant isolation, mobile overflow, permission-aware actions, and SPA navigation.
- Observed local SPA dashboard navigation: 188-229 ms.
- No database migration or external frontend dependency was introduced.

## Non-Goals

- No new admission statuses.
- No duplicate readiness or payment formulas.
- No state-changing actions directly on the dashboard.
- No speculative trend/history values when status-history coverage is incomplete.
