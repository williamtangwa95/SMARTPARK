"""Performance statistics and Tanzanian plate error-pattern analytics."""

from __future__ import annotations

from collections import Counter
from typing import Any, Dict, List

from services.plate_comparator import (
    RESULT_EXACT,
    RESULT_INCORRECT,
    RESULT_NOT_DETECTED,
    RESULT_PARTIAL,
    RESULT_UNVERIFIED,
)


def compute_statistics(results: List[Dict[str, Any]]) -> Dict[str, Any]:
    """Compute dashboard metrics, clearly distinguishing detection rate from exact-match accuracy.

    Formulas:
    - Exact Match Accuracy = (Exact Matches / Total Tested Images) * 100
    - Detection Rate = (Images With At Least One Detected Plate / Total Tested Images) * 100
    """
    total_tested = len(results)
    total_detected = sum(1 for r in results if r.get("detected"))

    exact_matches = sum(1 for r in results if r.get("result_status") == RESULT_EXACT)
    partial_matches = sum(1 for r in results if r.get("result_status") == RESULT_PARTIAL)
    incorrect = sum(1 for r in results if r.get("result_status") == RESULT_INCORRECT)
    not_detected = sum(1 for r in results if r.get("result_status") == RESULT_NOT_DETECTED)
    unverified = sum(1 for r in results if r.get("result_status") == RESULT_UNVERIFIED)

    verified_count = exact_matches + partial_matches + incorrect + not_detected

    exact_match_accuracy = (
        round((exact_matches / total_tested) * 100.0, 2) if total_tested > 0 else 0.0
    )
    detection_rate = (
        round((total_detected / total_tested) * 100.0, 2) if total_tested > 0 else 0.0
    )

    times = [
        float(r["processing_time_ms"])
        for r in results
        if isinstance(r.get("processing_time_ms"), (int, float))
    ]
    avg_processing_time_ms = round(sum(times) / len(times), 2) if times else None

    confidences = [
        float(r["confidence"])
        for r in results
        if r.get("detected") and isinstance(r.get("confidence"), (int, float))
    ]
    avg_confidence = round(sum(confidences) / len(confidences), 2) if confidences else None

    top_n_hits = sum(
        1
        for r in results
        if r.get("comparison", {}).get("matched_in_top_candidates") is True
    )
    top_n_hit_rate = (
        round((top_n_hits / total_tested) * 100.0, 2) if total_tested > 0 else 0.0
    )

    # Category breakdown
    category_map: Dict[str, Dict[str, Any]] = {}
    for r in results:
        cat = r.get("category") or "Other vehicles"
        entry = category_map.setdefault(
            cat,
            {
                "category": cat,
                "tested": 0,
                "detected": 0,
                "exact": 0,
                "partial": 0,
                "incorrect": 0,
                "not_detected": 0,
                "unverified": 0,
            },
        )
        entry["tested"] += 1
        if r.get("detected"):
            entry["detected"] += 1
        status = r.get("result_status")
        if status == RESULT_EXACT:
            entry["exact"] += 1
        elif status == RESULT_PARTIAL:
            entry["partial"] += 1
        elif status == RESULT_INCORRECT:
            entry["incorrect"] += 1
        elif status == RESULT_NOT_DETECTED:
            entry["not_detected"] += 1
        elif status == RESULT_UNVERIFIED:
            entry["unverified"] += 1

    category_breakdown = []
    for entry in category_map.values():
        t = entry["tested"]
        entry["detection_rate"] = round((entry["detected"] / t) * 100.0, 2) if t else 0.0
        entry["exact_match_accuracy"] = round((entry["exact"] / t) * 100.0, 2) if t else 0.0
        category_breakdown.append(entry)
    category_breakdown.sort(key=lambda x: x["tested"], reverse=True)

    # Common character confusion analysis
    confusion_counter: Counter[str] = Counter()
    for r in results:
        confusions = r.get("comparison", {}).get("character_confusions") or []
        for c in confusions:
            if c.get("type") == "substitution":
                label = f"{c.get('expected')} → {c.get('recognized')}"
                confusion_counter[label] += 1
            elif c.get("type") == "missing_char":
                label = f"Missed '{c.get('expected')}'"
                confusion_counter[label] += 1
            elif c.get("type") == "extra_char":
                label = f"Inserted '{c.get('recognized')}'"
                confusion_counter[label] += 1

    common_confusions = [
        {"pattern": pattern, "count": count}
        for pattern, count in confusion_counter.most_common(10)
    ]

    return {
        "total_tested": total_tested,
        "total_detected": total_detected,
        "exact_matches": exact_matches,
        "partial_matches": partial_matches,
        "incorrect": incorrect,
        "not_detected": not_detected,
        "unverified": unverified,
        "verified_count": verified_count,
        "exact_match_accuracy": exact_match_accuracy,
        "detection_rate": detection_rate,
        "avg_processing_time_ms": avg_processing_time_ms,
        "avg_confidence": avg_confidence,
        "top_n_hit_rate": top_n_hit_rate,
        "category_breakdown": category_breakdown,
        "common_confusions": common_confusions,
    }
