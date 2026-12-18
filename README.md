# T20 Predictor — Isolated PHP + Flask Backend

An isolated, Postman-ready **PHP 8.3 + Flask ML** backend for the **T20 Performance and Win Predictor** academic project.

- **PHP Backend (`backend-php/`)** runs on **port `8000`** and serves as the sole entry point for Postman/clients. It handles REST routing, CORS, input validation, user registration/login (Bearer tokens), prediction history persistence (SQLite), and request orchestration.
- **Flask ML Service (`ml-service/`)** runs internally on **port `5001`** and serves the three pre-trained XGBoost models (`batting_model.json`, `bowling_model.json`, `win_model.json`) with native SHAP feature contributions (`pred_contribs`).

> Both services are completely isolated from `t20-predictor/` and do not communicate with it.

---

## Architecture

```text
Postman / Client (http://localhost:8000)
        │
        ▼
┌───────────────────────────────────────────┐
│  PHP 8.3 REST API (backend-php, :8000)    │
│  • Auth & Sessions (SQLite)               │
│  • Model Catalog & Input Validation       │
│  • Prediction History CRUD (SQLite)       │
│  • CORS & Request Orchestration           │
└───────────────────┬───────────────────────┘
                    │ Internal HTTP (127.0.0.1:5001 or http://ml-service:5001)
                    ▼
┌───────────────────────────────────────────┐
│  Flask ML Microservice (ml-service, :5001)│
│  • XGBoost Batting, Bowling & Win Models  │
│  • SHAP Feature Contributions             │
└───────────────────────────────────────────┘
```

---

## Project Structure

```text
.
├── .github/workflows/
│   ├── backend-ci.yml          # PHP (php -l, PHPStan, PHPUnit) + Flask (pytest)
│   └── integration-e2e.yml     # Docker Compose full-stack E2E quality gate
├── backend-php/
│   ├── public/index.php        # PHP HTTP entry point
│   ├── src/                    # Config, Database, AuthService, Validation, Router, etc.
│   ├── tests/ApiTest.php       # PHPUnit test suite
│   ├── composer.json
│   ├── phpstan.neon
│   ├── phpunit.xml
│   ├── Dockerfile
│   └── .dockerignore
├── ml-service/
│   ├── models/                 # batting_model.json, bowling_model.json, win_model.json
│   ├── tests/test_api.py       # Pytest suite
│   ├── app.py
│   ├── constants.py
│   ├── requirements.txt
│   ├── Dockerfile
│   └── .dockerignore
├── compose.yaml                # Multi-container orchestration (bridge network)
├── .env.example                # Environment variable template
└── README.md
```

---

## Run Locally (Flask on Windows + PHP on WSL Ubuntu)

### Terminal 1 (Windows CMD) — Start the Flask ML Service (`:5001`)

From `c:\Users\hq143\Documents\php-backend`:

```cmd
cd ml-service
python -m venv venv
venv\Scripts\activate.bat
python -m pip install -r requirements.txt
python -m flask --app app run --host 0.0.0.0 --port 5001
```

Flask runs on port `5001` (listening on `0.0.0.0` so WSL Ubuntu can reach it). Open `http://127.0.0.1:5001/health` to confirm it is up. Leave this terminal running.

### Terminal 2 (WSL Ubuntu) — Install PHP Dependencies, Run Checks & Start PHP API (`:8000`)

From `/mnt/c/Users/hq143/Documents/php-backend`:

```bash
cd backend-php
composer install
composer lint
composer stan
composer test
ML_SERVICE_URL="http://$(ip route show | awk '/default/ {print $3}'):5001" php -S 0.0.0.0:8000 -t public
```

> **Windows Firewall Note:** If `GET http://localhost:8000/health` still reports `"ml_service": "unreachable"`, allow port `5001` in an **Admin PowerShell** on Windows:
> ```powershell
> New-NetFirewallRule -DisplayName "Allow Flask 5001" -Direction Inbound -LocalPort 5001 -Protocol TCP -Action Allow
> ```

Verify in Postman on Windows: `GET http://localhost:8000/health`

---

## Run with Docker Compose

Start **Docker Desktop** first (wait until it shows **Engine running**), then run:

**Windows CMD:**
```cmd
copy .env.example .env
docker compose up -d --build
```

**WSL / Linux / macOS:**
```bash
cp .env.example .env
docker compose up -d --build
```

- PHP API is exposed at `http://localhost:8000`
- Flask ML service runs internally on `ml-service:5001` over the `t20_net` bridge network
- Check status: `docker compose ps`
- Stop and clean up: `docker compose down`

---

## Postman API Reference (`http://localhost:8000`)

### 1. Health Check
- **Method & URL:** `GET http://localhost:8000/health`
- **Response (`200`):**
```json
{
  "status": "ok",
  "service": "php-backend",
  "ml_service": "ok",
  "models": ["batting", "bowling", "win"]
}
```

### 2. Model Catalog (Input Ranges & Examples)
- **Method & URL:** `GET http://localhost:8000/api/models`

### 3. Predictions (Openly testable; include `Authorization: Bearer <token>` to link to your user)

#### Batting Prediction
- **Method & URL:** `POST http://localhost:8000/predict/batting` (or `/api/predict/batting`)
- **Body (JSON):**
```json
{
  "balls": 20,
  "fours": 3,
  "sixes": 2,
  "strike_rate": 150
}
```

#### Bowling Prediction
- **Method & URL:** `POST http://localhost:8000/predict/bowling`
- **Body (JSON):**
```json
{
  "fours": 3,
  "sixes": 1,
  "balls": 24,
  "economy": 8
}
```

#### Chase Win Probability Prediction
- **Method & URL:** `POST http://localhost:8000/predict/win`
- **Body (JSON):**
```json
{
  "target": 180,
  "score": 95,
  "wickets": 2,
  "balls_bowled": 66
}
```

### 4. User Registration, Login & Profile (SQLite + Bearer Token)

- **Register:** `POST http://localhost:8000/api/auth/register`
```json
{
  "name": "Huzaifa",
  "email": "huzaifa@example.com",
  "password": "password123"
}
```
- **Login:** `POST http://localhost:8000/api/auth/login`
```json
{
  "email": "huzaifa@example.com",
  "password": "password123"
}
```
- **Current User:** `GET http://localhost:8000/api/auth/me` (Header: `Authorization: Bearer <token>`)
- **Logout:** `POST http://localhost:8000/api/auth/logout` (Header: `Authorization: Bearer <token>`)

### 5. Prediction History Records

- **List all records:** `GET http://localhost:8000/api/predictions`
- **Filter by model:** `GET http://localhost:8000/api/predictions?model=win`
- **List only my records:** `GET http://localhost:8000/api/predictions?mine=true` (Header: `Authorization: Bearer <token>`)
- **Get single record:** `GET http://localhost:8000/api/predictions/1`
- **Delete own record:** `DELETE http://localhost:8000/api/predictions/1` (Header: `Authorization: Bearer <token>`)

---

## GitHub Actions CI/CD

- **`.github/workflows/backend-ci.yml`**: Runs on changes to `backend-php/` or `ml-service/`. Executes `composer lint` (`php -l`), `composer stan` (PHPStan level 6), `composer test` (PHPUnit), and `pytest` for the Flask ML service.
- **`.github/workflows/integration-e2e.yml`**: Builds and starts both containers via `docker compose up -d --build` and runs automated end-to-end API assertions against `http://127.0.0.1:8000`.
