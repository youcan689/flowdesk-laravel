# Flowdesk — Laravel SaaS 客服工單平台

Flowdesk 是面向科技新創與 SaaS 團隊的 Laravel 12 客服平台作品集。它展示團隊角色、工單生命週期、租戶隔離、通知佇列、Sanctum REST API、Feature Tests、GitHub Actions 與 Docker Compose 部署流程。

## 功能

- 註冊建立工作區並成為 owner；owner 可邀請 agent 或 customer，邀請 token 僅存 SHA-256 雜湊且七天過期、一次使用。
- customer 建立與追蹤自己的工單；owner / agent 查看工作區工單、更新狀態、優先級、類別並指派客服。
- 工單回覆、資料庫與郵件通知（Laravel Queue），以及通知中心。
- Web 工單介面與 `/api/v1` Sanctum 認證 JSON API。
- `php artisan app:backup-database` 壓縮備份 SQLite 或 MySQL，保留最近 14 份；每日 02:15 排程執行。
- 11 個 Feature Tests 涵蓋註冊、工單建立、租戶/客戶資料範圍、回覆通知、狀態轉換、邀請安全與 API 驗證。

## 技術

Laravel 12 · PHP 8.2+ · SQLite / MySQL 8 · Blade · Sanctum · PHPUnit · Queue · Docker Compose · GitHub Actions

## 本機啟動

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

開啟 `http://127.0.0.1:8000`。Demo 帳號：`demo@flowdesk.test` / `password`。執行測試：`php artisan test`。

若要實際寄送邀請或工單郵件，設定 `.env` 的 mail transport、`QUEUE_CONNECTION=database`，並啟動 `php artisan queue:work`。本機預設 mail log 可在 `storage/logs/laravel.log` 查看內容；佇列工作不會自行寄出。

## Docker Compose

Docker Compose 提供 PHP/Apache、MySQL、queue worker、scheduler。請在自己的部署機器設定強密碼，不要把 `.env` 或 `.env.docker` commit：

```bash
cp .env.docker.example .env
cp .env.docker.example .env.docker
# 在 .env 與 .env.docker 填入相同的 DB_PASSWORD / DB_ROOT_PASSWORD
docker compose run --rm app php artisan key:generate --show
# 將上一步產生的 APP_KEY=base64:... 填入 .env.docker
docker compose up -d --build
```

服務預設在 `http://localhost:8080`。排程備份寫入 `storage/app/private/backups` 的 Docker storage volume；請另外把備份複製到異地或物件儲存並定期演練還原。正式網域應在反向代理設定 HTTPS，並使用祕密管理服務與受管資料庫。部署前先做資料庫備份，再執行 migration。

## API

在本機可用 `php artisan tinker` 為使用者建立 Sanctum token：

```php
App\Models\User::where('email', 'demo@flowdesk.test')->first()->createToken('portfolio-demo')->plainTextToken;
```

以 `Authorization: Bearer <token>` 傳送。

| 方法 | 路徑 | 說明 |
|---|---|---|
| GET | `/api/v1/me` | 目前帳號與工作區 |
| GET | `/api/v1/tickets?status=open` | 分頁、工作區範圍工單 |
| POST | `/api/v1/tickets` | 建立工單 |
| GET | `/api/v1/tickets/{id}` | 工單與對話 |
| PATCH | `/api/v1/tickets/{id}` | 客服更新狀態、優先級或指派 |
| POST | `/api/v1/tickets/{id}/comments` | 新增回覆 |

所有路徑需要 Sanctum 登入。客戶只能讀自己的工單，客服角色可以讀工作區內工單；跨工作區工單回 404。

## 測試與 CI

`php artisan test --compact` 執行 Feature Tests。GitHub Actions 在 push / pull request 時安裝依賴、檢查 Composer 與 PHP 語法、載入 routes，並執行完整測試。

## 架構與限制

工作區租戶上下文由登入者 `organization_id` 推導，工單查詢透過 `Ticket::visibleTo()` 限制工作區，customer 再限制 `requester_id`。組織成員角色在 `organization_memberships`；現階段一個帳號只選擇一個 active workspace，尚未提供多工作區切換。邀請採 SHA-256 token hash、七天有效與 accepted_at 一次性消耗；通知是 queued mail + database notification。

本專案是可展示及延伸的 MVP，不含正式 SaaS 商業營運。正式客戶上線前，仍需 HTTPS、異地備份/還原演練、監控與告警、信件供應商設定、權限稽核、速率限制及上線維運。它可作為小型客服流程接案起點，但接案前需與客戶明確定義範圍、驗收、個資保存與維護費用。

面試邏輯與常見追問請見 [`docs/INTERVIEW_GUIDE.md`](docs/INTERVIEW_GUIDE.md)。
