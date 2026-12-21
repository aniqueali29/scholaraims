from __future__ import annotations

import csv
import json
import re
import sys
from collections import defaultdict
from datetime import date, datetime
from decimal import Decimal
from pathlib import Path

import openpyxl


def text(value: object) -> str:
    return "" if value is None else " ".join(str(value).strip().split())


def money(value: object) -> Decimal:
    return Decimal(str(value or 0)).quantize(Decimal("0.01"))


def date_value(value: object) -> str:
    if isinstance(value, (date, datetime)):
        return value.strftime("%Y-%m-%d")
    raw = text(value)
    if raw == "20/112026":
        return "2026-11-20"
    for fmt in ("%d/%m/%Y", "%m/%d/%Y", "%Y-%m-%d", "%d-%m-%Y"):
        try:
            return datetime.strptime(raw, fmt).strftime("%Y-%m-%d")
        except ValueError:
            pass
    return ""


def voucher(value: object) -> str:
    if value in (None, ""):
        return ""
    if isinstance(value, float) and value.is_integer():
        return str(int(value))
    return text(value)


def ref_key(value: object) -> str:
    parts = re.findall(r"[A-Z]+|\d+", text(value).upper())
    return "-".join(str(int(part)) if part.isdigit() else part for part in parts)


def ref_matches(live: object, expected: object) -> bool:
    live_key, expected_key = ref_key(live), ref_key(expected)
    return bool(expected_key) and (live_key == expected_key or live_key.endswith("-" + expected_key))


def read_mapping(path: Path) -> dict[int, int]:
    with path.open(encoding="utf-8-sig", newline="") as handle:
        return {
            int(row["source_record_index"]): int(row["student_id"])
            for row in csv.DictReader(handle)
            if int(row.get("candidate_count", "1")) == 1
        }


def parse_batch_2024(path: Path, mapping: dict[int, int]) -> tuple[list[dict], list[dict]]:
    sheet = openpyxl.load_workbook(path, data_only=True, read_only=True)["Batch 2024 Datewise (My) (F)"]
    rows = list(sheet.iter_rows(values_only=True))
    starts = [row for row in range(4, len(rows) + 1) if rows[row - 1][0] not in (None, "") and text(rows[row - 1][7])]
    specs = {1: (8, 9, 10, 11, 12), 2: (13, 14, 15, 16, 17), 3: (18, 19, 20, 21, 22)}
    students, payments = [], []
    for index, start in enumerate(starts, 1):
        if index not in mapping:
            continue
        first = rows[start - 1]
        for year, (fee_col, date_col, voucher_col, amount_col, balance_col) in specs.items():
            fee = money(first[fee_col])
            paid = Decimal("0.00")
            sequence = 0
            for row_no in range(start, start + 4):
                row = rows[row_no - 1]
                amount = money(row[amount_col])
                if amount <= 0:
                    continue
                sequence += 1
                paid += amount
                payments.append({
                    "cohort": "B24Y3", "student_id": mapping[index], "source_index": index,
                    "academic_year_no": year, "sequence": sequence, "date": date_value(row[date_col]),
                    "date_raw": text(row[date_col]), "voucher": voucher(row[voucher_col]),
                    "amount": amount, "source_row": row_no,
                })
            students.append({
                "cohort": "B24Y3", "student_id": mapping[index], "source_index": index,
                "academic_year_no": year, "fee": fee, "paid": paid,
                "balance": money(first[balance_col]), "source_row": start,
            })
    return students, payments


def parse_batch_2025(students_path: Path, payments_path: Path, mapping: dict[int, int]) -> tuple[list[dict], list[dict]]:
    students, payments = [], []
    with students_path.open(encoding="utf-8-sig", newline="") as handle:
        for row in csv.DictReader(handle):
            index = int(row["source_record_index"])
            if index not in mapping:
                continue
            for year in (1, 2):
                students.append({
                    "cohort": "B25Y2", "student_id": mapping[index], "source_index": index,
                    "academic_year_no": year, "fee": money(row[f"year{year}_fee"]),
                    "paid": money(row[f"year{year}_paid"]), "balance": money(row[f"year{year}_balance"]),
                    "source_row": int(row["source_row"]),
                })
    with payments_path.open(encoding="utf-8-sig", newline="") as handle:
        for row in csv.DictReader(handle):
            index, year = int(row["source_record_index"]), int(row["academic_year_no"])
            if index not in mapping or year not in (1, 2):
                continue
            payments.append({
                "cohort": "B25Y2", "student_id": mapping[index], "source_index": index,
                "academic_year_no": year, "sequence": int(row["payment_sequence"]),
                "date": row["payment_date"], "date_raw": row["payment_date_raw"],
                "voucher": row["voucher_no"], "amount": money(row["amount"]),
                "source_row": int(row["source_row"]),
            })
    return students, payments


