"""Production Gunicorn configuration for SmartPark ANPR & Vehicle Counter Microservice.

Tuned for 50+ concurrent municipal parking branches:
- Scales workers to available CPU cores (default: min(8, max(2, cpu_count)))
- Caps OpenMP / ONNXRuntime threads per worker so concurrent scans do not thrash CPU
- Recycles workers periodically (max_requests) to keep RAM usage flat 24/7
"""

import os

# Prevent thread oversubscription across Gunicorn worker processes
os.environ.setdefault("OMP_NUM_THREADS", "1")
os.environ.setdefault("OPENBLAS_NUM_THREADS", "1")
os.environ.setdefault("MKL_NUM_THREADS", "1")

_default_workers = max(2, min(8, os.cpu_count() or 2))

bind = f"{os.environ.get('HOST', '0.0.0.0')}:{os.environ.get('PORT', '8085')}"
workers = int(os.environ.get("GUNICORN_WORKERS", str(_default_workers)))
threads = int(os.environ.get("GUNICORN_THREADS", "2"))
worker_class = "gthread"
timeout = int(os.environ.get("GUNICORN_TIMEOUT", "60"))
graceful_timeout = 30
keepalive = 5
max_requests = int(os.environ.get("GUNICORN_MAX_REQUESTS", "1000"))
max_requests_jitter = 100
loglevel = os.environ.get("LOG_LEVEL", "info")
accesslog = "-"
errorlog = "-"
# Load ONNX models per worker after fork to avoid cross-process ONNXRuntime mutex contention
preload_app = False
