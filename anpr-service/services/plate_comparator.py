"""Plate normalization, manual verification, and error analysis.

Normalizes actual and recognized plate strings for comparison without
mutating the original recognition output.
"""

from __future__ import annotations

import re
from difflib import SequenceMatcher
from typing import Any, Dict, List, Optional, Tuple

NON_ALNUM_RE = re.compile(r"[^A-Z0-9]")

# Known visually similar character pairs frequently confused in ANPR/OCR
SIMILAR_CHAR_PAIRS = {
    frozenset({"0", "O"}),
    frozenset({"0", "D"}),
    frozenset({"0", "Q"}),
    frozenset({"1", "I"}),
    frozenset({"1", "L"}),
    frozenset({"1", "T"}),
    frozenset({"2", "Z"}),
    frozenset({"5", "S"}),
    frozenset({"6", "G"}),
    frozenset({"8", "B"}),
    frozenset({"7", "T"}),
    frozenset({"U", "V"}),
    frozenset({"M", "N"}),
    frozenset({"C", "G"}),
    frozenset({"K", "X"}),
}

RESULT_EXACT = "EXACT MATCH"
RESULT_PARTIAL = "PARTIAL MATCH"
RESULT_INCORRECT = "INCORRECT"
RESULT_NOT_DETECTED = "NOT DETECTED"
RESULT_UNVERIFIED = "UNVERIFIED"


def normalize_plate(value: Optional[str]) -> str:
    """Normalize a plate number for comparison.

    Rules:
    - Convert to uppercase.
    - Remove spaces.
    - Remove hyphens and all other non-alphanumeric characters.

    Returns a new string; never modifies caller data in place.
    """
    if not value:
        return ""
    return NON_ALNUM_RE.sub("", str(value).upper())


def find_character_confusions(actual_norm: str, recognized_norm: str) -> List[Dict[str, Any]]:
    """Identify character-level substitutions between actual and recognized plates."""
    if not actual_norm or not recognized_norm or actual_norm == recognized_norm:
        return []

    matcher = SequenceMatcher(None, actual_norm, recognized_norm)
    confusions: List[Dict[str, Any]] = []
    for tag, i1, i2, j1, j2 in matcher.get_opcodes():
        if tag == "replace":
            a_seg = actual_norm[i1:i2]
            r_seg = recognized_norm[j1:j2]
            if len(a_seg) == len(r_seg):
                for idx, (ac, rc) in enumerate(zip(a_seg, r_seg)):
                    confusions.append(
                        {
                            "position": i1 + idx,
                            "expected": ac,
                            "recognized": rc,
                            "visually_similar": frozenset({ac, rc}) in SIMILAR_CHAR_PAIRS,
                            "type": "substitution",
                        }
                    )
            else:
                confusions.append(
                    {
                        "position": i1,
                        "expected": a_seg,
                        "recognized": r_seg,
                        "visually_similar": False,
                        "type": "substitution",
                    }
                )
        elif tag == "delete":
            confusions.append(
                {
                    "position": i1,
                    "expected": actual_norm[i1:i2],
                    "recognized": "",
                    "visually_similar": False,
                    "type": "missing_char",
                }
            )
        elif tag == "insert":
            confusions.append(
                {
                    "position": i1,
                    "expected": "",
                    "recognized": recognized_norm[j1:j2],
                    "visually_similar": False,
                    "type": "extra_char",
                }
            )
    return confusions


def compare_plates(
    actual_plate: Optional[str],
    recognized_plate: Optional[str],
    detected: bool,
    candidates: Optional[List[Dict[str, Any]]] = None,
) -> Dict[str, Any]:
    """Compare actual plate number against OpenALPR recognized output.

    Classification:
    - NOT DETECTED: OpenALPR did not detect a plate.
    - UNVERIFIED: Plate detected, but user has not entered an actual plate yet.
    - EXACT MATCH: Normalized actual == normalized recognized.
    - PARTIAL MATCH: Not exact, but normalized similarity >= 0.50 or substantial
      contiguous overlap (>= 3 chars and >= 50% of shorter plate).
    - INCORRECT: Plate detected and actual provided, but below partial match threshold.
    """
    actual_clean = (actual_plate or "").strip()
    actual_norm = normalize_plate(actual_clean)
    recognized_norm = normalize_plate(recognized_plate)

    if not detected or not recognized_norm:
        return {
            "status": RESULT_NOT_DETECTED,
            "actual_normalized": actual_norm,
            "recognized_normalized": recognized_norm,
            "similarity": 0.0,
            "matched_in_top_candidates": False,
            "matched_candidate_rank": None,
            "character_confusions": [],
        }

    if not actual_norm:
        return {
            "status": RESULT_UNVERIFIED,
            "actual_normalized": "",
            "recognized_normalized": recognized_norm,
            "similarity": None,
            "matched_in_top_candidates": False,
            "matched_candidate_rank": None,
            "character_confusions": [],
        }

    # Check if actual plate appears in top-N candidates
    matched_rank: Optional[int] = None
    if candidates:
        for idx, cand in enumerate(candidates, start=1):
            cand_plate = cand.get("plate") if isinstance(cand, dict) else getattr(cand, "plate", None)
            if normalize_plate(cand_plate) == actual_norm:
                matched_rank = idx
                break

    if actual_norm == recognized_norm:
        return {
            "status": RESULT_EXACT,
            "actual_normalized": actual_norm,
            "recognized_normalized": recognized_norm,
            "similarity": 1.0,
            "matched_in_top_candidates": True,
            "matched_candidate_rank": 1,
            "character_confusions": [],
        }

    similarity = round(SequenceMatcher(None, actual_norm, recognized_norm).ratio(), 4)
    longest = SequenceMatcher(None, actual_norm, recognized_norm).find_longest_match(
        0, len(actual_norm), 0, len(recognized_norm)
    )
    min_len = min(len(actual_norm), len(recognized_norm))
    substantial_overlap = longest.size >= 3 and min_len > 0 and (longest.size / min_len) >= 0.5

    if similarity >= 0.5 or substantial_overlap:
        status = RESULT_PARTIAL
    else:
        status = RESULT_INCORRECT

    confusions = find_character_confusions(actual_norm, recognized_norm)

    return {
        "status": status,
        "actual_normalized": actual_norm,
        "recognized_normalized": recognized_norm,
        "similarity": similarity,
        "matched_in_top_candidates": matched_rank is not None,
        "matched_candidate_rank": matched_rank,
        "character_confusions": confusions,
    }
