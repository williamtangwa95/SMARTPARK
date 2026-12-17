"""Image upload, validation, and metadata service."""

from __future__ import annotations

import os
import re
import uuid
from datetime import datetime, timezone
from pathlib import Path
from typing import Any, Dict, List, Optional, Tuple

from PIL import Image, UnidentifiedImageError
from werkzeug.datastructures import FileStorage

ALLOWED_EXTENSIONS = {"jpg", "jpeg", "png", "bmp"}
ALLOWED_PIL_FORMATS = {"JPEG", "PNG", "BMP"}

VEHICLE_CATEGORIES = [
    "Private cars",
    "Commercial vehicles",
    "Motorcycles",
    "Other vehicles",
]

CONDITION_TAGS = [
    "Daylight",
    "Night",
    "Rain",
    "Low lighting",
    "Front plate",
    "Rear plate",
    "Angled image",
    "Dirty plate",
    "Live camera",
]

SAFE_NAME_RE = re.compile(r"[^a-zA-Z0-9._-]+")


def sanitize_filename(original_name: str) -> str:
    base = os.path.basename(original_name or "upload.jpg")
    cleaned = SAFE_NAME_RE.sub("_", base).strip("._")
    return cleaned or "upload.jpg"


class ImageService:
    """Validates and stores uploaded vehicle images locally."""

    def __init__(self, upload_dir: Path, max_file_size_mb: int = 15) -> None:
        self.upload_dir = upload_dir
        self.upload_dir.mkdir(parents=True, exist_ok=True)
        self.max_file_size_bytes = max_file_size_mb * 1024 * 1024

    def validate_and_save(
        self,
        file_storage: FileStorage,
        category: str = "Private cars",
        tags: Optional[List[str]] = None,
        notes: str = "",
        actual_plate: str = "",
    ) -> Dict[str, Any]:
        """Validate uploaded image extension, size, and format, then save to disk."""
        original_name = (file_storage.filename or "").strip()
        if not original_name:
            raise ValueError("Uploaded file has no filename.")

        ext = original_name.rsplit(".", 1)[-1].lower() if "." in original_name else ""
        if ext not in ALLOWED_EXTENSIONS:
            raise ValueError(
                f"Unsupported file format '.{ext}'. Allowed formats: JPG, JPEG, PNG, BMP."
            )

        raw_bytes = file_storage.read()
        file_size = len(raw_bytes)
        if file_size == 0:
            raise ValueError(f"File '{original_name}' is empty.")
        if file_size > self.max_file_size_bytes:
            max_mb = self.max_file_size_bytes // (1024 * 1024)
            raise ValueError(
                f"File '{original_name}' exceeds maximum allowed size of {max_mb} MB."
            )

        image_id = uuid.uuid4().hex[:12]
        safe_orig = sanitize_filename(original_name)
        stored_name = f"{image_id}_{safe_orig}"
        dest_path = self.upload_dir / stored_name

        dest_path.write_bytes(raw_bytes)

        try:
            with Image.open(dest_path) as img:
                img_format = (img.format or "").upper()
                width, height = img.size
                img.verify()
        except (UnidentifiedImageError, OSError) as exc:
            dest_path.unlink(missing_ok=True)
            raise ValueError(f"File '{original_name}' is not a valid image: {exc}") from exc

        if img_format not in ALLOWED_PIL_FORMATS:
            dest_path.unlink(missing_ok=True)
            raise ValueError(
                f"Image '{original_name}' has unsupported internal format '{img_format}'. "
                "Allowed formats: JPEG, PNG, BMP."
            )

        normalized_category = (
            category if category in VEHICLE_CATEGORIES else "Other vehicles"
        )
        clean_tags = [t for t in (tags or []) if t in CONDITION_TAGS]

        return {
            "id": image_id,
            "original_filename": original_name,
            "stored_filename": stored_name,
            "file_size_bytes": file_size,
            "width": width,
            "height": height,
            "format": img_format,
            "category": normalized_category,
            "tags": clean_tags,
            "notes": (notes or "").strip()[:500],
            "actual_plate": (actual_plate or "").strip()[:32],
            "uploaded_at": datetime.now(timezone.utc).isoformat(),
            "image_url": f"/uploads/{stored_name}",
        }

    def get_image_path(self, stored_filename: str) -> Path:
        safe_name = os.path.basename(stored_filename)
        return (self.upload_dir / safe_name).resolve()

    def delete_image_file(self, stored_filename: str) -> None:
        path = self.get_image_path(stored_filename)
        if path.is_file() and path.parent == self.upload_dir.resolve():
            path.unlink(missing_ok=True)
