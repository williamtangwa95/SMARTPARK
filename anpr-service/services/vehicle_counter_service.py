"""Local CPU Vehicle Counting Service using YOLOv8n ONNX + OpenCV + ONNXRuntime.

100% free, open-source, offline vehicle detection for SmartPark live parking
monitoring cameras. Counts cars, motorcycles, buses, and trucks from RTSP/HTTP
camera snapshots or uploaded frames without any paid cloud APIs or PyTorch bloat.
"""

from __future__ import annotations

import logging
import os
import time
from dataclasses import dataclass, field
from pathlib import Path
from typing import Any, Dict, List, Optional, Tuple

import cv2
import numpy as np

logger = logging.getLogger("smartpark.vehicle_counter")

# COCO class IDs for motor vehicles
VEHICLE_CLASS_MAP: Dict[int, str] = {
    2: "car",
    3: "motorcycle",
    5: "bus",
    7: "truck",
}

VEHICLE_COLORS_BGR: Dict[str, Tuple[int, int, int]] = {
    "car": (233, 165, 14),         # Sky blue (#0ea5e9 in BGR)
    "motorcycle": (129, 185, 16),  # Emerald (#10b981 in BGR)
    "bus": (11, 158, 245),         # Amber (#f59e0b in BGR)
    "truck": (241, 102, 99),       # Indigo (#6366f1 in BGR)
}


@dataclass
class VehicleCountResult:
    success: bool
    engine: str = "YOLOv8n-ONNX (Local CPU)"
    total_vehicles: int = 0
    breakdown: Dict[str, int] = field(
        default_factory=lambda: {"car": 0, "motorcycle": 0, "bus": 0, "truck": 0}
    )
    detections: List[Dict[str, Any]] = field(default_factory=list)
    processing_time_ms: float = 0.0
    error: Optional[str] = None
    error_code: Optional[str] = None

    def to_dict(self) -> Dict[str, Any]:
        return {
            "success": self.success,
            "engine": self.engine,
            "total_vehicles": self.total_vehicles,
            "breakdown": self.breakdown,
            "detections": self.detections,
            "processing_time_ms": self.processing_time_ms,
            "error": self.error,
            "error_code": self.error_code,
        }


