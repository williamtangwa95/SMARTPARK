# SmartPark Multi-Location Parking Management System

Production-oriented multi-location Parking Management System combining a **Laravel 13 + MySQL + Bootstrap 5 + jQuery/AJAX** business application with a standalone **Python Flask + Gunicorn + PaddleOCR (`rapidocr-onnxruntime`, Apache-2.0)** ANPR microservice optimized for Tanzanian single-line and two-line vehicle registration plates.

---

## Workspace Structure

```text
D:\PROJECT\smartpark\
├── web\                   # Main Laravel application (source of truth: auth, RBAC, locations, rates, capacity, sessions, payments, receipts, reports, audit logs)
├── anpr-service\          # Production Python Flask + Gunicorn + PaddleOCR (rapidocr-onnxruntime) microservice + Dockerfile & docker-compose.yml
└── .venv\                 # Local Python 3.12 virtual environment
```

---

## Local Windows Execution

### 1. Start Python ANPR Microservice (Port `8085`)
```powershell
cd D:\PROJECT\smartpark\anpr-service
..\.venv\Scripts\python.exe app.py
```
Verify health: `http://127.0.0.1:8085/health`

### 2. Start Laravel Web Application (Port `8000`)
```powershell
cd D:\PROJECT\smartpark\web
php artisan serve --host=127.0.0.1 --port=8000
```
Open: **http://127.0.0.1:8000/login**

### Demo Seeded Accounts (Password: `SmartPark@2026`)
| Role | Email | Scope |
|---|---|---|
| Super Admin | `admin@smartpark.tz` | System-wide |
| Business Owner | `owner@smartpark.tz` | All business locations (`Posta Central Parking`, `Kariakoo Plaza Parking`) |
| Location Manager | `manager@smartpark.tz` | `Posta Central Parking` only |
| Parking Attendant | `attendant@smartpark.tz` | `Posta Central Parking` gate operations |

### Switching Local Laravel to MySQL 8.0
1. Create the `smartpark` database in MySQL 8.0.
2. Update `web\.env` (`DB_CONNECTION=mysql`, `DB_DATABASE=smartpark`, `DB_USERNAME=root`, `DB_PASSWORD=<your_password>`).
3. Run:
   ```powershell
   cd D:\PROJECT\smartpark\web
   php artisan migrate --seed
   ```

---

## Automated Test Suites

### Laravel 25-Scenario Acceptance Suite
```powershell
cd D:\PROJECT\smartpark\web
php artisan test
```

### Python ANPR Microservice Suite
```powershell
cd D:\PROJECT\smartpark\anpr-service
..\.venv\Scripts\python.exe -m pytest -v
```

---

## Production Deployment (Linux VPS or Local Edge-PC Gate)

### 1. Deploy ANPR Microservice with Docker + Gunicorn
```bash
cd anpr-service
cp .env.example .env
# Set strong ANPR_API_KEY and ALLOWED_ORIGINS=https://smartpark.yourdomain.com
docker compose up -d --build
```
The container uses `opencv-python-headless` + `rapidocr-onnxruntime` + `gunicorn` (`2` workers × `2` threads) with an automatic `/health` check.

### 2. Deploy Laravel Backend with HTTPS (Nginx + Let's Encrypt)
- Point your domain (`https://smartpark.yourdomain.com`) to `web/public` over **HTTPS** (required for mobile/tablet browser camera access on Entry/Exit Gate screens).
- Configure `web/.env` with production MySQL credentials, `ANPR_SERVICE_URL`, matching `ANPR_API_KEY`, and Snippe merchant credentials (`SNIPPE_API_KEY`, `SNIPPE_WEBHOOK_SECRET`, `SNIPPE_CALLBACK_URL=https://smartpark.yourdomain.com/webhooks/snippe`).
- Run `php artisan migrate --force && php artisan config:cache && php artisan route:cache`.
