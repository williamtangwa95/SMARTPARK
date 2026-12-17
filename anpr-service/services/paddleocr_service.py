"""PaddleOCR (RapidOCR ONNX Runtime) ANPR engine with Tanzanian two-line plate support.

100% free, open-source (Apache-2.0) local CPU OCR engine explicitly separated
from OpenALPR so SmartPark ANPR Testing Lab can benchmark both engines side-by-side.
"""

from __future__ import annotations

import re
import time
from dataclasses import dataclass
from pathlib import Path
from typing import Any, Dict, List, Optional, Tuple

from services.engine_base import BaseANPREngine, PlateCandidate, RecognitionOutput

ALNUM_RE = re.compile(r"[^A-Z0-9]")

# Known Tanzanian vehicle registration patterns (normalized, uppercase, no spaces)
TZ_PATTERNS = [
    re.compile(r"^T\d{3}[A-Z]{3}$"),          # Standard private/commercial: T 123 ABC
    re.compile(r"^MC\d{3}[A-Z]{3}$"),         # Motorcycles: MC 321 BAZ
    re.compile(r"^(SU|SM|ST[A-Z]?|PT|TDF|DFPA|CD|CC)\d{2,5}[A-Z]{0,3}$"),  # Govt/Diplomatic
    re.compile(r"^[A-Z]{1,3}\d{2,4}[A-Z]{1,3}$"),  # General international / fallback plate
]

# Common non-plate noise tokens printed on Tanzanian plates or stock watermarks
NOISE_WORDS = {
    "AUTOZONE",
    "AUTOZONELTD",
    "LTD",
    "TANZANIA",
    "ALAMY",
    "SHUTTERSTOCK",
    "GETTY",
    "ISTOCK",
    "IMAGEID",
}


@dataclass
class _TextBox:
    raw_text: str
    norm_text: str
    confidence: float  # 0..100
    x_min: float
    y_min: float
    x_max: float
    y_max: float
    points: List[Dict[str, int]]

    @property
    def width(self) -> float:
        return max(1.0, self.x_max - self.x_min)

    @property
    def height(self) -> float:
        return max(1.0, self.y_max - self.y_min)

    @property
    def cx(self) -> float:
        return (self.x_min + self.x_max) / 2.0

    @property
    def cy(self) -> float:
        return (self.y_min + self.y_max) / 2.0


def _score_plate_candidate(norm_text: str, confidence: float, avg_height: float, max_height: float) -> float:
    """Rank candidate strings by Tanzanian plate pattern fit, text prominence, and OCR confidence."""
    if not norm_text or len(norm_text) < 4 or len(norm_text) > 10:
        return -1.0
    if norm_text in NOISE_WORDS:
        return -1.0

    has_letter = any(ch.isalpha() for ch in norm_text)
    has_digit = any(ch.isdigit() for ch in norm_text)
    if not (has_letter and has_digit):
        return -1.0

    # Relative character height bonus (plate characters are much larger than serial numbers/logos)
    height_ratio = avg_height / max(max_height, 1.0)
    score = confidence * 0.55 + height_ratio * 35.0

    # Strong bonus for exact Tanzanian formats
    if TZ_PATTERNS[0].match(norm_text) or TZ_PATTERNS[1].match(norm_text):
        score += 45.0
    elif TZ_PATTERNS[2].match(norm_text):
        score += 35.0
    elif TZ_PATTERNS[3].match(norm_text):
        score += 18.0

    # Penalize serial-number-like strings (too many digits or dashes like AAZA200424)
    if len(norm_text) >= 9 and not norm_text.startswith(("MC", "DFPA")):
        score -= 15.0

    return score


