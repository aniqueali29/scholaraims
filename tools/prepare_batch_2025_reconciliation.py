from __future__ import annotations

import csv
import hashlib
import json
import sys
from collections import Counter
from datetime import date, datetime
from decimal import Decimal, ROUND_HALF_UP
from pathlib import Path

import openpyxl


SOURCE_SHEET = "Table 1 (MY)"
EXPECTED_STUDENTS = 726
EXPECTED_TOTALS = {
    "year1_fee": Decimal("29858300.00"),
    "year1_paid": Decimal("27197300.00"),
    "year1_balance": Decimal("2661000.00"),
    "year2_fee": Decimal("20002500.00"),
    "year2_paid": Decimal("4249000.00"),
    "year2_balance": Decimal("15753500.00"),
    "year3_fee": Decimal("20002500.00"),
    "year3_paid": Decimal("15000.00"),
    "year3_balance": Decimal("19987500.00"),
}


def money(value: object) -> Decimal:
    if value in (None, ""):
        return Decimal("0.00")
    return Decimal(str(value)).quantize(Decimal("0.01"), rounding=ROUND_HALF_UP)


def clean_text(value: object) -> str:
    return "" if value is None else " ".join(str(value).strip().split())


def voucher_text(value: object) -> str:
    if value in (None, ""):
        return ""
    if isinstance(value, float) and value.is_integer():
        return str(int(value))
    return clean_text(value)


def date_text(value: object) -> str:
    if value in (None, "", "/  /"):
        return ""
    if isinstance(value, (datetime, date)):
        return value.strftime("%Y-%m-%d")
    text = clean_text(value)
    for fmt in ("%d/%m/%Y", "%Y-%m-%d", "%d-%m-%Y"):
        try:
            return datetime.strptime(text, fmt).strftime("%Y-%m-%d")
        except ValueError:
            pass
    return ""


def sql_value(value: object) -> str:
    if value is None:
        return "NULL"
    if isinstance(value, Decimal):
        return format(value, "f")
    if isinstance(value, (int, float)) and not isinstance(value, bool):
        return str(value)
    return "'" + str(value).replace("\\", "\\\\").replace("'", "''") + "'"


def insert_sql(table: str, columns: list[str], rows: list[list[object]], chunk_size: int = 100) -> str:
    statements: list[str] = []
    column_sql = ", ".join(f"`{column}`" for column in columns)
    for start in range(0, len(rows), chunk_size):
        values = []
        for row in rows[start : start + chunk_size]:
            values.append("(" + ", ".join(sql_value(value) for value in row) + ")")
        statements.append(f"INSERT INTO `{table}` ({column_sql}) VALUES\n  " + ",\n  ".join(values) + ";")
    return "\n\n".join(statements)


