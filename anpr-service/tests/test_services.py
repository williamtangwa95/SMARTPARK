"""Automated tests for SmartPark ANPR Testing Lab (PaddleOCR / RapidOCR ONNX)."""

from __future__ import annotations

import io
from pathlib import Path

import pytest
from PIL import Image

from app import create_app
from services.config_manager import ConfigManager
from services.plate_comparator import (
    RESULT_EXACT,
    RESULT_INCORRECT,
    RESULT_NOT_DETECTED,
    RESULT_PARTIAL,
    RESULT_UNVERIFIED,
    compare_plates,
    normalize_plate,
)
from services.statistics_service import compute_statistics


def test_normalize_plate_preserves_alnum_uppercase():
    raw = " t 103-abe! "
    assert normalize_plate(raw) == "T103ABE"
    assert raw == " t 103-abe! "
    assert normalize_plate(None) == ""


def test_compare_plates_classifications():
    exact = compare_plates("T 103 ABE", "T103 ABE", detected=True)
    assert exact["status"] == RESULT_EXACT
    assert exact["similarity"] == 1.0

    partial = compare_plates(
        "T 123 ABC",
        "T123A8C",
        detected=True,
        candidates=[
            {"plate": "T123A8C", "confidence": 85.0},
            {"plate": "T123ABC", "confidence": 82.1},
        ],
    )
    assert partial["status"] == RESULT_PARTIAL
    assert partial["matched_in_top_candidates"] is True
    assert partial["matched_candidate_rank"] == 2
    assert any(c["expected"] == "B" and c["recognized"] == "8" for c in partial["character_confusions"])

    incorrect = compare_plates("T 123 ABC", "XYZ999", detected=True)
    assert incorrect["status"] == RESULT_INCORRECT

    not_det = compare_plates("T 123 ABC", None, detected=False)
    assert not_det["status"] == RESULT_NOT_DETECTED

    unverified = compare_plates("", "T103 ABE", detected=True)
    assert unverified["status"] == RESULT_UNVERIFIED


def test_compute_statistics_distinguishes_detection_and_accuracy():
    results = [
        {"detected": True, "result_status": RESULT_EXACT, "processing_time_ms": 50.0, "confidence": 99.0, "category": "Private cars", "comparison": {"matched_in_top_candidates": True}},
        {"detected": True, "result_status": RESULT_PARTIAL, "processing_time_ms": 70.0, "confidence": 80.0, "category": "Private cars", "comparison": {"matched_in_top_candidates": False}},
        {"detected": True, "result_status": RESULT_INCORRECT, "processing_time_ms": 60.0, "confidence": 70.0, "category": "Commercial vehicles", "comparison": {"matched_in_top_candidates": False}},
        {"detected": False, "result_status": RESULT_NOT_DETECTED, "processing_time_ms": 40.0, "confidence": None, "category": "Motorcycles", "comparison": {"matched_in_top_candidates": False}},
    ]
    stats = compute_statistics(results)
    assert stats["total_tested"] == 4
    assert stats["total_detected"] == 3
    assert stats["exact_matches"] == 1
    assert stats["partial_matches"] == 1
    assert stats["incorrect"] == 1
    assert stats["not_detected"] == 1
    assert stats["detection_rate"] == 75.0
    assert stats["exact_match_accuracy"] == 25.0
    assert stats["avg_processing_time_ms"] == 55.0
    assert stats["avg_confidence"] == 83.0


def test_config_manager_validation(tmp_path: Path):
    cm = ConfigManager(tmp_path / "config.json")
    updated = cm.update_paddleocr({"mode": "tz", "top_n": 5, "min_confidence": 85})
    assert updated["paddleocr"]["min_confidence"] == 85

    with pytest.raises(ValueError):
        cm.update_paddleocr({"mode": "tz; rm -rf /"})
    with pytest.raises(ValueError):
        cm.update_paddleocr({"top_n": 99})
    with pytest.raises(ValueError):
        cm.update_paddleocr({"min_confidence": 5})


def test_diagnostics_and_sample_tanzanian_plate(tmp_path: Path):
    app = create_app(config_path=tmp_path / "config.json", data_dir=tmp_path / "data")
    client = app.test_client()

    diag_res = client.get("/api/diagnostics")
    assert diag_res.status_code == 200
    diag = diag_res.get_json()
    assert diag["engine"] == "paddleocr"
    assert diag["ready"] is True

    # Test real Tanzanian sample plate if present in repo data/samples
    repo_sample = Path("data/samples/tz-sample-t103abe.jpg")
    if repo_sample.is_file():
        with repo_sample.open("rb") as fh:
            up = client.post(
                "/api/images/upload",
                data={"files": (fh, "tz-sample-t103abe.jpg"), "actual_plate": "T 103 ABE"},
                content_type="multipart/form-data",
            )
        assert up.status_code == 201
        img_id = up.get_json()["uploaded"][0]["id"]

        rec = client.post("/api/recognize", json={"image_ids": [img_id]})
        assert rec.status_code == 200
        item = rec.get_json()["processed"][0]
        assert item["detected"] is True
        assert item["result_status"] == RESULT_EXACT
        assert item["recognized_plate"] == "T103 ABE"

        csv_res = client.get("/api/export/csv")
        assert csv_res.status_code == 200 and "T103 ABE" in csv_res.get_data(as_text=True)
        json_res = client.get("/api/export/json")
        assert json_res.status_code == 200 and json_res.get_json()["count"] == 1


