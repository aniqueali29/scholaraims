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


SOURCE_SHEET = "Batch 2024 Datewise (My) (F)"
EXPECTED_STUDENTS = 722
EXPECTED_FEE = Decimal("16431900.00")
EXPECTED_PAID = Decimal("4369950.00")
EXPECTED_BALANCE = Decimal("12061950.00")
EXPECTED_PAYMENTS = 225


def clean(value: object) -> str:
    return "" if value is None else " ".join(str(value).strip().split())


def money(value: object) -> Decimal:
    if value in (None, ""):
        return Decimal("0.00")
    return Decimal(str(value)).quantize(Decimal("0.01"), rounding=ROUND_HALF_UP)


def voucher(value: object) -> str:
    if value in (None, ""):
        return ""
    if isinstance(value, float) and value.is_integer():
        return str(int(value))
    return clean(value)


def payment_date(value: object) -> tuple[str, bool]:
    if isinstance(value, (date, datetime)):
        return value.strftime("%Y-%m-%d"), False
    raw = clean(value)
    if raw == "20/112026":
        return "2026-11-20", True
    for fmt in ("%d/%m/%Y", "%Y-%m-%d", "%d-%m-%Y"):
        try:
            return datetime.strptime(raw, fmt).strftime("%Y-%m-%d"), False
        except ValueError:
            pass
    return "", False


def write_csv(path: Path, columns: list[str], rows: list[dict[str, object]]) -> None:
    with path.open("w", encoding="utf-8-sig", newline="") as handle:
        writer = csv.DictWriter(handle, fieldnames=columns)
        writer.writeheader()
        writer.writerows(rows)


def main() -> int:
    if len(sys.argv) != 3:
        print("Usage: prepare_batch_2024_third_year.py INPUT.xlsx OUTPUT_DIR", file=sys.stderr)
        return 2
    source = Path(sys.argv[1]).resolve()
    output = Path(sys.argv[2]).resolve()
    workbook = openpyxl.load_workbook(source, data_only=True, read_only=True)
    if SOURCE_SHEET not in workbook.sheetnames:
        raise RuntimeError(f"Missing required sheet: {SOURCE_SHEET}")
    rows = list(workbook[SOURCE_SHEET].iter_rows(values_only=True))
    starts = [
        row_no
        for row_no in range(4, len(rows) + 1)
        if rows[row_no - 1][0] not in (None, "") and clean(rows[row_no - 1][7])
    ]
    if len(starts) != EXPECTED_STUDENTS or any(b - a != 4 for a, b in zip(starts, starts[1:])):
        raise RuntimeError(f"Unexpected student block layout: {len(starts)} starts")

    students: list[dict[str, object]] = []
    payments: list[dict[str, object]] = []
    for index, start in enumerate(starts, 1):
        first = rows[start - 1]
        roll_no = clean(first[7]).upper()
        fee = money(first[18])
        paid = Decimal("0.00")
        sequence = 0
        for row_no in range(start, start + 4):
            row = rows[row_no - 1]
            amount = money(row[21])
            if amount <= 0:
                continue
            sequence += 1
            normalized_date, corrected = payment_date(row[19])
            voucher_no = voucher(row[20])
            if not normalized_date or not voucher_no:
                raise RuntimeError(f"Unresolved Year-3 receipt at row {row_no}")
            paid += amount
            payments.append({
                "source_record_index": index,
                "roll_no": roll_no,
                "payment_sequence": sequence,
                "payment_date": normalized_date,
                "payment_date_raw": clean(row[19]),
                "date_corrected": int(corrected),
                "voucher_no": voucher_no,
                "amount": amount,
                "source_row": row_no,
            })
        balance = (fee - paid).quantize(Decimal("0.01"))
        if balance != money(first[22]):
            raise RuntimeError(f"Year-3 balance mismatch for {roll_no} at row {start}")
        students.append({
            "source_record_index": index,
            "source_sno": int(first[0]),
            "source_row": start,
            "student_name": clean(first[1]),
            "father_name": clean(first[6]),
            "roll_no": roll_no,
            "year3_fee": fee,
            "year3_paid": paid,
            "year3_balance": balance,
        })

    rolls = Counter(row["roll_no"] for row in students)
    vouchers = Counter(row["voucher_no"].casefold() for row in payments)
    duplicates = [roll for roll, count in rolls.items() if count > 1]
    duplicate_vouchers = [number for number, count in vouchers.items() if count > 1]
    totals = {
        "fee": sum((row["year3_fee"] for row in students), Decimal("0.00")),
        "paid": sum((row["year3_paid"] for row in students), Decimal("0.00")),
        "balance": sum((row["year3_balance"] for row in students), Decimal("0.00")),
    }
    if duplicates or duplicate_vouchers:
        raise RuntimeError(f"Duplicate rolls/vouchers: {duplicates} / {duplicate_vouchers}")
    if (totals["fee"], totals["paid"], totals["balance"], len(payments)) != (
        EXPECTED_FEE, EXPECTED_PAID, EXPECTED_BALANCE, EXPECTED_PAYMENTS
    ):
        raise RuntimeError(f"Control totals failed: {totals}, payments={len(payments)}")

    output.mkdir(parents=True, exist_ok=True)
    write_csv(output / "batch_2024_students.csv", list(students[0]), students)
    write_csv(output / "batch_2024_year3_payments.csv", list(payments[0]), payments)
    manifest = {
        "source_sha256": hashlib.sha256(source.read_bytes()).hexdigest(),
        "source_sheet": SOURCE_SHEET,
        "student_count": len(students),
        "payment_count": len(payments),
        "year3_fee": format(totals["fee"], "f"),
        "year3_paid": format(totals["paid"], "f"),
        "year3_balance": format(totals["balance"], "f"),
        "normalized_dates": [
            {key: row[key] for key in ("roll_no", "source_row", "payment_date_raw", "payment_date", "voucher_no")}
            for row in payments if row["date_corrected"]
        ],
    }
    (output / "manifest.json").write_text(json.dumps(manifest, indent=2) + "\n", encoding="utf-8")
    print(json.dumps(manifest, indent=2))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
