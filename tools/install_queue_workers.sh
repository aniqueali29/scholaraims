#!/bin/sh
set -eu

PROJECT_ROOT=${1:-"$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)"}
case "$PROJECT_ROOT" in
    *[!A-Za-z0-9_./\ -]*)
        echo "Project path contains unsupported characters." >&2
        exit 1
        ;;
esac

PHP_BIN=${PHP_BIN:-$(command -v php || true)}
if [ -z "$PHP_BIN" ] || [ ! -f "$PROJECT_ROOT/tools/run_email_queue_worker.php" ] || [ ! -f "$PROJECT_ROOT/tools/run_sms_queue_worker.php" ] || [ ! -f "$PROJECT_ROOT/tools/run_provisional_expiry_worker.php" ] || [ ! -f "$PROJECT_ROOT/tools/run_attendance_worker.php" ]; then
    echo "PHP CLI or queue worker scripts were not found." >&2
    exit 1
fi
if ! command -v crontab >/dev/null 2>&1; then
    echo "The hosting account does not provide crontab." >&2
    exit 1
fi

mkdir -p "$PROJECT_ROOT/storage/logs"
CURRENT=$(crontab -l 2>/dev/null || true)
CLEAN=$(printf '%s\n' "$CURRENT" | sed '/# ScholarAIMS Email Queue Worker$/d; /# ScholarAIMS Messaging Queue Worker$/d; /# ScholarAIMS Provisional Expiry Worker$/d; /# ScholarAIMS Admission Maintenance Worker$/d; /# ScholarAIMS Attendance Automation Worker$/d')
EMAIL="* * * * * cd \"$PROJECT_ROOT\" && \"$PHP_BIN\" tools/run_email_queue_worker.php 100 --daemon >> storage/logs/email-worker.log 2>&1 # ScholarAIMS Email Queue Worker"
MESSAGING="* * * * * cd \"$PROJECT_ROOT\" && \"$PHP_BIN\" tools/run_sms_queue_worker.php 10 --daemon >> storage/logs/messaging-worker.log 2>&1 # ScholarAIMS Messaging Queue Worker"
ADMISSION_MAINTENANCE="*/5 * * * * cd \"$PROJECT_ROOT\" && \"$PHP_BIN\" tools/run_provisional_expiry_worker.php >> storage/logs/admission-maintenance-worker.log 2>&1 # ScholarAIMS Admission Maintenance Worker"
ATTENDANCE="* * * * * cd \"$PROJECT_ROOT\" && \"$PHP_BIN\" tools/run_attendance_worker.php >> storage/logs/attendance-worker.log 2>&1 # ScholarAIMS Attendance Automation Worker"

printf '%s\n%s\n%s\n%s\n%s\n' "$CLEAN" "$EMAIL" "$MESSAGING" "$ADMISSION_MAINTENANCE" "$ATTENDANCE" | sed '/^[[:space:]]*$/d' | crontab -
crontab -l | grep -Fq '# ScholarAIMS Email Queue Worker'
crontab -l | grep -Fq '# ScholarAIMS Messaging Queue Worker'
crontab -l | grep -Fq '# ScholarAIMS Admission Maintenance Worker'
crontab -l | grep -Fq '# ScholarAIMS Attendance Automation Worker'
echo "ScholarAIMS email, messaging, admission maintenance, and attendance workers are scheduled."