def parse_workbook(source: Path) -> tuple[list[dict[str, object]], list[dict[str, object]], dict[str, object]]:
    # The workbook is small; normal mode makes repeated cell lookups deterministic and fast.
    workbook = openpyxl.load_workbook(source, data_only=True, read_only=False)
    if SOURCE_SHEET not in workbook.sheetnames:
        raise RuntimeError(f"Missing required sheet: {SOURCE_SHEET}")
    sheet = workbook[SOURCE_SHEET]

    student_starts = [
        row
        for row in range(4, sheet.max_row + 1)
        if sheet.cell(row, 1).value not in (None, "") and clean_text(sheet.cell(row, 5).value)
    ]
    if any(current - previous != 4 for previous, current in zip(student_starts, student_starts[1:])):
        raise RuntimeError("Student blocks are no longer four rows apart")
    students: list[dict[str, object]] = []
    payments: list[dict[str, object]] = []
    year_columns = {
        1: (6, 7, 8, 9),
        2: (11, 12, 13, 14),
        3: (16, 17, 18, 19),
    }

    for index, start_row in enumerate(student_starts):
        end_row = start_row + 3
        roll_no = clean_text(sheet.cell(start_row, 5).value).upper()
        student: dict[str, object] = {
            "source_record_index": index + 1,
            "source_sno": int(sheet.cell(start_row, 1).value),
            "source_row": start_row,
            "student_name": clean_text(sheet.cell(start_row, 2).value),
            "father_name": clean_text(sheet.cell(start_row, 4).value),
            "roll_no": roll_no,
        }
        total_balance = Decimal("0.00")
        for academic_year, (fee_col, date_col, voucher_col, amount_col) in year_columns.items():
            fee = money(sheet.cell(start_row, fee_col).value)
            paid = Decimal("0.00")
            payment_sequence = 0
            for row in range(start_row, end_row + 1):
                amount = money(sheet.cell(row, amount_col).value)
                if amount <= 0:
                    continue
                payment_sequence += 1
                raw_payment_date = clean_text(sheet.cell(row, date_col).value)
                payment_date = date_text(sheet.cell(row, date_col).value)
                date_issue = 1 if raw_payment_date not in ("", "/ /") and not payment_date else 0
                voucher_no = voucher_text(sheet.cell(row, voucher_col).value)
                paid += amount
                payments.append(
                    {
                        "source_record_index": index + 1,
                        "roll_no": roll_no,
                        "academic_year_no": academic_year,
                        "payment_sequence": payment_sequence,
                        "payment_date": payment_date,
                        "payment_date_raw": raw_payment_date,
                        "date_issue": date_issue,
                        "voucher_no": voucher_no,
                        "amount": amount,
                        "source_row": row,
                    }
                )
            paid = paid.quantize(Decimal("0.01"))
            balance = (fee - paid).quantize(Decimal("0.01"))
            student[f"year{academic_year}_fee"] = fee
            student[f"year{academic_year}_paid"] = paid
            student[f"year{academic_year}_balance"] = balance
            total_balance += balance
        student["total_balance"] = total_balance.quantize(Decimal("0.01"))
        students.append(student)

    totals = {
        key: sum((student[key] for student in students), Decimal("0.00"))
        for key in EXPECTED_TOTALS
    }
    roll_counts = Counter(student["roll_no"] for student in students)
    duplicates = sorted(roll for roll, count in roll_counts.items() if count > 1)
    if len(students) != EXPECTED_STUDENTS:
        raise RuntimeError(f"Expected {EXPECTED_STUDENTS} students, found {len(students)}")
    if totals != EXPECTED_TOTALS:
        raise RuntimeError(f"Workbook totals changed: {totals}")
    if duplicates != ["25-DAE-CVL-E-R-4"]:
        raise RuntimeError(f"Unexpected duplicate roll numbers: {duplicates}")

    extra_sheet_rows = 0
    extra_sheet_amount = Decimal("0.00")
    if "Sheet1" in workbook.sheetnames:
        extra = workbook["Sheet1"]
        for row in range(1, extra.max_row + 1):
            amount = money(extra.cell(row, 6).value)
            if amount > 0:
                extra_sheet_rows += 1
                extra_sheet_amount += amount

    metadata = {
        "source_sha256": hashlib.sha256(source.read_bytes()).hexdigest(),
        "source_sheet": SOURCE_SHEET,
        "student_count": len(students),
        "payment_count": len(payments),
        "invalid_payment_date_count": sum(int(payment["date_issue"]) for payment in payments),
        "duplicate_roll_numbers": duplicates,
        "totals": {key: format(value, "f") for key, value in totals.items()},
        "supporting_sheet1_rows": extra_sheet_rows,
        "supporting_sheet1_amount": format(extra_sheet_amount, "f"),
    }
    return students, payments, metadata


def write_csv(path: Path, columns: list[str], rows: list[dict[str, object]]) -> None:
    with path.open("w", encoding="utf-8-sig", newline="") as handle:
        writer = csv.DictWriter(handle, fieldnames=columns, extrasaction="ignore")
        writer.writeheader()
        writer.writerows(rows)


