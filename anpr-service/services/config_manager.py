"""Configuration management for SmartPark ANPR Testing Lab (PaddleOCR / RapidOCR ONNX)."""

from __future__ import annotations

import copy
import json
import re
from pathlib import Path
from typing import Any, Dict

DEFAULT_CONFIG: Dict[str, Any] = {
    "engine": "paddleocr",
    "paddleocr": {
        "mode": "tz",
        "top_n": 5,
        "min_confidence": 80,
    },
    "upload": {
        "max_file_size_mb": 15,
        "allowed_extensions": ["jpg", "jpeg", "png", "bmp"],
    },
}

MODE_PATTERN = re.compile(r"^[a-zA-Z0-9_-]{2,16}$")


class ConfigManager:
    """Thread-safe local JSON configuration loader and updater."""

    def __init__(self, config_path: str | Path) -> None:
        self.config_path = Path(config_path)
        self._ensure_exists()

    def _ensure_exists(self) -> None:
        if not self.config_path.exists():
            self.config_path.parent.mkdir(parents=True, exist_ok=True)
            self._write(DEFAULT_CONFIG)

    def _write(self, data: Dict[str, Any]) -> None:
        with self.config_path.open("w", encoding="utf-8") as fh:
            json.dump(data, fh, indent=2)

    def load(self) -> Dict[str, Any]:
        """Load configuration merged with defaults."""
        merged = copy.deepcopy(DEFAULT_CONFIG)
        if self.config_path.exists():
            try:
                with self.config_path.open("r", encoding="utf-8") as fh:
                    stored = json.load(fh)
                if isinstance(stored, dict):
                    self._deep_merge(merged, stored)
            except (json.JSONDecodeError, OSError):
                pass
        return merged

    def update_paddleocr(self, updates: Dict[str, Any]) -> Dict[str, Any]:
        """Validate and update PaddleOCR recognition settings."""
        config = self.load()
        ocr = config["paddleocr"]

        if "mode" in updates:
            mode = str(updates["mode"]).strip().lower()
            if not MODE_PATTERN.match(mode):
                raise ValueError("Recognition mode must be 2-16 alphanumeric characters (e.g., 'tz').")
            ocr["mode"] = mode

        if "top_n" in updates:
            try:
                top_n = int(updates["top_n"])
            except (TypeError, ValueError) as exc:
                raise ValueError("top_n must be an integer.") from exc
            if not 1 <= top_n <= 20:
                raise ValueError("top_n must be between 1 and 20.")
            ocr["top_n"] = top_n

        if "min_confidence" in updates:
            try:
                min_conf = int(updates["min_confidence"])
            except (TypeError, ValueError) as exc:
                raise ValueError("min_confidence must be an integer.") from exc
            if not 10 <= min_conf <= 100:
                raise ValueError("min_confidence must be between 10 and 100.")
            ocr["min_confidence"] = min_conf

        self._write(config)
        return config

    @staticmethod
    def _deep_merge(target: Dict[str, Any], source: Dict[str, Any]) -> None:
        for key, value in source.items():
            if isinstance(value, dict) and isinstance(target.get(key), dict):
                ConfigManager._deep_merge(target[key], value)
            else:
                target[key] = value
