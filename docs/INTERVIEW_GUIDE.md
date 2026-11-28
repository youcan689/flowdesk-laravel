# Flowdesk 面試解說：Laravel SaaS 客服平台

## 30 秒介紹

「我用 Laravel 12 做了一個給科技新創與 SaaS 團隊使用的客服工單平台。它包含 owner、agent、customer 角色、工單建立與對話、狀態追蹤、站內和郵件通知、Sanctum REST API，以及 Docker Compose 部署起點。工單資料依登入者的工作區隔離，customer 也只能看到自己建立的工單。我另外寫 Feature Tests 驗證註冊、權限、工單通知、跨租戶隔離和邀請流程，並讓 GitHub Actions 每次 push/PR 執行測試。」

## 產品情境與接案價值

小型 SaaS 公司需要把客戶回報集中到可追蹤的工作流程。Flowdesk 可做為客服表單、狀態看板和團隊回覆紀錄的 MVP 起點。接案前要和客戶確認要處理的是內部客服、外部客戶入口或串接現有 CRM；要談清楚功能範圍、驗收條件、資料匯出/保存、維護費與部署責任。這個作品集展示技術能力，不代表已是可直接交付所有客戶的 SaaS 產品。

## 技術選擇

- **Laravel 12 / PHP 8.2+：** MVC、驗證、Eloquent、migration、排程與 queue 都能在同一技術堆疊展示。
- **Blade：** 讓 demo 少依賴前端建置；API 可供日後 Vue/React 前端使用。
- **SQLite / MySQL：** SQLite 方便本機測試，Docker Compose 提供 MySQL 8.4。
- **Sanctum：** 使用 Laravel 個人存取 token 保護 JSON API。
- **Queue notification：** 將寄信工作放入背景佇列，避免使用者請求同步等待郵件服務。

## 資料模型

```text
Organization * ─── * User (organization_memberships: role)
Organization 1 ─── * OrganizationInvitation
Organization 1 ─── * Ticket
User (requester) 1 ─── * Ticket
Ticket 1 ─── * TicketComment
```

`organization_memberships` 用唯一的 `(organization_id, user_id)` 約束避免重複加入，並保存 owner/agent/customer 角色。`users.organization_id` 是帳號目前使用的工作區；雖然 membership 可以容納多工作區，目前 UI/授權只支援一個 active workspace，還沒有工作區切換。工單編號透過 `(organization_id, number)` 複合 unique key 確保工作區內唯一。邀請只保存 token 的 SHA-256 雜湊，原始 token 只放在通知連結。

## 建立工單的請求流程

1. 登入者透過 `POST /tickets` 或 `POST /api/v1/tickets` 提交主旨、描述、優先級與類別。
2. Controller 用 Laravel Validator 驗證欄位；租戶 ID 與 requester ID 都從已驗證使用者取得，不信任前端傳入的組織或申請人。
3. Eloquent `organization->tickets()` 建立資料，狀態初始為 `open`。
4. 系統通知同工作區 owner/agent；通知使用 `ShouldQueue`，資料庫 notification 出現在通知中心，mail 由 queue worker 寄送。
5. 後續回覆與狀態更新再次檢查使用者角色與工單範圍。

## 多租戶隔離與角色權限

`Ticket::visibleTo($user)` 先限定 `organization_id`。若 active role 是 customer，額外限定 `requester_id`。控制器在執行查詢前也會檢查 membership；跨租戶工單找不到，因此回 404，避免洩漏該 ID 是否存在。Owner 管理成員與邀請；owner/agent 管理工單狀態和指派；customer 只能建立工單、看自己的工單和回覆。指派對象會再驗證必須是同工作區 owner/agent。

查詢 scope 與授權是兩道不同的防線：角色決定使用者可做什麼，tenant scope 決定資料的工作區範圍。成熟系統可把角色決策移到 Laravel Policy，並在每條新 API/Web 路徑加入跨租戶測試。

## 邀請安全

Owner 可發送 agent/customer 邀請。Token 使用安全亂數產生，資料庫保存 SHA-256 雜湊；原始 token 只出現在被邀請者的郵件。邀請七天過期且被接受後寫入 `accepted_at`，同一 token 無法再次使用。現階段已有帳號加入不同工作區被拒絕，因為尚未實作工作區切換。正式產品還應加上邀請/成員變更 audit log、撤銷邀請功能與更完整的通知退信處理。