def build_sql(students: list[dict[str, object]], payments: list[dict[str, object]], metadata: dict[str, object]) -> str:
    student_columns = [
        "source_record_index", "source_sno", "source_row", "student_name", "father_name", "roll_no",
        "year1_fee", "year1_paid", "year1_balance", "year2_fee", "year2_paid", "year2_balance",
        "year3_fee", "year3_paid", "year3_balance", "total_balance",
    ]
    payment_columns = [
        "source_record_index", "roll_no", "academic_year_no", "payment_sequence",
        "payment_date", "payment_date_raw", "date_issue", "voucher_no", "amount", "source_row",
    ]
    student_rows = [[student[column] for column in student_columns] for student in students]
    payment_rows = [
        [payment[column] if payment[column] != "" else None for column in payment_columns]
        for payment in payments
    ]
    source_hash = str(metadata["source_sha256"])

    return f"""-- ScholarAIMS Batch-2025 Excel reconciliation package
-- Source SHA-256: {source_hash}
-- Safe scope: staging and reconciliation tables only.
-- This file DOES NOT modify students, admissions, invoices, payments, ledgers,
-- fee_legacy_year_balances, or fee_legacy_installments.

SET NAMES utf8mb4;

DROP TABLE IF EXISTS `stg_batch_2025_reconciliation`;
DROP TABLE IF EXISTS `stg_batch_2025_match`;
DROP TABLE IF EXISTS `stg_batch_2025_candidates`;
DROP TABLE IF EXISTS `stg_batch_2025_payments`;
DROP TABLE IF EXISTS `stg_batch_2025_students`;

CREATE TABLE `stg_batch_2025_students` (
  `source_record_index` INT UNSIGNED NOT NULL,
  `source_sno` INT UNSIGNED NOT NULL,
  `source_row` INT UNSIGNED NOT NULL,
  `student_name` VARCHAR(191) NOT NULL,
  `father_name` VARCHAR(191) NOT NULL,
  `roll_no` VARCHAR(64) NOT NULL,
  `year1_fee` DECIMAL(12,2) NOT NULL,
  `year1_paid` DECIMAL(12,2) NOT NULL,
  `year1_balance` DECIMAL(12,2) NOT NULL,
  `year2_fee` DECIMAL(12,2) NOT NULL,
  `year2_paid` DECIMAL(12,2) NOT NULL,
  `year2_balance` DECIMAL(12,2) NOT NULL,
  `year3_fee` DECIMAL(12,2) NOT NULL,
  `year3_paid` DECIMAL(12,2) NOT NULL,
  `year3_balance` DECIMAL(12,2) NOT NULL,
  `total_balance` DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (`source_record_index`),
  KEY `idx_stg_batch_2025_roll` (`roll_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `stg_batch_2025_payments` (
  `source_record_index` INT UNSIGNED NOT NULL,
  `roll_no` VARCHAR(64) NOT NULL,
  `academic_year_no` TINYINT UNSIGNED NOT NULL,
  `payment_sequence` TINYINT UNSIGNED NOT NULL,
  `payment_date` DATE NULL,
  `payment_date_raw` VARCHAR(30) NOT NULL,
  `date_issue` TINYINT(1) NOT NULL DEFAULT 0,
  `voucher_no` VARCHAR(50) NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `source_row` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`source_record_index`, `academic_year_no`, `payment_sequence`),
  KEY `idx_stg_batch_2025_payment_roll` (`roll_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

{insert_sql('stg_batch_2025_students', student_columns, student_rows)}

{insert_sql('stg_batch_2025_payments', payment_columns, payment_rows)}

CREATE TABLE `stg_batch_2025_candidates` (
  `roll_no` VARCHAR(64) NOT NULL,
  `institution_id` INT NOT NULL,
  `student_id` INT NOT NULL,
  `match_source` VARCHAR(40) NOT NULL,
  `priority_no` TINYINT UNSIGNED NOT NULL,
  PRIMARY KEY (`roll_no`, `institution_id`, `student_id`, `match_source`),
  KEY `idx_stg_batch_2025_candidate_student` (`institution_id`, `student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `stg_batch_2025_candidates`
SELECT DISTINCT st.roll_no, y.institution_id, y.student_id, 'legacy_balance', 1
FROM stg_batch_2025_students st
JOIN fee_legacy_year_balances y ON y.legacy_roll_no = st.roll_no;

INSERT IGNORE INTO `stg_batch_2025_candidates`
SELECT DISTINCT st.roll_no, s.institution_id, s.id, 'students_roll_no', 2
FROM stg_batch_2025_students st
JOIN students s ON s.roll_no = st.roll_no;

INSERT IGNORE INTO `stg_batch_2025_candidates`
SELECT DISTINCT st.roll_no, s.institution_id, s.id, 'students_old_roll_no', 3
FROM stg_batch_2025_students st
JOIN students s ON s.old_roll_no = st.roll_no;

INSERT IGNORE INTO `stg_batch_2025_candidates`
SELECT DISTINCT st.roll_no, h.institution_id, h.student_id, 'roll_history_new', 4
FROM stg_batch_2025_students st
JOIN student_admission_roll_history h ON h.new_roll_number = st.roll_no;

INSERT IGNORE INTO `stg_batch_2025_candidates`
SELECT DISTINCT st.roll_no, h.institution_id, h.student_id, 'roll_history_old', 5
FROM stg_batch_2025_students st
JOIN student_admission_roll_history h ON h.old_roll_number = st.roll_no;

CREATE TABLE `stg_batch_2025_match` AS
SELECT
  st.roll_no,
  COUNT(DISTINCT CONCAT(c.institution_id, ':', c.student_id)) AS candidate_count,
  CAST(SUBSTRING_INDEX(GROUP_CONCAT(c.institution_id ORDER BY c.priority_no, c.student_id), ',', 1) AS UNSIGNED) AS institution_id,
  CAST(SUBSTRING_INDEX(GROUP_CONCAT(c.student_id ORDER BY c.priority_no, c.student_id), ',', 1) AS UNSIGNED) AS student_id,
  SUBSTRING_INDEX(GROUP_CONCAT(c.match_source ORDER BY c.priority_no, c.student_id), ',', 1) AS match_source
FROM (SELECT DISTINCT roll_no FROM stg_batch_2025_students) st
LEFT JOIN stg_batch_2025_candidates c ON c.roll_no = st.roll_no
GROUP BY st.roll_no;
ALTER TABLE `stg_batch_2025_match` ADD PRIMARY KEY (`roll_no`);

CREATE TABLE `stg_batch_2025_reconciliation` AS
SELECT
  st.source_record_index,
  st.source_sno,
  st.student_name AS excel_student_name,
  st.father_name AS excel_father_name,
  st.roll_no,
  (SELECT COUNT(*) FROM stg_batch_2025_students d WHERE d.roll_no = st.roll_no) AS excel_roll_count,
  COALESCE(m.candidate_count, 0) AS candidate_count,
  m.institution_id,
  m.student_id,
  m.match_source,
  s.name AS live_student_name,
  s.father_name AS live_father_name,
  sa.status AS latest_admission_status,
  sa.class_name AS latest_class_name,
  st.year1_fee AS excel_year1_fee,
  st.year1_paid AS excel_year1_paid,
  st.year1_balance AS excel_year1_balance,
  y1.annual_ceiling AS live_year1_fee,
  y1.recorded_paid AS live_year1_paid,
  y1.balance_amount AS live_year1_balance,
  st.year2_fee AS excel_year2_fee,
  st.year2_paid AS excel_year2_paid,
  st.year2_balance AS excel_year2_balance,
  y2.annual_ceiling AS live_year2_fee,
  y2.recorded_paid AS live_year2_paid,
  y2.balance_amount AS live_year2_balance,
  st.year3_fee AS excel_year3_fee,
  st.year3_paid AS excel_year3_paid,
  st.year3_balance AS excel_year3_balance,
  y3.annual_ceiling AS live_year3_fee,
  y3.recorded_paid AS live_year3_paid,
  y3.balance_amount AS live_year3_balance,
  st.year1_paid - COALESCE(y1.recorded_paid, 0) AS year1_paid_difference,
  st.year2_paid - COALESCE(y2.recorded_paid, 0) AS year2_paid_difference,
  st.year3_paid - COALESCE(y3.recorded_paid, 0) AS year3_paid_difference,
  CASE
    WHEN (SELECT COUNT(*) FROM stg_batch_2025_students d WHERE d.roll_no = st.roll_no) > 1 THEN 'DUPLICATE_EXCEL_ROLL'
    WHEN COALESCE(m.candidate_count, 0) = 0 THEN 'MISSING_STUDENT'
    WHEN m.candidate_count > 1 THEN 'AMBIGUOUS_STUDENT'
    WHEN sa.status IS NOT NULL AND LOWER(sa.status) <> 'active' THEN CONCAT('STATUS_REVIEW:', UPPER(sa.status))
    WHEN y1.id IS NULL OR y2.id IS NULL OR y3.id IS NULL THEN 'MISSING_LEGACY_YEAR'
    WHEN st.year1_fee <> y1.annual_ceiling OR st.year1_paid <> y1.recorded_paid OR st.year1_balance <> y1.balance_amount
      OR st.year2_fee <> y2.annual_ceiling OR st.year2_paid <> y2.recorded_paid OR st.year2_balance <> y2.balance_amount
      OR st.year3_fee <> y3.annual_ceiling OR st.year3_paid <> y3.recorded_paid OR st.year3_balance <> y3.balance_amount
      THEN 'FEE_DIFFERENCE'
    ELSE 'MATCHED_NO_DIFFERENCE'
  END AS reconciliation_status
FROM stg_batch_2025_students st
LEFT JOIN stg_batch_2025_match m ON m.roll_no = st.roll_no
LEFT JOIN students s ON s.id = m.student_id AND s.institution_id = m.institution_id
LEFT JOIN student_admissions sa ON sa.id = (
  SELECT MAX(sa2.id) FROM student_admissions sa2
  WHERE sa2.student_id = m.student_id AND sa2.institution_id = m.institution_id
)
LEFT JOIN fee_legacy_year_balances y1 ON y1.id = (
  SELECT MAX(x1.id) FROM fee_legacy_year_balances x1
  WHERE x1.student_id = m.student_id AND x1.institution_id = m.institution_id AND x1.academic_year_no = 1
)
LEFT JOIN fee_legacy_year_balances y2 ON y2.id = (
  SELECT MAX(x2.id) FROM fee_legacy_year_balances x2
  WHERE x2.student_id = m.student_id AND x2.institution_id = m.institution_id AND x2.academic_year_no = 2
)
LEFT JOIN fee_legacy_year_balances y3 ON y3.id = (
  SELECT MAX(x3.id) FROM fee_legacy_year_balances x3
  WHERE x3.student_id = m.student_id AND x3.institution_id = m.institution_id AND x3.academic_year_no = 3
);

ALTER TABLE `stg_batch_2025_reconciliation`
  ADD PRIMARY KEY (`source_record_index`),
  ADD KEY `idx_stg_batch_2025_recon_status` (`reconciliation_status`),
  ADD KEY `idx_stg_batch_2025_recon_student` (`institution_id`, `student_id`);

-- Result 1: proof that only staging tables were populated.
SELECT
  (SELECT COUNT(*) FROM stg_batch_2025_students) AS excel_students,
  (SELECT COUNT(*) FROM stg_batch_2025_payments) AS excel_payment_entries,
  (SELECT COUNT(*) FROM stg_batch_2025_payments WHERE date_issue = 1) AS invalid_payment_dates,
  (SELECT COUNT(*) FROM stg_batch_2025_reconciliation) AS reconciled_rows;

-- Result 2: review queue summary.
SELECT reconciliation_status, COUNT(*) AS students
FROM stg_batch_2025_reconciliation
GROUP BY reconciliation_status
ORDER BY reconciliation_status;

-- Result 3: Excel totals compared with the latest matched legacy evidence.
SELECT
  SUM(excel_year1_fee) AS excel_year1_fee,
  SUM(excel_year1_paid) AS excel_year1_paid,
  SUM(live_year1_paid) AS live_year1_paid,
  SUM(year1_paid_difference) AS year1_paid_difference,
  SUM(excel_year2_fee) AS excel_year2_fee,
  SUM(excel_year2_paid) AS excel_year2_paid,
  SUM(live_year2_paid) AS live_year2_paid,
  SUM(year2_paid_difference) AS year2_paid_difference,
  SUM(excel_year3_fee) AS excel_year3_fee,
  SUM(excel_year3_paid) AS excel_year3_paid,
  SUM(live_year3_paid) AS live_year3_paid,
  SUM(year3_paid_difference) AS year3_paid_difference
FROM stg_batch_2025_reconciliation;

-- Result 4: only records requiring a decision.
SELECT *
FROM stg_batch_2025_reconciliation
WHERE reconciliation_status <> 'MATCHED_NO_DIFFERENCE'
ORDER BY reconciliation_status, roll_no, source_record_index;

-- Result 5: every normalized payment imported from the reliable Excel sheet.
SELECT * FROM stg_batch_2025_payments
ORDER BY source_record_index, academic_year_no, payment_sequence;
"""


