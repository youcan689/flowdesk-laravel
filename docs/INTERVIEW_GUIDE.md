# Flowdesk 面試解說：多租戶 SaaS 客服工單平台

## 30 秒專案介紹

「我用 Laravel 12 做了一個給科技團隊使用的客服工單平台。使用者註冊時會建立自己的工作區；工單、回覆和儀表板都依工作區隔離。主要功能有工單建立、搜尋、狀態和優先級、回覆紀錄，以及以 Sanctum 保護的版本化 REST API。我把跨租戶資料隔離落實在工單的讀寫查詢，並用資料庫索引與唯一約束保護資料完整性。」

## 使用情境與價值

客戶用表單提交問題，支援人員依優先級和狀態追蹤，透過回覆紀錄保持上下文。科技公司通常需要把客戶問題接進產品和支援流程；把這套系統做成 SaaS，也能作為小型團隊的接案起點。專案主題符合近期台灣 Laravel/PHP 職缺常提及的 Laravel、資料庫、API、測試與部署能力。這是依職缺描述歸納的作品集方向，不代表作品集能保證錄取。

## 技術選擇

- **Laravel 12 / PHP 8.2+：** 使用成熟 MVC 框架，能展示路由、中介層、驗證、Eloquent 關聯和測試。
- **Blade：** 保持 demo 部署簡單，能專注呈現後端流程；未來可替換 Vue/React 前端而沿用 API。
- **SQLite 預設、MySQL 可用：** 讓面試官 clone 後快速執行；正式多使用者部署應改用 MySQL 或 PostgreSQL。
- **Sanctum：** 提供適合 first-party app 與個人存取 token 的輕量 API 認證。

## 資料模型

```text
Organization 1 ─── * User
Organization 1 ─── * Ticket
User (requester) 1 ─── * Ticket
Ticket 1 ─── * TicketComment
User 1 ─── * TicketComment
```

`users.organization_id` 表示使用者所在工作區；`tickets.organization_id` 是工單租戶邊界；`ticket_comments` 記錄回覆及作者。工單編號對每個組織唯一，因此資料庫有 `(organization_id, number)` 複合唯一索引。工單表包含組織/狀態/建立時間的複合索引和優先級索引，支援列表篩選與 dashboard 統計。

## 一次建立工單的流程

1. `POST /tickets` 進入登入保護的 web route。
2. Controller 驗證 subject、description、priority、category 的型別及允許值。
3. 組織從已驗證的 `request->user()` 取得，不接受 request body 指定組織。
4. Eloquent 關聯在該組織下建立工單，requester 由登入者設定，狀態預設為 `open`。
5. 回傳工單詳情頁；之後回覆也會先確認工單屬於登入者的組織。

## 多租戶隔離如何運作？

每個控制器先套用 `where('organization_id', $request->user()->organization_id)`，然後才依 ID 查工單。猜到另一位客戶的數字 ID 也會得到 404。建立資料時租戶 ID 來自登入 session/token 的使用者，不信任前端提交的 tenant ID。這是資料存取規則；更大型專案可以抽成全域 scope、repository 或 policy，並對所有新 query path 加跨租戶測試。資料表也有外鍵與複合唯一約束，減少無效關聯及重複工單編號。

**面試追問：**「只在 controller 寫 where 會不會漏？」會有漏寫風險。MVP 透過集中在 controller 的 scoped query 和隔離測試降低風險；生產版會將 tenant scope 抽成可重用的 query scope/service，新增安全測試並在 code review 檢查所有讀寫入口。不能只靠複雜 ID 或前端隱藏按鈕來保護資料。

## API 與驗證

API 掛在 `/api/v1`，以 Laravel Sanctum `auth:sanctum` 保護。`GET /me` 回傳目前使用者和工作區；工單列表支援分頁、狀態篩選；建立工單會回傳 201；單筆讀取同樣套用租戶條件。版本路徑預留日後非破壞性擴充空間。API request 會執行 Laravel Validator，因此錯誤資料會回 422。