## API

API 路徑位於 `/api/v1` 並使用 `auth:sanctum`。有目前使用者資訊、分頁/篩選工單、工單讀取與建立、客服更新狀態/指派、新增回覆。驗證錯誤回 422，無登入回 401，越權通常回 403，跨租戶資料回 404。版本前綴讓未來新增版本時可保留舊客戶端相容。

## 測試與 CI

`tests/Feature/SupportWorkflowTest.php` 的 11 個測試涵蓋：

- 註冊會在同一工作區建立 owner membership。
- Customer 列表只看自己的工單，不能編輯別人的工單。
- 跨工作區詳情回 404。
- Customer 建立工單或回覆會通知客服；客服回覆或改狀態會通知 requester。
- 不可把工單指派給其他工作區的 agent。
- Owner 邀請成功；token 只存 hash，接受後成員加入且 token 失效；過期邀請拒絕。
- Sanctum API 要求認證、隔離資料、驗證錯誤回 422、成功建立回 201。

執行 `php artisan test --compact`。GitHub Actions 在 push / pull request 執行 Composer 驗證、PHP 語法和路由檢查，再跑 PHPUnit。測試會用 Notification Fake 驗證通知派送，不會真的寄信。

## 背景通知、備份與 Docker

Mail 和 database notification 實作 `ShouldQueue`。正式寄信要設定郵件 provider 和 `QUEUE_CONNECTION=database`，並常駐執行 `php artisan queue:work`。開發時 mail log 只記錄信件內容，不會實際送達。

`app:backup-database` 支援檔案型 SQLite snapshot 和 MySQL `mysqldump --single-transaction`，gzip 後存放在 `storage/app/private/backups` 並保留最近 14 份；Laravel Scheduler 每日 02:15 執行。Docker Compose 提供 Apache/PHP、MySQL、worker 和 scheduler。此備份仍在同一 storage volume，正式環境需加異地/物件儲存並定期演練還原。對外部署也要設定 HTTPS、密鑰管理、錯誤監控、mail provider 和資料保留規則。

## 面試追問

**為什麼跨租戶回 404，而不是 403？**

對查詢範圍外的工單直接當成不存在，降低外部使用者用 ID 探測其他客戶資料的可能性。內部日誌仍可記錄有用診斷資訊。

**只靠 Controller scope 會不會有漏網路徑？**

有風險，因此目前集中在 `Ticket::visibleTo()`，同時 API 和 Web 查詢都使用它，並用 Feature Tests 驗證。後續會把權限策略抽至 Policy，並要求每個新增入口加授權和租戶測試。

**為什麼通知放 queue？**

郵件服務速度和可用性不應拖慢工單請求。Queue worker 背景處理寄送，資料庫通知仍可在站內呈現。正式維運要看 queue backlog/failed jobs 並設定 retry 和告警。

**如何避免邀請連結被猜到或重複使用？**

使用安全亂數 token，資料庫只存 SHA-256 雜湊；收到 token 時雜湊後查詢。並檢查 7 天期限與 `accepted_at`，接受後立即標記失效。

**系統目前能不能多工作區？**

Membership 資料表支援 user 和 organization 多對多，但 `users.organization_id` 仍表示目前工作區，現行 UI 不提供切換，而且邀請已有帳號加入不同工作區會被拒絕。若要正式支援，下一步要加入可授權的 workspace switch、session context、每條 query 的 tenant scope 測試。

**這能不能直接給客戶上線？**

它是接案 MVP 基底，適合先確認需求、部署 demo、共同定義驗收和補客戶特有串接。正式承接前要依個資/資安要求補 TLS、異地備份、還原演練、監控、寄信服務、權限稽核及維護合約。

## Demo 展示順序

1. Demo owner 建立工單並展示搜尋、狀態與指派。
2. 邀請客戶帳號，客戶建立及回覆自己的工單。
3. 客服回覆並改狀態，展示站內通知與資料庫記錄。
4. 用 API token 呼叫 `/api/v1/tickets`，再展示 unauthenticated / 跨租戶的測試。
5. 跑 `php artisan test --compact`，最後說明 Docker 與備份排程的部署需求和限制。
