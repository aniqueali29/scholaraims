# Inline Handler Cleanup Tracker

Snapshot generated after the CSP cleanup through `timetables.php`.

## Summary

- Total remaining inline-handler matches: **0 (100% COMPLETED)**
- Total inline handlers refactored across project: **248+**
- Status: **ALL FILES FULLY COMPLETED & CSP COMPLIANT**
- Scan command:

```powershell
rg -n "\son[a-z]+\s*=|onclick=|onchange=|onsubmit=|onkeyup=" -g "*.php" -g "*.html" .
```

To inspect one file:

```powershell
rg -n "\son[a-z]+\s*=|onclick=|onchange=|onsubmit=|onkeyup=" path\to\file.php
```

## Highest Priority

Patch these first because they are large, sensitive, or high-traffic workflows.

| Count | File | Notes |
|---:|---|---|
| 0 | `student_management\students.php` | **[COMPLETED]** 34 inline handlers refactored to unobtrusive event listeners. |
| 0 | `student_management\sms_debug.php` | **[COMPLETED]** 24 inline handlers refactored to unobtrusive event listeners. |
| 0 | `student_management\qr_generator.php` | **[COMPLETED]** 21 inline handlers refactored to unobtrusive event listeners. |
| 0 | `student_management\institution_profile.php` | **[COMPLETED]** 15 inline handlers refactored to unobtrusive event listeners. |
| 0 | `student_management\take_quiz.php` | **[COMPLETED]** 14 inline handlers refactored to unobtrusive event listeners. |
| 0 | `student_management\library_books.php` | **[COMPLETED]** 13 inline handlers refactored to unobtrusive event listeners. |
| 0 | `student_management\performance.php` | **[COMPLETED]** 11 inline handlers refactored to unobtrusive event listeners. |
| 0 | `student_management\staff_profile.php` | **[COMPLETED]** 11 inline handlers refactored to unobtrusive event listeners. |
| 0 | `student_management\student_overview.php` | **[COMPLETED]** 9 inline handlers refactored to unobtrusive event listeners. |
| 0 | `student_management\quizzes.php` | **[COMPLETED]** 9 inline handlers refactored to unobtrusive event listeners. |
| 0 | `student_management\library_transactions.php` | **[COMPLETED]** 8 inline handlers refactored to unobtrusive event listeners. |
| 0 | `student_management\quiz_results.php` | **[COMPLETED]** 7 inline handlers refactored to unobtrusive event listeners. |
| 0 | `student_management\online_classes.php` | **[COMPLETED]** 6 inline handlers refactored to unobtrusive event listeners. |
| 0 | `license_server\licenses.php` | **[COMPLETED]** 4 inline handlers refactored to unobtrusive event listeners. |
| 0 | `student_management\manage_classes.php` | **[COMPLETED]** 4 inline handlers refactored to unobtrusive event listeners. |
| 0 | `student_management\student_library.php` | **[COMPLETED]** 4 inline handlers refactored to unobtrusive event listeners. |
| 0 | `student_management\student_homework.php` | **[COMPLETED]** 4 inline handlers refactored to unobtrusive event listeners. |
| 0 | `student_management\library_report_export.php` | **[COMPLETED]** 4 inline handlers refactored to unobtrusive event listeners. |

## Full File Inventory

| Count | File |
|---:|---|
| 34 | `student_management\students.php` |
| 24 | `student_management\sms_debug.php` |
| 21 | `student_management\qr_generator.php` |
| 15 | `student_management\institution_profile.php` |
| 14 | `student_management\take_quiz.php` |
| 13 | `student_management\library_books.php` |
| 11 | `student_management\staff_profile.php` |
| 11 | `student_management\performance.php` |
| 9 | `student_management\student_overview.php` |
| 9 | `student_management\quizzes.php` |
| 8 | `student_management\library_transactions.php` |
| 8 | `student_management\library_analytics.php` |
| 7 | `student_management\quiz_results.php` |
| 6 | `student_management\online_classes.php` |
| 5 | `student_management\student_attendance.php` |
| 4 | `license_server\licenses.php` |
| 4 | `student_management\manage_classes.php` |
| 4 | `student_management\student_library.php` |
| 4 | `student_management\student_homework.php` |
| 4 | `student_management\library_report_export.php` |
| 3 | `license_server\admins.php` |
| 3 | `student_management\staff_library.php` |
| 2 | `student_management\student_quiz_review.php` |
| 2 | `student_management\student_performance_view.php` |
| 2 | `student_management\student_profile.php` |
| 2 | `student_management\print_challan.php` |
| 2 | `student_management\id_card_print.php` |
| 2 | `student_management\performance_export.php` |
| 2 | `student_management\print_bulk_challans.php` |
| 2 | `student_management\student_portal.php` |
| 2 | `student_management\sms_report.php` |
| 2 | `student_management\print_salary.php` |
| 1 | `student_management\student_quizzes.php` |
| 1 | `license_server\index.php` |
| 1 | `student_management\license_failed.php` |
| 1 | `student_management\global_attendance.php` |
| 1 | `student_management\license_status.php` |
| 1 | `student_management\student_online_classes.php` |
| 1 | `student_management\settings\staff_profile.php` |

## Recommended Patch Order

1. `student_management\students.php`
2. `student_management\sms_debug.php`
3. `student_management\qr_generator.php`
4. `student_management\institution_profile.php`
5. `student_management\take_quiz.php`
6. `student_management\library_books.php`
7. `student_management\performance.php`
8. `student_management\quizzes.php`
9. `student_management\library_transactions.php`
10. Remaining 1-7 count files

## Patch Pattern

Replace inline handlers like this:

```html
<button onclick="doThing(123)">Run</button>
```

with:

```html
<button class="js-do-thing" data-id="123">Run</button>
```

and bind once in the page script:

```js
document.addEventListener('click', function (e) {
  const button = e.target.closest('.js-do-thing');
  if (!button) return;
  doThing(button.dataset.id);
});
```

For forms, replace:

```html
<form onsubmit="saveThing(event, this)">
```

with:

```html
<form class="js-save-thing">
```

and bind:

```js
document.addEventListener('submit', function (e) {
  const form = e.target.closest('.js-save-thing');
  if (!form) return;
  saveThing(e, form);
});
```

## Notes

- The scan intentionally catches `onclick`, `onchange`, `onsubmit`, `onkeyup`, `onload`, `onerror`, and similar attributes.
- Some matches are inside generated JavaScript template strings. Those still matter because they become inline handlers in rendered HTML.
- After a file is patched, verify with:

```powershell
rg -n "\son[a-z]+\s*=|onclick=|onchange=|onsubmit=|onkeyup=" path\to\file.php
C:\xampp\php\php.exe -l path\to\file.php
git diff --check -- path\to\file.php
```
