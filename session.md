# Session System Notes

## Goal

The ERP needs two separate session concepts:

1. **System Active Session**
   - This is the real active academic session for the institution.
   - It should be stored in `academic_sessions.is_active`.
   - Example: `2025-2026` is marked as System Active.
   - This should be permanent until an admin intentionally changes it from session management.

2. **Temporary Sidebar Session View**
   - This is only for the currently logged-in user/session.
   - It should be stored only in `$_SESSION['override_session_id']`.
   - It should let the user temporarily view another session, such as `2026-2027` or `All Time`.
   - It should not update the database.
   - It should be clearable/resettable back to System Active.

## What Should Not Happen

- Institution Profile should not permanently force a session.
- My Profile should not accidentally make all users follow the wrong session.
- Sidebar session switching should not change `academic_sessions.is_active`.
- Sidebar session switching should not update `institutions.active_session_id`.
- A temporary sidebar choice should not behave like a permanent system setting.

## Correct Behavior

### On Login

- If the user has no temporary override, the sidebar should show the current System Active session.
- Example:
  - `academic_sessions.is_active = 1` for `2025-2026`
  - User logs in
  - Sidebar shows `Session: 2025-2026`

### From Sidebar

- If user selects `2026-2027`, only that browser session should switch temporarily.
- The value should go into `$_SESSION['override_session_id']`.
- Database should remain unchanged.
- On reset/Auto Active, clear `$_SESSION['override_session_id']`.

### From Session Management

- Admin can mark a session as System Active.
- This should update:
  - Set all sessions for the institution to `is_active = 0`
  - Set selected session to `is_active = 1`
- This is the only place where permanent System Active should change.

### From Institution Profile

- Do not make session permanent here.
- The Academic & Regional tab should only display the current System Active session or link the admin to Session Management.
- It should not save `active_session_id` from this page.

### From My Profile

- Keep it simple.
- Either:
  - Use System Active / Auto, or
  - Use a personal default session if explicitly needed.
- Personal default should affect only that user, not the institution.

## Current Risk

The previous quick patch made Institution Profile force `active_session_id = 0` on save. That keeps the app on Auto Active, but it is still a permanent database write from the profile page. This should be cleaned because profile pages should not control permanent session state.

## Recommended Fix

1. Remove session saving from `student_management/institution_profile.php`.
2. Remove `active_session_id` from the Institution Profile `UPDATE institutions SET ...` query.
3. Make the Institution Profile Academic panel display-only for session info.
4. Keep permanent System Active changes inside `student_management/session_manager_ajax.php`.
5. Keep sidebar switching temporary by using only `$_SESSION['override_session_id']`.
6. Add/reset an `Auto Active` option in the sidebar modal that clears `$_SESSION['override_session_id']`.
7. Clear `$_SESSION['institution_cache']` whenever the override changes.

## Files To Review

- `includes/app_context.php`
- `includes/layout/session_manager.php`
- `student_management/session_manager_ajax.php`
- `student_management/institution_profile.php`
- `student_management/staff_profile.php`
- `student_management/index.php`

## Final Rule

Permanent session = `academic_sessions.is_active`

Temporary sidebar session = `$_SESSION['override_session_id']`

Institution Profile should not permanently change session.
