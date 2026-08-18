# Step 137 Baseline — includes/StaffService.php

## Overview
- **Path**: `includes/StaffService.php`
- **Purpose**: Staff and personnel domain service managing staff lifecycle, plan limits, permissions matrix, credentials management, and MIME-safe avatar processing.

## Pre-Optimization Metrics
- **Line Count**: 905 lines
- **SQL Analysis**: Contains 10 SQL mutation methods with multi-table insertions and deletions executed without explicit transaction wrappers.
- **Deep Audit Findings**:
  - Multi-table mutations across `users` and `user_technologies` in `saveStaffMember`, `updateStaff`, and `deleteStaff` lacking transactional rollback guarantees.

## Optimization Goals
1. Wrap multi-table entity mutations in explicit database transaction blocks (`begin_transaction`, `commit`, `rollback`).
2. Maintain all existing authorization rules, audit log dispatching, and email notifications.
3. Create `includes/step137_verify.php` with deep assertions.