def test_camera_scan_endpoint_rejects_missing_frame_and_cleans_ephemeral(tmp_path: Path):
    app = create_app(config_path=tmp_path / "config.json", data_dir=tmp_path / "data")
    client = app.test_client()

    res_missing = client.post("/api/camera/scan", data={})
    assert res_missing.status_code == 400

    img_buf = io.BytesIO()
    Image.new("RGB", (320, 180), color=(240, 240, 240)).save(img_buf, format="JPEG")
    img_buf.seek(0)
    res_blank = client.post(
        "/api/camera/scan",
        data={
            "frame": (img_buf, "frame.jpg"),
            "save_to_history": "false",
        },
        content_type="multipart/form-data",
    )
    assert res_blank.status_code == 200
    body = res_blank.get_json()
    assert body["recognition"]["success"] is True
    assert body["saved_result"] is None
    assert list((tmp_path / "data" / "uploads").glob("*.jpg")) == []


def test_health_and_api_key_authentication(tmp_path: Path):
    app = create_app(
        config_path=tmp_path / "config.json",
        data_dir=tmp_path / "data",
        api_key="super-secret-token",
    )
    client = app.test_client()

    # /health stays open for load balancers / Docker healthcheck
    health = client.get("/health")
    assert health.status_code == 200
    assert health.get_json()["status"] == "ok"

    # Protected endpoints reject missing or invalid API key
    assert client.get("/api/diagnostics").status_code == 401
    assert client.get("/api/diagnostics", headers={"X-API-Key": "wrong"}).status_code == 401
    assert client.get("/api/diagnostics", headers={"X-API-Key": "super-secret-token"}).status_code == 200

    # Malformed image rejected with 400
    bad = client.post(
        "/api/gates/entry/recognize",
        headers={"X-API-Key": "super-secret-token"},
        data={"image": (io.BytesIO(b"not-an-image"), "bad.jpg")},
        content_type="multipart/form-data",
    )
    assert bad.status_code == 400


def test_gate_entry_and_exit_endpoints_with_tanzanian_plate(tmp_path: Path):
    app = create_app(
        config_path=tmp_path / "config.json",
        data_dir=tmp_path / "data",
        api_key="gate-key-123",
    )
    client = app.test_client()
    sample = Path("data/samples/tz-sample-t103abe.jpg")
    if not sample.is_file():
        pytest.skip("Sample Tanzanian plate not found.")

    with sample.open("rb") as fh:
        res_entry = client.post(
            "/api/gates/entry/recognize",
            headers={"X-API-Key": "gate-key-123"},
            data={"image": (fh, "entry.jpg"), "location_id": "1"},
            content_type="multipart/form-data",
        )
    assert res_entry.status_code == 200
    entry_data = res_entry.get_json()
    assert entry_data["gate_type"] == "entry"
    assert entry_data["detected"] is True
    assert entry_data["normalized_plate"] == "T103ABE"
    assert entry_data["snapshot_filename"]
    assert entry_data["event_id"]

    with sample.open("rb") as fh:
        res_exit = client.post(
            "/api/gates/exit/recognize",
            headers={"Authorization": "Bearer gate-key-123"},
            data={"image": (fh, "exit.jpg"), "location_id": "1"},
            content_type="multipart/form-data",
        )
    assert res_exit.status_code == 200
    assert res_exit.get_json()["gate_type"] == "exit"
    assert res_exit.get_json()["normalized_plate"] == "T103ABE"


def test_webhook_signature_and_delivery(monkeypatch):
    from services.webhook_service import compute_webhook_signature, deliver_scan_webhook

    captured = {}

    class DummyResp:
        status = 200
        def __enter__(self): return self
        def __exit__(self, *a): return False

    def fake_urlopen(req, timeout=5):
        captured["url"] = req.full_url
        captured["headers"] = dict(req.header_items())
        captured["body"] = req.data
        return DummyResp()

    monkeypatch.setattr("urllib.request.urlopen", fake_urlopen)
    payload = {"event_id": "evt-1", "normalized_plate": "T103ABE"}
    res = deliver_scan_webhook("https://smartpark.test/api/webhooks/anpr", payload, secret="wh-sec")
    assert res["delivered"] is True
    expected_sig = compute_webhook_signature(captured["body"], "wh-sec")
    assert captured["headers"].get("X-anpr-signature") == expected_sig


def test_monitoring_vehicle_counter_endpoint(tmp_path: Path):
    from PIL import Image

    app = create_app(
        config_path=tmp_path / "config.json",
        data_dir=tmp_path / "data",
        api_key="mon-key-99",
    )
    client = app.test_client()

    # Requires API key
    assert client.post("/api/monitoring/count").status_code == 401

    # Missing image or stream_url -> 400
    res_missing = client.post("/api/monitoring/count", headers={"X-API-Key": "mon-key-99"})
    assert res_missing.status_code == 400

    # Blank image -> 0 vehicles detected with valid annotated snapshot
    buf = io.BytesIO()
    Image.new("RGB", (640, 480), color=(240, 240, 240)).save(buf, format="JPEG")
    buf.seek(0)
    res_blank = client.post(
        "/api/monitoring/count",
        headers={"X-API-Key": "mon-key-99"},
        data={"image": (buf, "lot_empty.jpg")},
        content_type="multipart/form-data",
    )
    assert res_blank.status_code == 200
    body = res_blank.get_json()
    assert body["total_vehicles"] == 0
    assert body["breakdown"] == {"car": 0, "motorcycle": 0, "bus": 0, "truck": 0}
    assert body["snapshot_base64"]
    assert body["event_id"]

    # Health check reports vehicle_counter_ready = True
    health = client.get("/health").get_json()
    assert health["vehicle_counter_ready"] is True


