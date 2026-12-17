"""Abstract ANPR Engine interface.

Allows SmartPark ANPR Testing Lab to evaluate OpenALPR now and integrate
additional open-source engines (e.g., PaddleOCR, EasyOCR, YOLO+OCR) later
without rebuilding the application.
"""

from __future__ import annotations

from abc import ABC, abstractmethod
from dataclasses import dataclass, field
from pathlib import Path
from typing import Any, Dict, List, Optional


@dataclass
class PlateCandidate:
    """Single recognition candidate returned by an ANPR engine."""

    plate: str
    confidence: Optional[float]
    matches_template: Optional[bool] = None


@dataclass
class RecognitionOutput:
    """Standardized recognition output across ANPR engines."""

    engine_name: str
    engine_config: Dict[str, Any]
    success: bool
    detected: bool
    recognized_plate: Optional[str] = None
    confidence: Optional[float] = None
    candidates: List[PlateCandidate] = field(default_factory=list)
    processing_time_ms: Optional[float] = None
    engine_reported_time_ms: Optional[float] = None
    plates_count: int = 0
    coordinates: List[Dict[str, int]] = field(default_factory=list)
    raw_output: Optional[Dict[str, Any]] = None
    error: Optional[str] = None
    error_code: Optional[str] = None

    def to_dict(self) -> Dict[str, Any]:
        return {
            "engine_name": self.engine_name,
            "engine_config": self.engine_config,
            "success": self.success,
            "detected": self.detected,
            "recognized_plate": self.recognized_plate,
            "confidence": self.confidence,
            "candidates": [
                {
                    "plate": c.plate,
                    "confidence": c.confidence,
                    "matches_template": c.matches_template,
                }
                for c in self.candidates
            ],
            "processing_time_ms": self.processing_time_ms,
            "engine_reported_time_ms": self.engine_reported_time_ms,
            "plates_count": self.plates_count,
            "coordinates": self.coordinates,
            "error": self.error,
            "error_code": self.error_code,
        }


class BaseANPREngine(ABC):
    """Base contract for any ANPR recognition engine."""

    name: str = "base"

    @abstractmethod
    def check_diagnostics(self) -> Dict[str, Any]:
        """Inspect engine installation, dependencies, and readiness."""

    @abstractmethod
    def recognize(
        self,
        image_path: Path,
        country: Optional[str] = None,
        top_n: Optional[int] = None,
    ) -> RecognitionOutput:
        """Run license plate recognition on a single local image file."""