class VehicleCounterService:
    """Runs local YOLOv8n ONNX inference to count vehicles in a parking image."""

    def __init__(
        self,
        model_path: Optional[Path] = None,
        conf_threshold: float = 0.30,
        iou_threshold: float = 0.45,
    ) -> None:
        default_model = Path(__file__).resolve().parent.parent / "models" / "yolov8n.onnx"
        env_model = os.environ.get("VEHICLE_MODEL_PATH", "").strip()
        self.model_path = Path(env_model) if env_model else (model_path or default_model)
        self.conf_threshold = conf_threshold
        self.iou_threshold = iou_threshold
        self._session: Any = None
        self._input_name: Optional[str] = None
        self._input_size: Tuple[int, int] = (640, 640)

    def check_diagnostics(self) -> Dict[str, Any]:
        exists = self.model_path.is_file() and self.model_path.stat().st_size > 100_000
        ort_available = False
        ort_error: Optional[str] = None
        try:
            import onnxruntime  # noqa: F401
            ort_available = True
        except Exception as exc:
            ort_error = str(exc)

        return {
            "ready": bool(exists and ort_available),
            "engine": "YOLOv8n-ONNX (Local CPU)",
            "model_path": str(self.model_path),
            "model_exists": exists,
            "model_size_mb": round(self.model_path.stat().st_size / (1024 * 1024), 2) if exists else 0.0,
            "onnxruntime_available": ort_available,
            "error": ort_error if not ort_available else (None if exists else "Vehicle detection ONNX model not found."),
        }

    def _ensure_session(self) -> None:
        if self._session is not None:
            return
        if not self.model_path.is_file():
            raise FileNotFoundError(
                f"Vehicle detection model not found at {self.model_path}. "
                "Download yolov8n.onnx into anpr-service/models/."
            )
        import onnxruntime as ort

        sess_opts = ort.SessionOptions()
        sess_opts.intra_op_num_threads = int(os.environ.get("ORT_INTRA_THREADS", "2"))
        sess_opts.inter_op_num_threads = int(os.environ.get("ORT_INTER_THREADS", "1"))
        sess_opts.graph_optimization_level = ort.GraphOptimizationLevel.ORT_ENABLE_ALL

        self._session = ort.InferenceSession(
            str(self.model_path),
            sess_options=sess_opts,
            providers=["CPUExecutionProvider"],
        )
        inp = self._session.get_inputs()[0]
        self._input_name = inp.name
        shape = inp.shape
        if len(shape) == 4 and isinstance(shape[2], int) and isinstance(shape[3], int):
            self._input_size = (int(shape[3]), int(shape[2]))  # (width, height)

    @staticmethod
    def _letterbox(
        image: np.ndarray,
        target_size: Tuple[int, int] = (640, 640),
    ) -> Tuple[np.ndarray, float, Tuple[int, int]]:
        """Resize image with unchanged aspect ratio using padding."""
        orig_h, orig_w = image.shape[:2]
        target_w, target_h = target_size
        scale = min(target_w / orig_w, target_h / orig_h)
        new_w, new_h = int(round(orig_w * scale)), int(round(orig_h * scale))
        resized = cv2.resize(image, (new_w, new_h), interpolation=cv2.INTER_LINEAR)

        pad_x = (target_w - new_w) // 2
        pad_y = (target_h - new_h) // 2
        canvas = np.full((target_h, target_w, 3), 114, dtype=np.uint8)
        canvas[pad_y : pad_y + new_h, pad_x : pad_x + new_w] = resized
        return canvas, scale, (pad_x, pad_y)

    def count_vehicles(
        self,
        image_path: Path,
        annotated_output_path: Optional[Path] = None,
        conf_threshold: Optional[float] = None,
    ) -> VehicleCountResult:
        start = time.perf_counter()
        conf_th = float(conf_threshold) if conf_threshold is not None else self.conf_threshold

        try:
            self._ensure_session()
        except Exception as exc:
            return VehicleCountResult(
                success=False,
                error=str(exc),
                error_code="MODEL_UNAVAILABLE",
                processing_time_ms=round((time.perf_counter() - start) * 1000, 1),
            )

        img = cv2.imread(str(image_path))
        if img is None:
            return VehicleCountResult(
                success=False,
                error="Could not decode image for vehicle counting.",
                error_code="INVALID_IMAGE",
                processing_time_ms=round((time.perf_counter() - start) * 1000, 1),
            )

        orig_h, orig_w = img.shape[:2]
        canvas, scale, (pad_x, pad_y) = self._letterbox(img, self._input_size)

        # BGR -> RGB, normalize 0..1, HWC -> NCHW float32
        blob = cv2.cvtColor(canvas, cv2.COLOR_BGR2RGB).astype(np.float32) / 255.0
        blob = np.transpose(blob, (2, 0, 1))[np.newaxis, ...]

        try:
            outputs = self._session.run(None, {self._input_name: blob})
        except Exception as exc:
            logger.exception("Vehicle ONNX inference error")
            return VehicleCountResult(
                success=False,
                error=f"Inference error: {exc}",
                error_code="INFERENCE_ERROR",
                processing_time_ms=round((time.perf_counter() - start) * 1000, 1),
            )

        raw = np.squeeze(outputs[0])
        # YOLOv8 outputs (84, 8400) -> transpose to (8400, 84)
        if raw.ndim == 2 and raw.shape[0] < raw.shape[1]:
            raw = raw.T

        boxes_xywh: List[List[int]] = []
        scores: List[float] = []
        class_ids: List[int] = []

        if raw.ndim == 2 and raw.shape[1] >= 84:
            # Columns 0..3: cx, cy, w, h; Columns 4..83: 80 COCO class scores
            class_scores = raw[:, 4:84]
            best_class_ids = np.argmax(class_scores, axis=1)
            best_scores = class_scores[np.arange(len(raw)), best_class_ids]

            vehicle_mask = np.isin(best_class_ids, list(VEHICLE_CLASS_MAP.keys())) & (best_scores >= conf_th)
            filtered = raw[vehicle_mask]
            filtered_cls = best_class_ids[vehicle_mask]
            filtered_scores = best_scores[vehicle_mask]

            for row, cid, sc in zip(filtered, filtered_cls, filtered_scores):
                cx, cy, w, h = float(row[0]), float(row[1]), float(row[2]), float(row[3])
                x1 = (cx - w / 2.0 - pad_x) / scale
                y1 = (cy - h / 2.0 - pad_y) / scale
                x2 = (cx + w / 2.0 - pad_x) / scale
                y2 = (cy + h / 2.0 - pad_y) / scale

                x1 = max(0.0, min(float(orig_w), x1))
                y1 = max(0.0, min(float(orig_h), y1))
                x2 = max(0.0, min(float(orig_w), x2))
                y2 = max(0.0, min(float(orig_h), y2))

                bw = int(round(x2 - x1))
                bh = int(round(y2 - y1))
                if bw < 8 or bh < 8:
                    continue

                boxes_xywh.append([int(round(x1)), int(round(y1)), bw, bh])
                scores.append(float(sc))
                class_ids.append(int(cid))

        keep_indices = (
            cv2.dnn.NMSBoxes(boxes_xywh, scores, conf_th, self.iou_threshold)
            if boxes_xywh
            else []
        )

        breakdown: Dict[str, int] = {"car": 0, "motorcycle": 0, "bus": 0, "truck": 0}
        detections: List[Dict[str, Any]] = []

        if len(keep_indices) > 0:
            flat_indices = np.array(keep_indices).flatten().tolist()
            for idx in flat_indices:
                x, y, bw, bh = boxes_xywh[idx]
                cls_name = VEHICLE_CLASS_MAP[class_ids[idx]]
                conf_pct = round(scores[idx] * 100.0, 1)
                breakdown[cls_name] += 1
                detections.append(
                    {
                        "class": cls_name,
                        "confidence": conf_pct,
                        "bbox": [x, y, x + bw, y + bh],
                    }
                )

        if annotated_output_path is not None:
            self._write_annotated_image(img, detections, annotated_output_path)

        elapsed_ms = round((time.perf_counter() - start) * 1000, 1)
        return VehicleCountResult(
            success=True,
            total_vehicles=len(detections),
            breakdown=breakdown,
            detections=detections,
            processing_time_ms=elapsed_ms,
        )

    @staticmethod
    def _write_annotated_image(
        img: np.ndarray,
        detections: List[Dict[str, Any]],
        output_path: Path,
    ) -> None:
        annotated = img.copy()
        for det in detections:
            x1, y1, x2, y2 = det["bbox"]
            cls_name = det["class"]
            color = VEHICLE_COLORS_BGR.get(cls_name, (233, 165, 14))
            cv2.rectangle(annotated, (x1, y1), (x2, y2), color, 2)
            label = f"{cls_name.upper()} {det['confidence']:.0f}%"
            (tw, th), _ = cv2.getTextSize(label, cv2.FONT_HERSHEY_SIMPLEX, 0.55, 2)
            label_y = max(th + 8, y1)
            cv2.rectangle(annotated, (x1, label_y - th - 8), (x1 + tw + 10, label_y), color, -1)
            cv2.putText(
                annotated,
                label,
                (x1 + 5, label_y - 4),
                cv2.FONT_HERSHEY_SIMPLEX,
                0.55,
                (255, 255, 255),
                2,
                cv2.LINE_AA,
            )

        # Top-left HUD summary badge
        hud_text = f"LIVE VEHICLES DETECTED: {len(detections)}"
        (hw, hh), _ = cv2.getTextSize(hud_text, cv2.FONT_HERSHEY_SIMPLEX, 0.7, 2)
        cv2.rectangle(annotated, (12, 12), (12 + hw + 20, 12 + hh + 18), (15, 23, 42), -1)
        cv2.putText(
            annotated,
            hud_text,
            (22, 12 + hh + 8),
            cv2.FONT_HERSHEY_SIMPLEX,
            0.7,
            (56, 189, 248),
            2,
            cv2.LINE_AA,
        )
        cv2.imwrite(str(output_path), annotated, [int(cv2.IMWRITE_JPEG_QUALITY), 88])