## 資安與可靠性

- 密碼由 Laravel `hashed` cast 雜湊；登入後 session ID 重新生成，登出則清除 session 並輪替 CSRF token。
- 所有表單使用 CSRF token，所有輸入使用 Laravel validation。
- Blade 預設 escape 輸出，避免把使用者文字直接當 HTML 呈現。
- 工單查詢和建立都從登入身分推導組織，避免 IDOR / 跨租戶存取。
- 註冊時在 DB transaction 內建立組織與第一位使用者，避免只建立其中一筆。
- migration 以 foreign key、cascade 行為和複合 unique key 保護關聯完整性。

## 測試策略與目前邊界

Laravel PHPUnit 執行環境隨框架附上；這版尚未新增客服業務的 Feature Tests。上線前應先補三條核心路徑：同租戶建立與回覆、跨租戶讀取回 404、註冊同時建立新工作區；再延伸 API token 驗證、422 驗證錯誤、狀態轉換、分頁與 SQL 查詢數量測試。執行 `php artisan test` 可跑目前 Laravel 範本附的測試。

## 可能的延伸設計

- 新增 organization memberships / invitations 和 owner、agent、customer 角色，取代 MVP 的一個工作區一使用者假設。
- 新增 SLA 時限、標籤、指派、附件、通知、稽核事件和報表。
- 將郵件通知與 webhook 放進 queue，以 retry/backoff 及 idempotency 避免重複處理。
- 量測列表查詢並加 eager loading；大量工單時用 cursor pagination、全文索引及背景彙總。
- 加 Docker Compose、GitHub Actions、部署 health check、日誌與錯誤追蹤。

## 誠實說明 MVP 邊界

這個版本的註冊先為每個新帳號建一個工作區，尚未支援邀請其他員工加入同一公司、細部角色/權限、附件、郵件通知或正式部署。面試時可把這些說成 roadmap，並說明會先補 membership/authorization，再開放團隊使用。不要把尚未完成的功能說成已上線。

## 面試練習題

**Q：你負責了什麼？**

A：我完成需求拆解、Laravel 專案骨架、資料表關聯、登入註冊、工單流程、租戶隔離、API route、UI 和 README。這是作品集的個人實作；業務 Feature Tests 和部署列在下一階段，我會清楚區分已完成與 roadmap。

**Q：為什麼 404 而非 403？**

A：對跨租戶或不存在的工單都回 404，避免回應洩漏該 ID 是否屬於其他客戶。這是 API 的資訊揭露取捨，內部記錄可保留更多診斷上下文。

**Q：如何處理併發產生重複工單編號？**

A：編號由隨機字串產生並加上 `(organization_id, number)` unique constraint。資料庫是最後防線；若需要可讀遞增編號，會以組織 sequence row 在 transaction 內鎖定遞增，並對 unique conflict 做有限次 retry。

**Q：為何不直接做微服務？**

A：目前產品邊界小，Laravel 單體較容易本機啟動、交易一致且成本低。等通知、搜尋或 webhook 有獨立擴縮及部署需求，再透過 queue/event 拆分會更合適。

**Q：如果要讓一家公司多位員工共用？**

A：新增 organization_memberships 中介表，包含 organization_id、user_id、role，改由 membership 確認使用者是否有權進入工作區；授權集中至 Policy，並保留每個查詢的 organization scope。邀請透過有期限、一次性 token 並記錄 audit event。

## 作品集展示前檢查

1. 依 README 安裝並執行遷移、seed。
2. 用 demo 帳號建立工單、改狀態、回覆、搜尋。
3. 註冊第二個帳號，確認看不到 demo 工作區工單。
4. 為上列關鍵路徑新增 Feature Test 後執行 `php artisan test`。
5. README 加入自己部署的公開 demo URL 與截圖後再分享。