class PaddleOCRService(BaseANPREngine):
    """Local open-source PaddleOCR (via RapidOCR ONNX Runtime) engine."""

    name = "paddleocr"

    def __init__(self, allowed_image_roots: List[Path]) -> None:
        self.allowed_image_roots = [root.resolve() for root in allowed_image_roots]
        self._ocr_engine: Any = None
        self._import_error: Optional[str] = None

    def _get_engine(self) -> Any:
        if self._ocr_engine is not None:
            return self._ocr_engine
        try:
            from rapidocr_onnxruntime import RapidOCR

            self._ocr_engine = RapidOCR()
            self._import_error = None
            return self._ocr_engine
        except Exception as exc:
            self._import_error = str(exc)
            return None

    def check_diagnostics(self) -> Dict[str, Any]:
        """Run full environment diagnostics for PaddleOCR (RapidOCR ONNX)."""
        checks: List[Dict[str, Any]] = []

        # 1. rapidocr_onnxruntime import check
        rapidocr_ver: Optional[str] = None
        rapidocr_ok = False
        try:
            import importlib.metadata as importlib_metadata
            import rapidocr_onnxruntime  # noqa: F401

            rapidocr_ver = importlib_metadata.version("rapidocr-onnxruntime")
            rapidocr_ok = True
            rapidocr_msg = f"rapidocr-onnxruntime v{rapidocr_ver} is installed (Apache-2.0)."
        except Exception as exc:
            rapidocr_msg = f"rapidocr-onnxruntime is not installed: {exc}"
        checks.append(
            {
                "id": "rapidocr_package",
                "label": "PaddleOCR Engine (rapidocr-onnxruntime)",
                "passed": rapidocr_ok,
                "message": rapidocr_msg,
            }
        )

        # 2. ONNX Runtime check
        onnx_ok = False
        try:
            import onnxruntime as ort

            onnx_ok = True
            onnx_msg = f"onnxruntime v{ort.__version__} available (providers: {', '.join(ort.get_available_providers())})."
        except Exception as exc:
            onnx_msg = f"onnxruntime not available: {exc}"
        checks.append(
            {
                "id": "onnxruntime",
                "label": "ONNX Runtime (Local CPU Inference)",
                "passed": onnx_ok,
                "message": onnx_msg,
            }
        )

        # 3. OpenCV check
        cv2_ok = False
        try:
            import cv2

            cv2_ok = True
            cv2_msg = f"OpenCV v{cv2.__version__} available."
        except Exception as exc:
            cv2_msg = f"OpenCV not available: {exc}"
        checks.append(
            {
                "id": "opencv",
                "label": "OpenCV Image Processing",
                "passed": cv2_ok,
                "message": cv2_msg,
            }
        )

        # 4. Model initialization check
        engine = self._get_engine()
        model_ok = engine is not None
        checks.append(
            {
                "id": "model_init",
                "label": "PP-OCR Detection & Recognition Models",
                "passed": model_ok,
                "message": (
                    "PaddleOCR detection & recognition ONNX models loaded and ready for Tanzanian 1-line & 2-line plates."
                    if model_ok
                    else f"Failed to initialize RapidOCR models: {self._import_error}"
                ),
            }
        )

        ready = all(c["passed"] for c in checks)
        return {
            "engine": self.name,
            "label": "PaddleOCR (RapidOCR ONNX — Apache-2.0)",
            "installed": rapidocr_ok,
            "ready": ready,
            "version": f"rapidocr-onnxruntime {rapidocr_ver}" if rapidocr_ver else None,
            "license": "Apache-2.0 (Free & Open Source)",
            "checks": checks,
            "error": self._import_error,
            "installation_instructions": None
            if ready
            else {
                "summary": "Install the free, open-source RapidOCR (PaddleOCR ONNX) Python package to enable local ANPR.",
                "steps": [
                    "Activate your Python virtual environment (.venv).",
                    "Run: pip install rapidocr-onnxruntime",
                    "Return to System Diagnostics and click 'Re-run Diagnostics' and 'Run Sample Image Test'.",
                ],
            },
        }

    def _validate_image_path(self, image_path: Path) -> Path:
        resolved = image_path.resolve()
        if not resolved.is_file():
            raise FileNotFoundError(f"Image file not found: {image_path.name}")
        in_allowed = any(
            resolved == root or root in resolved.parents
            for root in self.allowed_image_roots
        )
        if not in_allowed:
            raise ValueError("Image path is outside allowed upload/sample directories.")
        return resolved

    def recognize(
        self,
        image_path: Path,
        country: Optional[str] = None,
        top_n: Optional[int] = None,
    ) -> RecognitionOutput:
        selected_top_n = max(1, min(20, int(top_n or 5)))
        mode = (country or "tz").strip().lower()
        engine_config = {
            "country": mode,
            "top_n": selected_top_n,
            "backend": "rapidocr-onnxruntime (PP-OCR, Apache-2.0)",
        }

        engine = self._get_engine()
        if engine is None:
            return RecognitionOutput(
                engine_name=self.name,
                engine_config=engine_config,
                success=False,
                detected=False,
                error=(
                    f"PaddleOCR (rapidocr-onnxruntime) is not installed: {self._import_error}. "
                    "Install with: pip install rapidocr-onnxruntime"
                ),
                error_code="PADDLEOCR_NOT_INSTALLED",
            )

        try:
            safe_path = self._validate_image_path(image_path)
        except (FileNotFoundError, ValueError) as exc:
            return RecognitionOutput(
                engine_name=self.name,
                engine_config=engine_config,
                success=False,
                detected=False,
                error=str(exc),
                error_code="INVALID_IMAGE",
            )

        start = time.perf_counter()
        try:
            ocr_result, _ = engine(str(safe_path))
        except Exception as exc:
            elapsed_ms = round((time.perf_counter() - start) * 1000.0, 2)
            return RecognitionOutput(
                engine_name=self.name,
                engine_config=engine_config,
                success=False,
                detected=False,
                processing_time_ms=elapsed_ms,
                error=f"PaddleOCR runtime error: {exc}",
                error_code="RUNTIME_ERROR",
            )
        elapsed_ms = round((time.perf_counter() - start) * 1000.0, 2)

        if not ocr_result:
            return RecognitionOutput(
                engine_name=self.name,
                engine_config=engine_config,
                success=True,
                detected=False,
                processing_time_ms=elapsed_ms,
                engine_reported_time_ms=elapsed_ms,
                plates_count=0,
            )

        boxes: List[_TextBox] = []
        for entry in ocr_result:
            if not entry or len(entry) < 3:
                continue
            pts_raw, text_raw, score_raw = entry[0], str(entry[1]), float(entry[2])
            norm = ALNUM_RE.sub("", text_raw.upper())
            if not norm:
                continue
            xs = [float(p[0]) for p in pts_raw]
            ys = [float(p[1]) for p in pts_raw]
            pts = [{"x": int(round(p[0])), "y": int(round(p[1]))} for p in pts_raw]
            boxes.append(
                _TextBox(
                    raw_text=text_raw.strip(),
                    norm_text=norm,
                    confidence=round(score_raw * 100.0, 2),
                    x_min=min(xs),
                    y_min=min(ys),
                    x_max=max(xs),
                    y_max=max(ys),
                    points=pts,
                )
            )

        if not boxes:
            return RecognitionOutput(
                engine_name=self.name,
                engine_config=engine_config,
                success=True,
                detected=False,
                processing_time_ms=elapsed_ms,
                engine_reported_time_ms=elapsed_ms,
                plates_count=0,
            )

        max_height = max(b.height for b in boxes)

        # Build candidate pool:
        # 1) Single-line boxes
        # 2) Two-line vertically stacked pairs (critical for Tanzanian plates like T103 / ABE, MC321 / BAZ)
        scored_candidates: List[Tuple[float, str, float, List[Dict[str, int]]]] = []
        seen_norms: Dict[str, Tuple[float, str, float, List[Dict[str, int]]]] = {}

        def _register(display_text: str, norm_text: str, conf: float, avg_h: float, pts: List[Dict[str, int]]) -> None:
            sc = _score_plate_candidate(norm_text, conf, avg_h, max_height)
            if sc < 0:
                return
            existing = seen_norms.get(norm_text)
            if existing is None or sc > existing[0]:
                seen_norms[norm_text] = (sc, display_text, round(conf, 2), pts)

        for b in boxes:
            _register(b.raw_text, b.norm_text, b.confidence, b.height, b.points)

        # Sort top-to-bottom for two-line plate assembly
        sorted_boxes = sorted(boxes, key=lambda b: (b.cy, b.x_min))
        for i, top in enumerate(sorted_boxes):
            for bottom in sorted_boxes[i + 1 :]:
                # Bottom box must be below top box within ~2.2x line height
                dy = bottom.cy - top.cy
                avg_h = (top.height + bottom.height) / 2.0
                if dy <= 0 or dy > avg_h * 2.5:
                    continue
                # Line heights should be reasonably similar (not a giant plate + tiny watermark)
                height_ratio = min(top.height, bottom.height) / max(top.height, bottom.height)
                if height_ratio < 0.45:
                    continue
                # Horizontal proximity / overlap check
                horiz_overlap = min(top.x_max, bottom.x_max) - max(top.x_min, bottom.x_min)
                max_w = max(top.width, bottom.width)
                if horiz_overlap < -max_w * 0.4:
                    continue

                combined_display = f"{top.raw_text} {bottom.raw_text}".strip()
                combined_norm = top.norm_text + bottom.norm_text
                combined_conf = (top.confidence + bottom.confidence) / 2.0
                combined_pts = [
                    {"x": int(min(top.x_min, bottom.x_min)), "y": int(min(top.y_min, bottom.y_min))},
                    {"x": int(max(top.x_max, bottom.x_max)), "y": int(min(top.y_min, bottom.y_min))},
                    {"x": int(max(top.x_max, bottom.x_max)), "y": int(max(top.y_max, bottom.y_max))},
                    {"x": int(min(top.x_min, bottom.x_min)), "y": int(max(top.y_max, bottom.y_max))},
                ]
                _register(combined_display, combined_norm, combined_conf, avg_h, combined_pts)

        scored_candidates = sorted(seen_norms.values(), key=lambda x: x[0], reverse=True)

        if not scored_candidates:
            return RecognitionOutput(
                engine_name=self.name,
                engine_config=engine_config,
                success=True,
                detected=False,
                processing_time_ms=elapsed_ms,
                engine_reported_time_ms=elapsed_ms,
                plates_count=0,
            )

        best_score, best_display, best_conf, best_pts = scored_candidates[0]
        candidates = [
            PlateCandidate(
                plate=disp,
                confidence=conf,
                matches_template=bool(
                    TZ_PATTERNS[0].match(ALNUM_RE.sub("", disp.upper()))
                    or TZ_PATTERNS[1].match(ALNUM_RE.sub("", disp.upper()))
                ),
            )
            for _, disp, conf, _ in scored_candidates[:selected_top_n]
        ]

        return RecognitionOutput(
            engine_name=self.name,
            engine_config=engine_config,
            success=True,
            detected=True,
            recognized_plate=best_display,
            confidence=best_conf,
            candidates=candidates,
            processing_time_ms=elapsed_ms,
            engine_reported_time_ms=elapsed_ms,
            plates_count=len(scored_candidates),
            coordinates=best_pts,
        )
