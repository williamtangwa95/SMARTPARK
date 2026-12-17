"""SmartPark ANPR Microservice - Production Flask REST API.

Uses the validated free, open-source PaddleOCR (rapidocr-onnxruntime, Apache-2.0)
engine for Tanzanian single-line and two-line vehicle registration plates.

Responsibilities:
- Image validation & snapshot storage
- Tanzanian plate OCR & normalization
- Gate scan event generation (entry / exit / general)
- API key authentication, CORS, health checks, and optional signed webhooks

All parking business decisions (sessions, rates, capacity, payments) remain in Laravel.
"""

from __future__ import annotations

import base64
import hmac
import logging
import os
import urllib.request
import uuid
from datetime import datetime, timezone
from functools import wraps
from pathlib import Path
from typing import Any, Callable, Dict, List, Optional
from urllib.parse import urlparse

from flask import Flask, Response, jsonify, render_template, request, send_from_directory

from services.config_manager import ConfigManager
from services.image_service import (
    ALLOWED_EXTENSIONS,
    CONDITION_TAGS,
    VEHICLE_CATEGORIES,
    ImageService,
)
from services.paddleocr_service import PaddleOCRService
from services.plate_comparator import compare_plates, normalize_plate
from services.statistics_service import compute_statistics
from services.storage_service import StorageService
from services.vehicle_counter_service import VehicleCounterService
from services.webhook_service import deliver_scan_webhook

logging.basicConfig(
    level=os.environ.get("LOG_LEVEL", "INFO").upper(),
    format="%(asctime)s [%(levelname)s] %(name)s: %(message)s",
)
logger = logging.getLogger("smartpark.anpr")

BASE_DIR = Path(__file__).resolve().parent
DATA_DIR = BASE_DIR / "data"
CONFIG_PATH = BASE_DIR / "config.json"


def _parse_allowed_origins() -> List[str]:
    raw = os.environ.get("ALLOWED_ORIGINS", "").strip()
    if not raw:
        return []
    return [o.strip().rstrip("/") for o in raw.split(",") if o.strip()]


