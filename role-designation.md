# Role vs Designation Guide

## Goal

Make Staff Management clearer by separating system access from the staff member's public job title.

## Core Rule

- **Account Role** controls permissions and module access.
- **Designation** is the official job title displayed in staff records, rosters, profiles, payroll, and documents.

Example:

- Account Role: `Teacher`
- Designation: `IT Officer`
- Meaning: the user has Teacher-level access, but their displayed job title is IT Officer.

## Recommended UX

### 1. Role Configuration Page

Use `Role & Permission Manager` as the source of permission roles.

Add one optional field to each role:

- `default_designation`

Examples:

| Account Role | Default Designation |
| --- | --- |
| Teacher | Teacher / Lecturer |
| HOD | Head of Department |
| Coordinator | Program Coordinator |
| Accountant | Accountant |
| Operator | Data Entry Operator |
| Staff | Office Staff |
| Principal | Principal |
| Admin | Administrator |

Keep this as a suggestion only. Do not force staff designation to equal role.

### 2. Staff Add/Edit Modal

Keep both fields visible:

- `Account Role *`
  - Helper text: `Controls permissions and module access.`
- `Designation`
  - Helper text: `Official job title shown in staff records.`

When Account Role changes:

1. If Designation is empty, auto-fill it with the role's `default_designation`.
2. If Designation was previously auto-filled, update it when the role changes.
3. If the user manually edited Designation, do not overwrite it.

Add a small button near Designation:

- `Use Role`

Clicking it should copy the selected role/default designation into Designation.

### 3. Mismatch Notice

If Account Role and Designation differ, show a small neutral note:

`Permissions follow Account Role. Designation is only the displayed job title.`

Do not block saving.

## Data Model

Preferred minimal change:

- Add `default_designation VARCHAR(100) NULL` to the role table/config used by Role Configuration.
- Keep existing `users.role`.
- Keep existing `users.designation`.

Do not merge role and designation into one field.

## UI Display Rules

In Staff Management lists/cards:

- Show Designation as the primary job title.
- Show Account Role as a small permission badge.

Example:

```text
Anique Ali
IT Officer
[Teacher]
```

In Department Staff Roster:

- Display staff name.
- Display designation under/near the name.
- Display role badge separately.

## Validation Rules

- Account Role is required.
- Designation is optional, but recommended.
- If Designation is empty on save, default it to the selected role's default designation if available.
- Never let Designation control permissions.

## Testing Checklist

- Creating a role with default designation saves correctly.
- Editing a role updates default designation.
- Staff modal auto-fills Designation only when safe.
- Manual Designation edits are not overwritten by role changes.
- Staff save stores both `role` and `designation`.
- Staff table displays both clearly.
- Permission behavior still follows Account Role only.
- No native `alert()`, `confirm()`, or `prompt()`.
- All reads/writes remain scoped by `institution_id`.

## Acceptance Criteria

- Admins understand the difference between Account Role and Designation.
- Staff can have a custom title without changing permissions.
- Role Configuration manages permission roles and their suggested default titles.
- Staff Management stays clean, predictable, and professional.
