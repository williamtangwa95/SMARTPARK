"""Local JSON persistence and CSV/JSON export service (no MySQL required)."""

from __future__ import annotations

import csv
import io
import json
import threading
import uuid
from datetime import datetime, timezone
from pathlib import Path
from typing import Any, Dict, List, Optional


class StorageService:
    """Thread-safe local JSON storage for uploaded images and test results."""

    def __init__(self, data_dir: Path) -> None:
        self.data_dir = data_dir
        self.data_dir.mkdir(parents=True, exist_ok=True)
        self.images_file = self.data_dir / "images.json"
        self.results_file = self.data_dir / "test_results.json"
        self._lock = threading.Lock()
        self._init_file(self.images_file)
        self._init_file(self.results_file)

    @staticmethod
    def _init_file(path: Path) -> None:
        if not path.exists():
            path.write_text("[]", encoding="utf-8")

    def _read_list(self, path: Path) -> List[Dict[str, Any]]:
        try:
            data = json.loads(path.read_text(encoding="utf-8"))
            return data if isinstance(data, list) else []
        except (json.JSONDecodeError, OSError):
            return []

    def _write_list(self, path: Path, items: List[Dict[str, Any]]) -> None:
        tmp_path = path.with_suffix(".tmp")
        tmp_path.write_text(json.dumps(items, indent=2), encoding="utf-8")
        tmp_path.replace(path)

    # --- Uploaded images registry ---

    def list_images(self) -> List[Dict[str, Any]]:
        with self._lock:
            return list(reversed(self._read_list(self.images_file)))

    def get_image(self, image_id: str) -> Optional[Dict[str, Any]]:
        with self._lock:
            for item in self._read_list(self.images_file):
                if item.get("id") == image_id:
                    return item
        return None

    def add_image(self, image_record: Dict[str, Any]) -> Dict[str, Any]:
        with self._lock:
            items = self._read_list(self.images_file)
            items.append(image_record)
            self._write_list(self.images_file, items)
        return image_record

    def update_image(self, image_id: str, updates: Dict[str, Any]) -> Optional[Dict[str, Any]]:
        with self._lock:
            items = self._read_list(self.images_file)
            updated = None
            for item in items:
                if item.get("id") == image_id:
                    for key in ("category", "tags", "notes", "actual_plate"):
                        if key in updates:
                            item[key] = updates[key]
                    updated = item
                    break
            if updated is not None:
                self._write_list(self.images_file, items)
            return updated

    def delete_image(self, image_id: str) -> Optional[Dict[str, Any]]:
        with self._lock:
            items = self._read_list(self.images_file)
            removed = None
            kept = []
            for item in items:
                if item.get("id") == image_id and removed is None:
                    removed = item
                else:
                    kept.append(item)
            if removed is not None:
                self._write_list(self.images_file, kept)
            return removed

    # --- Test results history ---

    def list_results(
        self,
        status_filter: Optional[str] = None,
        category_filter: Optional[str] = None,
    ) -> List[Dict[str, Any]]:
        with self._lock:
            items = list(reversed(self._read_list(self.results_file)))

        if status_filter and status_filter.upper() != "ALL":
            sf = status_filter.upper()
            items = [r for r in items if (r.get("result_status") or "").upper() == sf]

        if category_filter and category_filter.upper() != "ALL":
            items = [r for r in items if (r.get("category") or "") == category_filter]

        return items

    def get_result(self, result_id: str) -> Optional[Dict[str, Any]]:
        with self._lock:
            for item in self._read_list(self.results_file):
                if item.get("id") == result_id:
                    return item
        return None

    def add_result(self, result_record: Dict[str, Any]) -> Dict[str, Any]:
        record = dict(result_record)
        record.setdefault("id", uuid.uuid4().hex[:12])
        record.setdefault("tested_at", datetime.now(timezone.utc).isoformat())
        with self._lock:
            items = self._read_list(self.results_file)
            items.append(record)
            self._write_list(self.results_file, items)
        return record

    def update_result(self, result_id: str, updates: Dict[str, Any]) -> Optional[Dict[str, Any]]:
        with self._lock:
            items = self._read_list(self.results_file)
            updated = None
            for item in items:
                if item.get("id") == result_id:
                    item.update(updates)
                    updated = item
                    break
            if updated is not None:
                self._write_list(self.results_file, items)
            return updated

    def delete_result(self, result_id: str) -> bool:
        with self._lock:
            items = self._read_list(self.results_file)
            kept = [i for i in items if i.get("id") != result_id]
            if len(kept) == len(items):
                return False
            self._write_list(self.results_file, kept)
            return True

    def clear_results(self) -> int:
        with self._lock:
            items = self._read_list(self.results_file)
            count = len(items)
            self._write_list(self.results_file, [])
            return count

    # --- Reporting exports ---

    def export_csv(
        self,
        status_filter: Optional[str] = None,
        category_filter: Optional[str] = None,
    ) -> str:
        results = self.list_results(status_filter=status_filter, category_filter=category_filter)
        output = io.StringIO()
        writer = csv.writer(output)
        writer.writerow(
            [
                "Test ID",
                "Tested At (UTC)",
                "Image",
                "Category",
                "Condition Tags",
                "Notes",
                "Engine",
                "Country Config",
                "Actual Plate",
                "Actual (Normalized)",
                "Recognized Plate (Raw)",
                "Recognized (Normalized)",
                "Top 5 Candidates",
                "Confidence (%)",
                "Processing Time (ms)",
                "Result",
                "Similarity",
            ]
        )
        for r in results:
            comp = r.get("comparison") or {}
            cands = "; ".join(
                f"{c.get('plate')} ({c.get('confidence')}%)"
                for c in (r.get("candidates") or [])
            )
            writer.writerow(
                [
                    r.get("id", ""),
                    r.get("tested_at", ""),
                    r.get("original_filename", ""),
                    r.get("category", ""),
                    ", ".join(r.get("tags") or []),
                    r.get("notes", ""),
                    r.get("engine_name", "openalpr"),
                    (r.get("engine_config") or {}).get("country", ""),
                    r.get("actual_plate", ""),
                    comp.get("actual_normalized", ""),
                    r.get("recognized_plate") or "",
                    comp.get("recognized_normalized", ""),
                    cands,
                    r.get("confidence") if r.get("confidence") is not None else "",
                    r.get("processing_time_ms") if r.get("processing_time_ms") is not None else "",
                    r.get("result_status", ""),
                    comp.get("similarity") if comp.get("similarity") is not None else "",
                ]
            )
        return output.getvalue()

    def export_json(
        self,
        status_filter: Optional[str] = None,
        category_filter: Optional[str] = None,
    ) -> str:
        results = self.list_results(status_filter=status_filter, category_filter=category_filter)
        payload = {
            "application": "SmartPark ANPR Testing Lab",
            "exported_at": datetime.now(timezone.utc).isoformat(),
            "count": len(results),
            "results": results,
        }
        return json.dumps(payload, indent=2)