def create_app(
    config_path: Path = CONFIG_PATH,
    data_dir: Path = DATA_DIR,
    api_key: Optional[str] = None,
) -> Flask:
    """Application factory for SmartPark ANPR Microservice."""
    app = Flask(
        __name__,
        template_folder=str(BASE_DIR / "templates"),
        static_folder=str(BASE_DIR / "static"),
    )

    upload_dir = data_dir / "uploads"
    snapshot_dir = data_dir / "snapshots"
    sample_dir = data_dir / "samples"
    results_dir = data_dir / "results"
    for d in (upload_dir, snapshot_dir, sample_dir, results_dir):
        d.mkdir(parents=True, exist_ok=True)

    config_manager = ConfigManager(config_path)
    cfg = config_manager.load()
    max_mb = int(cfg.get("upload", {}).get("max_file_size_mb", 15))
    app.config["MAX_CONTENT_LENGTH"] = max_mb * 1024 * 1024 * 20
    app.config["ANPR_API_KEY"] = (
        api_key if api_key is not None else os.environ.get("ANPR_API_KEY", "").strip()
    )
    app.config["ANPR_CONFIDENCE_THRESHOLD"] = float(
        os.environ.get("ANPR_CONFIDENCE_THRESHOLD", "85.0")
    )
    app.config["LARAVEL_WEBHOOK_URL"] = os.environ.get("LARAVEL_WEBHOOK_URL", "").strip()
    app.config["LARAVEL_WEBHOOK_SECRET"] = os.environ.get("LARAVEL_WEBHOOK_SECRET", "").strip()

    image_service = ImageService(upload_dir=upload_dir, max_file_size_mb=max_mb)
    snapshot_service = ImageService(upload_dir=snapshot_dir, max_file_size_mb=max_mb)
    storage_service = StorageService(data_dir=results_dir)
    ocr_service = PaddleOCRService(allowed_image_roots=[upload_dir, snapshot_dir, sample_dir])
    vehicle_counter = VehicleCounterService()

    app.extensions["config_manager"] = config_manager
    app.extensions["image_service"] = image_service
    app.extensions["snapshot_service"] = snapshot_service
    app.extensions["storage_service"] = storage_service
    app.extensions["ocr_service"] = ocr_service
    app.extensions["vehicle_counter"] = vehicle_counter

    # ------------------------------------------------------------------
    # CORS (Controlled via ALLOWED_ORIGINS env var)
    # ------------------------------------------------------------------

    @app.after_request
    def apply_cors_headers(response: Response) -> Response:
        origin = (request.headers.get("Origin") or "").rstrip("/")
        allowed = _parse_allowed_origins()
        if origin and origin in allowed:
            response.headers["Access-Control-Allow-Origin"] = origin
            response.headers["Vary"] = "Origin"
            response.headers["Access-Control-Allow-Headers"] = "Content-Type, X-API-Key, Authorization"
            response.headers["Access-Control-Allow-Methods"] = "GET, POST, PATCH, DELETE, OPTIONS"
        return response

    @app.before_request
    def handle_preflight() -> Any:
        if request.method == "OPTIONS":
            return Response(status=204)
        return None

    # ------------------------------------------------------------------
    # API Key Auth Decorator (enforced when ANPR_API_KEY is configured)
    # ------------------------------------------------------------------

    def require_api_key(fn: Callable[..., Any]) -> Callable[..., Any]:
        @wraps(fn)
        def wrapper(*args: Any, **kwargs: Any) -> Any:
            expected_key = app.config.get("ANPR_API_KEY") or ""
            if not expected_key:
                return fn(*args, **kwargs)

            provided = (request.headers.get("X-API-Key") or "").strip()
            if not provided:
                auth_header = (request.headers.get("Authorization") or "").strip()
                if auth_header.lower().startswith("bearer "):
                    provided = auth_header[7:].strip()

            if not provided or not hmac.compare_digest(provided, expected_key):
                logger.warning("Unauthorized ANPR API request to %s from %s", request.path, request.remote_addr)
                return jsonify({"error": "Unauthorized. Valid X-API-Key is required."}), 401
            return fn(*args, **kwargs)

        return wrapper

    # ------------------------------------------------------------------
    # Health Check & Static/Media
    # ------------------------------------------------------------------

    @app.route("/health", methods=["GET"])
    def health() -> Response:
        diag = ocr_service.check_diagnostics()
        vc_diag = vehicle_counter.check_diagnostics()
        return jsonify(
            {
                "status": "ok" if diag["ready"] else "degraded",
                "service": "smartpark-anpr",
                "engine": "paddleocr",
                "ready": diag["ready"],
                "vehicle_counter_ready": vc_diag["ready"],
                "timestamp": datetime.now(timezone.utc).isoformat(),
            }
        )

    @app.route("/")
    def index() -> str:
        return render_template("index.html")

    @app.route("/uploads/<path:filename>")
    def serve_upload(filename: str) -> Response:
        return send_from_directory(str(upload_dir), filename)

    @app.route("/snapshots/<path:filename>")
    def serve_snapshot(filename: str) -> Response:
        return send_from_directory(str(snapshot_dir), filename)

    @app.route("/samples/<path:filename>")
    def serve_sample(filename: str) -> Response:
        return send_from_directory(str(sample_dir), filename)

    # ------------------------------------------------------------------
    # Core Gate Recognition Helper
    # ------------------------------------------------------------------

    def _process_direct_image_recognition(gate_type: str) -> Any:
        file_storage = (
            request.files.get("image")
            or request.files.get("frame")
            or request.files.get("file")
        )
        if file_storage is None:
            return jsonify({"error": "No image file provided. Send multipart field 'image'."}), 400

        location_id = request.form.get("location_id")
        top_n_raw = request.form.get("top_n")
        current_cfg = config_manager.load()["paddleocr"]
        top_n = int(top_n_raw) if top_n_raw and top_n_raw.isdigit() else int(current_cfg.get("top_n", 5))

        try:
            snap_record = snapshot_service.validate_and_save(
                file_storage=file_storage,
                category=request.form.get("category", "Private cars"),
                tags=["Live camera"],
                notes=f"Gate scan ({gate_type})",
            )
        except ValueError as exc:
            return jsonify({"error": str(exc)}), 400

        snap_path = snapshot_service.get_image_path(snap_record["stored_filename"])
        rec = ocr_service.recognize(
            image_path=snap_path,
            country=current_cfg.get("mode", "tz"),
            top_n=top_n,
        )

        if not rec.success:
            snapshot_service.delete_image_file(snap_record["stored_filename"])
            return jsonify({"error": rec.error, "error_code": rec.error_code}), 503

        event_id = str(uuid.uuid4())
        recognized_at = datetime.now(timezone.utc).isoformat()
        threshold = float(app.config.get("ANPR_CONFIDENCE_THRESHOLD", 85.0))
        norm_plate = normalize_plate(rec.recognized_plate)

        needs_review = False
        review_reason: Optional[str] = None
        if not rec.detected or not norm_plate:
            needs_review = True
            review_reason = "no_plate_detected"
        elif rec.confidence is None or rec.confidence < threshold:
            needs_review = True
            review_reason = f"confidence_below_threshold ({rec.confidence}% < {threshold}%)"
        elif len(rec.candidates) > 1 and rec.candidates[1].confidence is not None:
            if abs((rec.confidence or 0.0) - rec.candidates[1].confidence) < 3.0 and normalize_plate(
                rec.candidates[1].plate
            ) != norm_plate:
                needs_review = True
                review_reason = "ambiguous_top_candidates"

        cand_dicts = [
            {
                "plate": c.plate,
                "normalized": normalize_plate(c.plate),
                "confidence": c.confidence,
                "matches_template": c.matches_template,
            }
            for c in rec.candidates
        ]

        event_payload: Dict[str, Any] = {
            "event_id": event_id,
            "gate_type": gate_type,
            "location_id": location_id,
            "engine": rec.engine_name,
            "detected": rec.detected,
            "raw_ocr_text": rec.recognized_plate,
            "normalized_plate": norm_plate or None,
            "confidence": rec.confidence,
            "confidence_threshold": threshold,
            "needs_manual_verification": needs_review,
            "verification_reason": review_reason,
            "candidates": cand_dicts,
            "processing_time_ms": rec.processing_time_ms,
            "snapshot_filename": snap_record["stored_filename"],
            "snapshot_url": f"/snapshots/{snap_record['stored_filename']}",
            "recognized_at": recognized_at,
        }

        webhook_url = app.config.get("LARAVEL_WEBHOOK_URL") or ""
        if webhook_url and str(request.form.get("notify_webhook", "true")).lower() != "false":
            event_payload["webhook"] = deliver_scan_webhook(
                webhook_url=webhook_url,
                event_payload=event_payload,
                secret=app.config.get("LARAVEL_WEBHOOK_SECRET") or None,
            )

        logger.info(
            "ANPR scan event=%s gate=%s detected=%s plate=%s conf=%s time=%sms",
            event_id,
            gate_type,
            rec.detected,
            norm_plate,
            rec.confidence,
            rec.processing_time_ms,
        )
        return jsonify(event_payload), 200

    # ------------------------------------------------------------------
    # Production Gate Endpoints (Laravel <-> Python Microservice)
    # ------------------------------------------------------------------

    @app.route("/api/gates/entry/recognize", methods=["POST"])
    @require_api_key
    def api_gate_entry_recognize() -> Any:
        return _process_direct_image_recognition(gate_type="entry")

    @app.route("/api/gates/exit/recognize", methods=["POST"])
    @require_api_key
    def api_gate_exit_recognize() -> Any:
        return _process_direct_image_recognition(gate_type="exit")

    def _capture_frame_from_stream(stream_url: str, dest_path: Path) -> None:
        """Capture a single still JPEG frame from an RTSP, MJPEG, or HTTP snapshot camera URL."""
        parsed = urlparse(stream_url)
        if parsed.scheme.lower() not in ("rtsp", "rtsps", "http", "https") or not parsed.netloc:
            raise ValueError("Stream URL must be a valid rtsp://, http://, or https:// camera URL.")

        # Try direct HTTP/HTTPS image snapshot first (fast for Hikvision/Dahua/IP Webcam /shot.jpg)
        if parsed.scheme.lower() in ("http", "https"):
            try:
                req = urllib.request.Request(stream_url, headers={"User-Agent": "SmartPark-ANPR/2.0"})
                with urllib.request.urlopen(req, timeout=8) as resp:
                    ctype = (resp.headers.get("Content-Type") or "").lower()
                    if "image/" in ctype:
                        raw = resp.read(15 * 1024 * 1024)
                        if raw:
                            dest_path.write_bytes(raw)
                            return
            except Exception:
                # Fall through to OpenCV VideoCapture for MJPEG / HTTP video streams
                pass

        import cv2

        cap = cv2.VideoCapture(stream_url)
        try:
            if not cap.isOpened():
                raise RuntimeError("Could not connect to external camera stream. Check IP, port, credentials, and network.")
            ok, frame = cap.read()
            if not ok or frame is None:
                raise RuntimeError("Connected to camera stream, but no video frame could be read.")
            encoded_ok, buf = cv2.imencode(".jpg", frame, [int(cv2.IMWRITE_JPEG_QUALITY), 90])
            if not encoded_ok:
                raise RuntimeError("Failed to encode captured camera frame.")
            dest_path.write_bytes(buf.tobytes())
        finally:
            cap.release()

    @app.route("/api/gates/<gate_type>/recognize-stream", methods=["POST"])
    @require_api_key
    def api_gate_stream_recognize(gate_type: str) -> Any:
        if gate_type not in ("entry", "exit", "manual"):
            return jsonify({"error": "Invalid gate_type. Use entry, exit, or manual."}), 400

        payload = request.get_json(silent=True) or {}
        stream_url = str(payload.get("stream_url") or request.form.get("stream_url") or "").strip()
        if not stream_url:
            return jsonify({"error": "stream_url is required (rtsp://, http://, or https://)."}), 400

        location_id = payload.get("location_id") or request.form.get("location_id")
        current_cfg = config_manager.load()["paddleocr"]
        top_n = int(payload.get("top_n") or current_cfg.get("top_n", 5))

        snap_filename = f"stream_{uuid.uuid4().hex[:12]}.jpg"
        snap_path = snapshot_dir / snap_filename
        try:
            _capture_frame_from_stream(stream_url, snap_path)
        except ValueError as exc:
            return jsonify({"error": str(exc)}), 400
        except Exception as exc:
            snap_path.unlink(missing_ok=True)
            return jsonify({"error": str(exc)}), 502

        rec = ocr_service.recognize(
            image_path=snap_path,
            country=current_cfg.get("mode", "tz"),
            top_n=top_n,
        )
        if not rec.success:
            snap_path.unlink(missing_ok=True)
            return jsonify({"error": rec.error, "error_code": rec.error_code}), 503

        event_id = str(uuid.uuid4())
        recognized_at = datetime.now(timezone.utc).isoformat()
        threshold = float(app.config.get("ANPR_CONFIDENCE_THRESHOLD", 85.0))
        norm_plate = normalize_plate(rec.recognized_plate)

        needs_review = (not rec.detected) or (not norm_plate) or (rec.confidence is None) or (rec.confidence < threshold)
        cand_dicts = [
            {
                "plate": c.plate,
                "normalized": normalize_plate(c.plate),
                "confidence": c.confidence,
                "matches_template": c.matches_template,
            }
            for c in rec.candidates
        ]

        snap_b64 = base64.b64encode(snap_path.read_bytes()).decode("ascii")

        return jsonify(
            {
                "event_id": event_id,
                "gate_type": gate_type,
                "location_id": location_id,
                "engine": rec.engine_name,
                "detected": rec.detected,
                "raw_ocr_text": rec.recognized_plate,
                "normalized_plate": norm_plate or None,
                "confidence": rec.confidence,
                "confidence_threshold": threshold,
                "needs_manual_verification": needs_review,
                "candidates": cand_dicts,
                "processing_time_ms": rec.processing_time_ms,
                "snapshot_filename": snap_filename,
                "snapshot_url": f"/snapshots/{snap_filename}",
                "snapshot_base64": snap_b64,
                "recognized_at": recognized_at,
            }
        ), 200

    # ------------------------------------------------------------------
    # Live Parking Monitoring — Vehicle Counting Endpoint
    # ------------------------------------------------------------------

    @app.route("/api/monitoring/count", methods=["POST"])
    @require_api_key
    def api_monitoring_count() -> Any:
        """Count actual physical vehicles from a monitoring camera stream or uploaded frame."""
        payload = request.get_json(silent=True) or {}
        file_storage = (
            request.files.get("image")
            or request.files.get("frame")
            or request.files.get("file")
        )
        stream_url = str(payload.get("stream_url") or request.form.get("stream_url") or "").strip()

        conf_raw = payload.get("conf_threshold") or request.form.get("conf_threshold")
        conf_threshold: Optional[float] = None
        if conf_raw is not None and str(conf_raw).strip() != "":
            try:
                conf_threshold = max(0.1, min(0.95, float(conf_raw)))
            except ValueError:
                return jsonify({"error": "Invalid conf_threshold value."}), 400

        raw_filename = f"mon_raw_{uuid.uuid4().hex[:12]}.jpg"
        annotated_filename = f"mon_count_{uuid.uuid4().hex[:12]}.jpg"
        raw_path = snapshot_dir / raw_filename
        annotated_path = snapshot_dir / annotated_filename

        try:
            if file_storage is not None:
                snap_record = snapshot_service.validate_and_save(
                    file_storage=file_storage,
                    category="Parking Monitor",
                    tags=["Monitoring camera"],
                    notes="Live parking occupancy count",
                )
                raw_path = snapshot_service.get_image_path(snap_record["stored_filename"])
                raw_filename = snap_record["stored_filename"]
            elif stream_url:
                _capture_frame_from_stream(stream_url, raw_path)
            else:
                return jsonify({"error": "Provide either an 'image' file or a 'stream_url' (rtsp/http)."}), 400
        except ValueError as exc:
            return jsonify({"error": str(exc)}), 400
        except Exception as exc:
            raw_path.unlink(missing_ok=True)
            return jsonify({"error": str(exc)}), 502

        result = vehicle_counter.count_vehicles(
            image_path=raw_path,
            annotated_output_path=annotated_path,
            conf_threshold=conf_threshold,
        )
        # Clean up raw unannotated frame to save disk space
        raw_path.unlink(missing_ok=True)

        if not result.success:
            annotated_path.unlink(missing_ok=True)
            status_code = 400 if result.error_code == "INVALID_IMAGE" else 503
            return jsonify({"error": result.error, "error_code": result.error_code}), status_code

        snap_b64 = (
            base64.b64encode(annotated_path.read_bytes()).decode("ascii")
            if annotated_path.is_file()
            else None
        )

        event_id = str(uuid.uuid4())
        captured_at = datetime.now(timezone.utc).isoformat()
        logger.info(
            "Monitoring count event=%s total=%d breakdown=%s time=%sms",
            event_id,
            result.total_vehicles,
            result.breakdown,
            result.processing_time_ms,
        )
        return jsonify(
            {
                "event_id": event_id,
                "engine": result.engine,
                "total_vehicles": result.total_vehicles,
                "breakdown": result.breakdown,
                "detections": result.detections,
                "processing_time_ms": result.processing_time_ms,
                "snapshot_filename": annotated_filename,
                "snapshot_url": f"/snapshots/{annotated_filename}",
                "snapshot_base64": snap_b64,
                "captured_at": captured_at,
            }
        ), 200

    # ------------------------------------------------------------------
    # Metadata, Settings & Diagnostics
    # ------------------------------------------------------------------

    @app.route("/api/meta", methods=["GET"])
    def api_meta() -> Response:
        current_cfg = config_manager.load()
        return jsonify(
            {
                "app_title": "SMARTPARK ANPR TESTING LAB",
                "app_subtitle": "Tanzanian Number Plate Recognition Evaluation",
                "engine_name": "PaddleOCR (RapidOCR ONNX — Apache-2.0)",
                "vehicle_categories": VEHICLE_CATEGORIES,
                "condition_tags": CONDITION_TAGS,
                "allowed_extensions": sorted(ALLOWED_EXTENSIONS),
                "max_file_size_mb": current_cfg["upload"]["max_file_size_mb"],
            }
        )

    @app.route("/api/settings", methods=["GET"])
    def api_get_settings() -> Response:
        return jsonify({"settings": config_manager.load()})

    @app.route("/api/settings", methods=["POST"])
    def api_update_settings() -> Any:
        payload = request.get_json(silent=True) or {}
        ocr_updates = payload.get("paddleocr", payload)
        if not isinstance(ocr_updates, dict):
            return jsonify({"error": "Invalid settings payload."}), 400
        try:
            updated = config_manager.update_paddleocr(ocr_updates)
        except ValueError as exc:
            return jsonify({"error": str(exc)}), 400
        return jsonify({"settings": updated, "diagnostics": ocr_service.check_diagnostics()})

    def _find_sample_image() -> Path | None:
        for ext in ("jpg", "jpeg", "png", "bmp"):
            matches = sorted(sample_dir.glob(f"*.{ext}"))
            if matches:
                return matches[0]
        return None

    @app.route("/api/diagnostics", methods=["GET"])
    @require_api_key
    def api_diagnostics() -> Response:
        diag = ocr_service.check_diagnostics()
        diag["vehicle_counter"] = vehicle_counter.check_diagnostics()
        sample_img = _find_sample_image()
        diag["sample_image"] = (
            {"filename": sample_img.name, "url": f"/samples/{sample_img.name}"}
            if sample_img
            else None
        )
        return jsonify(diag)

    @app.route("/api/diagnostics/test-sample", methods=["POST"])
    @require_api_key
    def api_diagnostics_test_sample() -> Any:
        sample_img = _find_sample_image()
        if sample_img is None:
            return jsonify({"success": False, "error": "No sample image found in data/samples/."}), 404

        current_cfg = config_manager.load()["paddleocr"]
        output = ocr_service.recognize(
            image_path=sample_img,
            country=current_cfg.get("mode", "tz"),
            top_n=int(current_cfg.get("top_n", 5)),
        )
        return (
            jsonify(
                {
                    "sample_image": {"filename": sample_img.name, "url": f"/samples/{sample_img.name}"},
                    "recognition": output.to_dict(),
                }
            ),
            200 if output.success else 503,
        )

    # ------------------------------------------------------------------
    # General Recognize Endpoint (supports direct multipart upload OR batch image_ids)
    # ------------------------------------------------------------------

    @app.route("/api/recognize", methods=["POST"])
    @require_api_key
    def api_recognize() -> Any:
        if request.files:
            gate_type = request.form.get("gate_type", "manual")
            return _process_direct_image_recognition(gate_type=gate_type)

        payload = request.get_json(silent=True) or {}
        image_ids = payload.get("image_ids") or []
        if isinstance(image_ids, str):
            image_ids = [image_ids]
        if not image_ids:
            return jsonify({"error": "Provide a multipart 'image' file or 'image_ids' list."}), 400

        current_cfg = config_manager.load()["paddleocr"]
        mode = payload.get("mode") or current_cfg.get("mode", "tz")
        top_n = payload.get("top_n") or current_cfg.get("top_n", 5)
        actual_plates_map = payload.get("actual_plates") or {}

        processed: List[Dict[str, Any]] = []
        errors: List[Dict[str, Any]] = []

        for img_id in image_ids:
            img_record = storage_service.get_image(str(img_id))
            if img_record is None:
                errors.append({"image_id": img_id, "error": "Image not found."})
                continue

            img_path = image_service.get_image_path(img_record["stored_filename"])
            rec = ocr_service.recognize(image_path=img_path, country=mode, top_n=top_n)
            if not rec.success:
                errors.append(
                    {
                        "image_id": img_id,
                        "filename": img_record["original_filename"],
                        "error": rec.error,
                        "error_code": rec.error_code,
                    }
                )
                continue

            actual_plate = str(actual_plates_map.get(img_id, img_record.get("actual_plate") or "")).strip()
            if actual_plate != (img_record.get("actual_plate") or ""):
                storage_service.update_image(img_id, {"actual_plate": actual_plate})

            cand_dicts = [
                {"plate": c.plate, "confidence": c.confidence, "matches_template": c.matches_template}
                for c in rec.candidates
            ]
            comparison = compare_plates(
                actual_plate=actual_plate,
                recognized_plate=rec.recognized_plate,
                detected=rec.detected,
                candidates=cand_dicts,
            )

            result_record = storage_service.add_result(
                {
                    "image_id": img_record["id"],
                    "original_filename": img_record["original_filename"],
                    "stored_filename": img_record["stored_filename"],
                    "image_url": img_record["image_url"],
                    "file_size_bytes": img_record["file_size_bytes"],
                    "category": img_record.get("category", "Other vehicles"),
                    "tags": img_record.get("tags", []),
                    "notes": img_record.get("notes", ""),
                    "engine_name": rec.engine_name,
                    "engine_config": rec.engine_config,
                    "detected": rec.detected,
                    "plates_count": rec.plates_count,
                    "recognized_plate": rec.recognized_plate,
                    "confidence": rec.confidence,
                    "candidates": cand_dicts,
                    "coordinates": rec.coordinates,
                    "processing_time_ms": rec.processing_time_ms,
                    "engine_reported_time_ms": rec.engine_reported_time_ms,
                    "actual_plate": actual_plate,
                    "comparison": comparison,
                    "result_status": comparison["status"],
                }
            )
            processed.append(result_record)

        return (
            jsonify(
                {
                    "processed": processed,
                    "errors": errors,
                    "stats": compute_statistics(storage_service.list_results()),
                }
            ),
            200 if processed else 503,
        )

    # ------------------------------------------------------------------
    # Testing Lab Upload / History / Live Camera Endpoints (Preserved)
    # ------------------------------------------------------------------

    @app.route("/api/images", methods=["GET"])
    def api_list_images() -> Response:
        return jsonify({"images": storage_service.list_images()})

    @app.route("/api/images/upload", methods=["POST"])
    def api_upload_images() -> Any:
        files = request.files.getlist("files")
        if not files:
            single = request.files.get("file")
            if single:
                files = [single]
        if not files:
            return jsonify({"error": "No image files were provided."}), 400

        category = request.form.get("category", "Private cars")
        tags = request.form.getlist("tags")
        notes = request.form.get("notes", "")
        actual_plate = request.form.get("actual_plate", "")

        uploaded, errors = [], []
        for file_storage in files:
            try:
                record = image_service.validate_and_save(
                    file_storage=file_storage,
                    category=category,
                    tags=tags,
                    notes=notes,
                    actual_plate=actual_plate if len(files) == 1 else "",
                )
                storage_service.add_image(record)
                uploaded.append(record)
            except ValueError as exc:
                errors.append({"filename": file_storage.filename or "(unnamed)", "error": str(exc)})

        if not uploaded and errors:
            return jsonify({"uploaded": [], "errors": errors}), 400
        return jsonify({"uploaded": uploaded, "errors": errors}), 201

    @app.route("/api/images/<image_id>", methods=["DELETE"])
    def api_delete_image(image_id: str) -> Any:
        removed = storage_service.delete_image(image_id)
        if removed is None:
            return jsonify({"error": "Image not found."}), 404
        image_service.delete_image_file(removed["stored_filename"])
        return jsonify({"deleted": True, "id": image_id})

    @app.route("/api/camera/scan", methods=["POST"])
    def api_camera_scan() -> Any:
        file_storage = request.files.get("frame") or request.files.get("file")
        if file_storage is None:
            return jsonify({"error": "No camera frame uploaded."}), 400

        current_cfg = config_manager.load()["paddleocr"]
        category = request.form.get("category", "Private cars")
        actual_plate = str(request.form.get("actual_plate", "")).strip()[:32]
        save_to_history = str(request.form.get("save_to_history", "false")).lower() in ("1", "true", "yes", "on")

        try:
            img_record = image_service.validate_and_save(
                file_storage=file_storage,
                category=category,
                tags=["Live camera"],
                notes="Captured via Live Camera Auto-Scan",
                actual_plate=actual_plate,
            )
        except ValueError as exc:
            return jsonify({"error": str(exc)}), 400

        img_path = image_service.get_image_path(img_record["stored_filename"])
        rec = ocr_service.recognize(
            image_path=img_path,
            country=current_cfg.get("mode", "tz"),
            top_n=int(current_cfg.get("top_n", 5)),
        )
        if not rec.success:
            image_service.delete_image_file(img_record["stored_filename"])
            return jsonify({"recognition": rec.to_dict(), "error": rec.error}), 503

        cand_dicts = [{"plate": c.plate, "confidence": c.confidence, "matches_template": c.matches_template} for c in rec.candidates]
        comparison = compare_plates(actual_plate=actual_plate, recognized_plate=rec.recognized_plate, detected=rec.detected, candidates=cand_dicts)

        saved_result = None
        if save_to_history and rec.detected:
            storage_service.add_image(img_record)
            saved_result = storage_service.add_result(
                {
                    "image_id": img_record["id"],
                    "original_filename": img_record["original_filename"],
                    "stored_filename": img_record["stored_filename"],
                    "image_url": img_record["image_url"],
                    "file_size_bytes": img_record["file_size_bytes"],
                    "category": img_record["category"],
                    "tags": img_record["tags"],
                    "notes": img_record["notes"],
                    "engine_name": rec.engine_name,
                    "engine_config": rec.engine_config,
                    "detected": rec.detected,
                    "plates_count": rec.plates_count,
                    "recognized_plate": rec.recognized_plate,
                    "confidence": rec.confidence,
                    "candidates": cand_dicts,
                    "coordinates": rec.coordinates,
                    "processing_time_ms": rec.processing_time_ms,
                    "engine_reported_time_ms": rec.engine_reported_time_ms,
                    "actual_plate": actual_plate,
                    "comparison": comparison,
                    "result_status": comparison["status"],
                }
            )
        else:
            image_service.delete_image_file(img_record["stored_filename"])

        return jsonify({"recognition": rec.to_dict(), "comparison": comparison, "saved_result": saved_result})

    @app.route("/api/results", methods=["GET"])
    def api_list_results() -> Response:
        return jsonify(
            {
                "results": storage_service.list_results(
                    status_filter=request.args.get("status", "ALL"),
                    category_filter=request.args.get("category", "ALL"),
                )
            }
        )

    @app.route("/api/results/<result_id>/verify", methods=["PATCH"])
    def api_verify_result(result_id: str) -> Any:
        existing = storage_service.get_result(result_id)
        if existing is None:
            return jsonify({"error": "Test result not found."}), 404
        payload = request.get_json(silent=True) or {}
        actual_plate = str(payload.get("actual_plate", existing.get("actual_plate", ""))).strip()[:32]
        comparison = compare_plates(
            actual_plate=actual_plate,
            recognized_plate=existing.get("recognized_plate"),
            detected=bool(existing.get("detected")),
            candidates=existing.get("candidates") or [],
        )
        updated = storage_service.update_result(
            result_id,
            {"actual_plate": actual_plate, "comparison": comparison, "result_status": comparison["status"]},
        )
        return jsonify({"result": updated, "stats": compute_statistics(storage_service.list_results())})

    @app.route("/api/results/<result_id>", methods=["DELETE"])
    def api_delete_result(result_id: str) -> Any:
        if not storage_service.delete_result(result_id):
            return jsonify({"error": "Test result not found."}), 404
        return jsonify({"deleted": True, "stats": compute_statistics(storage_service.list_results())})

    @app.route("/api/results", methods=["DELETE"])
    def api_clear_results() -> Response:
        return jsonify({"cleared": storage_service.clear_results(), "stats": compute_statistics([])})

    @app.route("/api/stats", methods=["GET"])
    def api_stats() -> Response:
        return jsonify({"stats": compute_statistics(storage_service.list_results())})

    @app.route("/api/export/csv", methods=["GET"])
    def api_export_csv() -> Response:
        csv_data = storage_service.export_csv(
            status_filter=request.args.get("status", "ALL"),
            category_filter=request.args.get("category", "ALL"),
        )
        return Response(
            csv_data,
            mimetype="text/csv; charset=utf-8",
            headers={"Content-Disposition": "attachment; filename=smartpark_anpr_results.csv"},
        )

    @app.route("/api/export/json", methods=["GET"])
    def api_export_json() -> Response:
        json_data = storage_service.export_json(
            status_filter=request.args.get("status", "ALL"),
            category_filter=request.args.get("category", "ALL"),
        )
        return Response(
            json_data,
            mimetype="application/json; charset=utf-8",
            headers={"Content-Disposition": "attachment; filename=smartpark_anpr_results.json"},
        )

    return app


app = create_app()

if __name__ == "__main__":
    host = os.environ.get("HOST", "127.0.0.1")
    port = int(os.environ.get("PORT", "8085"))
    app.run(host=host, port=port, debug=False)