def package_invoice(row: dict, cohort: str, year: int) -> bool:
    title = text(row.get("title"))
    if cohort == "B24Y3" and year == 3:
        return title == "3rd Year Annual Fee (Batch 2024)"
    if cohort == "B25Y2" and year == 2:
        return title == "2nd Year Annual Fee (Batch 2025)"
    ordinal = {1: "1st", 2: "2nd", 3: "3rd"}[year]
    return bool(re.match(rf"^{ordinal}\s+Year\s*-", title, re.I))


def main() -> int:
    if len(sys.argv) != 8:
        print("Usage: reconcile_historical_fee_workbooks.py B24.xlsx B25.xlsx B24_MAP.csv B25_MAP.csv B25_STUDENTS.csv B25_PAYMENTS.csv LIVE.json", file=sys.stderr)
        return 2
    b24, _b25, b24_map, b25_map, b25_students, b25_payments, live_path = map(Path, sys.argv[1:])
    s24, p24 = parse_batch_2024(b24, read_mapping(b24_map))
    s25, p25 = parse_batch_2025(b25_students, b25_payments, read_mapping(b25_map))
    expected_students, expected_payments = s24 + s25, p24 + p25
    live = json.loads(live_path.read_text(encoding="utf-8"))

    invoices_by_key: dict[tuple, list[dict]] = defaultdict(list)
    payments_by_key: dict[tuple, list[dict]] = defaultdict(list)
    for cohort in ("B24Y3", "B25Y2"):
        for row in live["invoices"][cohort]:
            invoices_by_key[(cohort, int(row["student_id"]), int(row["academic_year_no"] or 0))].append(row)
        for row in live["payments"][cohort]:
            payments_by_key[(cohort, int(row["student_id"]), int(row["academic_year_no"] or 0))].append(row)

    fee_differences = []
    for expected in expected_students:
        key = (expected["cohort"], expected["student_id"], expected["academic_year_no"])
        rows = [row for row in invoices_by_key[key] if package_invoice(row, expected["cohort"], expected["academic_year_no"]) and row["status"] not in ("cancelled", "exempted")]
        billed = sum((money(row["total_amount"]) for row in rows), Decimal("0.00"))
        paid = sum((money(row["paid_amount"]) for row in rows), Decimal("0.00"))
        if billed != expected["fee"] or paid != expected["paid"]:
            fee_differences.append({**expected, "live_invoice_ids": [int(row["id"]) for row in rows], "live_fee": billed, "live_paid": paid})

    matched_ids: set[int] = set()
    missing_payments, ambiguous_payments = [], []
    for expected in expected_payments:
        key = (expected["cohort"], expected["student_id"], expected["academic_year_no"])
        candidates = [
            row for row in payments_by_key[key]
            if int(row["id"]) not in matched_ids
            and money(row["amount"]) == expected["amount"]
            and row["payment_date"] == expected["date"]
        ]
        exact = [row for row in candidates if ref_matches(row["transaction_ref"], expected["voucher"])]
        chosen = exact if exact else candidates
        if len(chosen) == 1:
            matched_ids.add(int(chosen[0]["id"]))
        elif not expected["date"] or not expected["voucher"]:
            ambiguous_payments.append({**expected, "reason": "source date or voucher missing", "candidate_ids": [int(row["id"]) for row in chosen]})
        elif len(chosen) == 0:
            missing_payments.append(expected)
        else:
            ambiguous_payments.append({**expected, "reason": "multiple live candidates", "candidate_ids": [int(row["id"]) for row in chosen]})

    def serial(row: dict) -> dict:
        return {key: (format(value, "f") if isinstance(value, Decimal) else value) for key, value in row.items()}

    controls = {}
    for cohort in ("B24Y3", "B25Y2"):
        for year in (1, 2, 3):
            exp = [row for row in expected_payments if row["cohort"] == cohort and row["academic_year_no"] == year]
            if not exp:
                continue
            missing = [row for row in missing_payments if row["cohort"] == cohort and row["academic_year_no"] == year]
            ambiguous = [row for row in ambiguous_payments if row["cohort"] == cohort and row["academic_year_no"] == year]
            controls[f"{cohort}-Y{year}"] = {
                "expected_payments": len(exp), "expected_paid": format(sum((row["amount"] for row in exp), Decimal("0.00")), "f"),
                "missing_payments": len(missing), "missing_paid": format(sum((row["amount"] for row in missing), Decimal("0.00")), "f"),
                "ambiguous_payments": len(ambiguous),
                "fee_differences": sum(1 for row in fee_differences if row["cohort"] == cohort and row["academic_year_no"] == year),
            }
    result = {
        "controls": controls,
        "fee_differences": [serial(row) for row in fee_differences],
        "missing_payments": [serial(row) for row in missing_payments],
        "ambiguous_payments": [serial(row) for row in ambiguous_payments],
    }
    output = live_path.with_name("historical-fee-workbook-reconciliation.json")
    output.write_text(json.dumps(result, indent=2) + "\n", encoding="utf-8")
    print(json.dumps(controls, indent=2))
    print(f"Output: {output}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
