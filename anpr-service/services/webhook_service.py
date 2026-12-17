"""Signed webhook delivery helper for SmartPark ANPR scan events."""

from __future__ import annotations

import hashlib
import hmac
import json
import logging
import urllib.error
import urllib.request
from typing import Any, Dict, Optional

logger = logging.getLogger("smartpark.anpr.webhook")


def compute_webhook_signature(payload_bytes: bytes, secret: str) -> str:
    """Compute HMAC-SHA256 hex digest for webhook payload verification."""
    return hmac.new(secret.encode("utf-8"), payload_bytes, hashlib.sha256).hexdigest()


def deliver_scan_webhook(
    webhook_url: str,
    event_payload: Dict[str, Any],
    secret: Optional[str] = None,
    timeout_seconds: int = 5,
) -> Dict[str, Any]:
    """POST a scan event JSON payload to Laravel with optional HMAC signature."""
    if not webhook_url:
        return {"delivered": False, "skipped": True, "reason": "No webhook URL configured."}

    body = json.dumps(event_payload, separators=(",", ":")).encode("utf-8")
    headers = {
        "Content-Type": "application/json",
        "User-Agent": "SmartPark-ANPR-Service/2.0",
        "X-ANPR-Event-Id": str(event_payload.get("event_id", "")),
    }
    if secret:
        headers["X-ANPR-Signature"] = compute_webhook_signature(body, secret)

    req = urllib.request.Request(webhook_url, data=body, headers=headers, method="POST")
    try:
        with urllib.request.urlopen(req, timeout=timeout_seconds) as resp:
            status = getattr(resp, "status", 200)
            logger.info("Delivered ANPR webhook event=%s status=%s", event_payload.get("event_id"), status)
            return {"delivered": 200 <= status < 300, "status_code": status}
    except urllib.error.HTTPError as exc:
        logger.warning("ANPR webhook HTTP error event=%s code=%s", event_payload.get("event_id"), exc.code)
        return {"delivered": False, "status_code": exc.code, "error": str(exc)}
    except Exception as exc:
        logger.warning("ANPR webhook delivery failed event=%s err=%s", event_payload.get("event_id"), exc)
        return {"delivered": False, "error": str(exc)}
