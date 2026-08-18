# Step 139 Baseline — includes/app_context.php

## Overview
- **Path**: `includes/app_context.php`
- **Purpose**: Core application context helpers, session scoping, tenant approval gates, RBAC permission verification, and institutional audit logging.

## Pre-Optimization Metrics
- **Line Count**: 546 lines
- **Deep Audit Findings**:
  - Dozens of endpoints across `student_management/` and `api/` repeat manual `header('Content-Type: application/json')`, `echo json_encode()`, `exit;`, and manual `hash_equals($_SESSION['csrf_token'], ...)` checks.
  - Lack of centralized `jsonResponse`, `jsonError`, `verifyCsrfToken`, and `requireCsrfToken` primitives in the core context.

## Optimization Goals
1. Add standardized `jsonResponse`, `jsonError`, `verifyCsrfToken`, and `requireCsrfToken` helper functions to `includes/app_context.php`.
2. Ensure full backward compatibility for existing callers.
3. Create `includes/step139_verify.php` with deep assertions.
