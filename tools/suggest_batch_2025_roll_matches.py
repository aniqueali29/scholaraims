from __future__ import annotations

import csv
import re
import sys
from difflib import SequenceMatcher
from pathlib import Path


def read_csv(path: Path) -> list[dict[str, str]]:
    with path.open("r", encoding="utf-8-sig", newline="") as handle:
        return list(csv.DictReader(handle))


def normalize(value: str) -> str:
    return re.sub(r"[^A-Z0-9]", "", (value or "").upper())


def similarity(left: str, right: str) -> float:
    left_norm, right_norm = normalize(left), normalize(right)
    if not left_norm or not right_norm:
        return 0.0
    return SequenceMatcher(None, left_norm, right_norm).ratio()


def roll_parts(value: str) -> tuple[str, str, str, str]:
    parts = (value or "").upper().split("-")
    if len(parts) < 6:
        return "", "", "", ""
    return parts[2], parts[3], parts[4], parts[5]


def roll_similarity(left: str, right: str) -> float:
    lp, rp = roll_parts(left), roll_parts(right)
    weights = (0.45, 0.20, 0.15, 0.20)
    return sum(weight for weight, a, b in zip(weights, lp, rp) if a and a == b)


def amount_similarity(excel: dict[str, str], live: dict[str, str]) -> float:
    excel_paid = [float(excel.get(f"excel_year{year}_paid") or 0) for year in (1, 2, 3)]
    live_paid = [float(live.get(f"year{year}_paid") or 0) for year in (1, 2, 3)]
    difference = sum(abs(a - b) for a, b in zip(excel_paid, live_paid))
    scale = max(sum(excel_paid), sum(live_paid), 1.0)
    return max(0.0, 1.0 - difference / scale)


def score(excel: dict[str, str], live: dict[str, str]) -> tuple[float, float, float, float, float]:
    name = similarity(excel.get("excel_student_name", ""), live.get("student_name", ""))
    father = similarity(excel.get("excel_father_name", ""), live.get("father_name", ""))
    roll = roll_similarity(excel.get("roll_no", ""), live.get("legacy_roll_no", ""))
    amount = amount_similarity(excel, live)
    total = 0.45 * name + 0.30 * father + 0.15 * roll + 0.10 * amount
    return total, name, father, roll, amount


def main() -> int:
    if len(sys.argv) != 4:
        print("Usage: suggest_batch_2025_roll_matches.py RECON.csv LIVE_ONLY.csv OUTPUT.csv", file=sys.stderr)
        return 2
    reconciliation = read_csv(Path(sys.argv[1]))
    live_only = read_csv(Path(sys.argv[2]))
    excel_unmatched = [row for row in reconciliation if row.get("reconciliation_status") == "MISSING_STUDENT"]
    suggestions: list[dict[str, str]] = []

    for excel in excel_unmatched:
        ranked = []
        for live in live_only:
            total, name, father, roll, amount = score(excel, live)
            ranked.append((total, name, father, roll, amount, live))
        ranked.sort(key=lambda item: item[0], reverse=True)
        margin = ranked[0][0] - ranked[1][0] if len(ranked) > 1 else ranked[0][0]
        for rank, (total, name, father, roll, amount, live) in enumerate(ranked[:3], 1):
            confidence = "LOW"
            if rank == 1 and total >= 0.88 and margin >= 0.08:
                confidence = "HIGH"
            elif rank == 1 and total >= 0.75 and margin >= 0.05:
                confidence = "MEDIUM"
            suggestions.append(
                {
                    "excel_roll_no": excel.get("roll_no", ""),
                    "excel_student_name": excel.get("excel_student_name", ""),
                    "excel_father_name": excel.get("excel_father_name", ""),
                    "candidate_rank": str(rank),
                    "candidate_live_roll_no": live.get("legacy_roll_no", ""),
                    "candidate_student_id": live.get("student_id", ""),
                    "candidate_student_name": live.get("student_name", ""),
                    "candidate_father_name": live.get("father_name", ""),
                    "candidate_admission_status": live.get("latest_admission_status", ""),
                    "match_score": f"{total:.4f}",
                    "top_score_margin": f"{margin:.4f}" if rank == 1 else "",
                    "name_score": f"{name:.4f}",
                    "father_score": f"{father:.4f}",
                    "roll_structure_score": f"{roll:.4f}",
                    "fee_history_score": f"{amount:.4f}",
                    "confidence": confidence,
                    "decision": "REVIEW",
                }
            )

    output = Path(sys.argv[3])
    output.parent.mkdir(parents=True, exist_ok=True)
    with output.open("w", encoding="utf-8-sig", newline="") as handle:
        writer = csv.DictWriter(handle, fieldnames=list(suggestions[0]))
        writer.writeheader()
        writer.writerows(suggestions)

    top = [row for row in suggestions if row["candidate_rank"] == "1"]
    counts = {level: sum(row["confidence"] == level for row in top) for level in ("HIGH", "MEDIUM", "LOW")}
    print(f"Excel unmatched: {len(excel_unmatched)}")
    print(f"Live-only candidates: {len(live_only)}")
    print(f"Top suggestions: {counts}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