def main() -> int:
    if len(sys.argv) != 3:
        print("Usage: prepare_batch_2025_reconciliation.py INPUT.xlsx OUTPUT_DIR", file=sys.stderr)
        return 2
    source = Path(sys.argv[1]).resolve()
    output_dir = Path(sys.argv[2]).resolve()
    output_dir.mkdir(parents=True, exist_ok=True)
    students, payments, metadata = parse_workbook(source)

    student_columns = [
        "source_record_index", "source_sno", "source_row", "student_name", "father_name", "roll_no",
        "year1_fee", "year1_paid", "year1_balance", "year2_fee", "year2_paid", "year2_balance",
        "year3_fee", "year3_paid", "year3_balance", "total_balance",
    ]
    payment_columns = [
        "source_record_index", "roll_no", "academic_year_no", "payment_sequence",
        "payment_date", "payment_date_raw", "date_issue", "voucher_no", "amount", "source_row",
    ]
    write_csv(output_dir / "batch_2025_students.csv", student_columns, students)
    write_csv(output_dir / "batch_2025_payments.csv", payment_columns, payments)
    (output_dir / "batch_2025_reconciliation.sql").write_text(
        build_sql(students, payments, metadata), encoding="utf-8", newline="\n"
    )
    (output_dir / "manifest.json").write_text(
        json.dumps(metadata, indent=2, ensure_ascii=False) + "\n", encoding="utf-8"
    )
    readme = f"""ScholarAIMS Batch-2025 reconciliation package

Fastest safe method
1. Open phpMyAdmin and select database u350652960_portal.
2. Open Import.
3. Choose batch_2025_reconciliation.sql.
4. Keep the default SQL format and click Import.
5. Open table stg_batch_2025_reconciliation and filter reconciliation_status.

This package creates only stg_batch_2025_* tables. It does not update students,
admissions, invoices, payments, ledgers, or legacy fee evidence tables.

Source sheet used: {SOURCE_SHEET}
Students: {metadata['student_count']}
Normalized payment entries: {metadata['payment_count']}
Invalid payment dates requiring review: {metadata['invalid_payment_date_count']}
Duplicate roll number: {', '.join(metadata['duplicate_roll_numbers'])}

Supporting sheet handled safely
Sheet1 contains {metadata['supporting_sheet1_rows']} Year-2 payment rows totaling
PKR {metadata['supporting_sheet1_amount']}. The same payments are already assigned to
students in {SOURCE_SHEET}, so Sheet1 is not imported separately (that would double count them).

After reviewing the reconciliation table, the final live apply script can be generated
for matched active students only.
"""
    (output_dir / "README.txt").write_text(readme, encoding="utf-8", newline="\n")
    print(json.dumps(metadata, indent=2, ensure_ascii=False))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
