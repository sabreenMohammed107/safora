# Safora Project Guide

Read this before changing business logic or pages. Everything outside the `<laravel-boost-guidelines>` block below is hand-written project knowledge; the block itself is managed by Laravel Boost — do not edit it.

## 1. Product overview

SAFORA is a bilingual (Arabic RTL default, English LTR), multi-tenant SaaS for food-safety compliance for Saudi food businesses. HACCP is live; ISO 22000 is planned (Sprints 10–12, separate `iso_*` tables).

- **Admin side** (`/admin`): SAFORA staff. Guard `admin`, model `App\Models\Admin` (+ `AdminRole`, `is_super_admin`). Manages clients, requests, plans, staff/roles, and the HACCP master libraries.
- **Client portal** (`/portal`): company users. Guard `client`, model `App\Models\ClientUser` (role `owner` | `member`, optional `ClientRole`). Sees the libraries filtered by the company's allowed sectors and fills records per branch.
- **Agent area** (`/agent`): sales agents. Guard `agent`, model `App\Models\Agent` (code AG-001, `referral_code`), created by admins at `admin/agents` (`can:agents.manage`, own menu section). An agent adds clients (`ClientRegistrationService::createByAgent()`, pending, with `requested_plan_id` / `requested_cycle` that pre-fill the approval form) or brings them through `/r/{referral_code}` (`ReferralController`, session key → `register(..., $referredBy)`), and manages their branches/users with `ClientAccountService`. `clients.agent_id` links a client to its agent (`source = agent`); every `{client}` agent route goes through `agent.client` (others' clients → 404). Approving/rejecting/suspending stays admin-only. An agent opens an **active** client's portal the same way an admin does (`Agent\ClientPortalController`, `agent.clients.portal`, buttons on «عملائي» and the client page): the agent's own hidden support account (`client_users.agent_id`, cascade on agent delete), banner «أنت داخل كوكيل», «العودة لبوابة الوكيل» returns to `agent.clients.show`; `EnsurePortalAccess` ends the visit if the agent signs out, is deactivated or loses the client. Timeline event `agent_opened_portal`; audit actor = the agent. Commission and agent discounts are deferred (add columns on `agents` / an `agent_commissions` table keyed by `clients.agent_id`).
- The skeleton `web` guard and `App\Models\User` are unused.
- **Tenancy:** `Client` (company) → many `ClientBranch` (sites).
  - Company level: subscription, plan, users, roles, PRP customisations, raw & packaging materials.
  - Branch level: products, HACCP links, records, form headers, HACCP team, process flows, hazard analysis, HACCP plans.
- **Plans:** exactly two, seeded by `database/seeders/PlanSeeder.php` (`Plan::HACCP`, `Plan::ISO`). ISO includes HACCP via `Plan::includedPlan`. Each plan has `PlanModule` rows (enum `App\Enums\PlanModule`). Admin can edit plans but not add/delete them.
- **Pricing:** `App\Services\PricingService` → `PriceQuote`. Plan price + extra branches − discount %, + VAT (`config/safora.php` `vat_rate`, 15%), SAR, computed in integer halalas.
- **Sectors:** a `SectorCategory` grants a set of `Sector`s (resolved live); a client may get extra sectors (`client_sectors`, `SectorSource` granted/added). Products belong to sectors; a product with `client_id` is private to that client.
- **Payment after approval:** public registration asks monthly / annual (HACCP plan → `requested_plan_id` / `requested_cycle`, pre-filled on approval). Approval creates an **unpaid** subscription (`subscriptions.paid_at` null; free = paid at once). Until paid, `portalBlock()` = `PortalBlock::Unpaid` → `portal.payment` (amount from `PricingService`, SAFORA's bank details from `settings` key `bank_transfer`, edited on `admin/plans` «بيانات التحويل البنكي», reference `CL-1001-{subscription id}`). The owner presses «أكملت الدفع» → paid at once, no admin approval (`SubscriptionPayments::confirmByClient()`, timeline `payment_confirmed`, approvers + agent notified `client_paid`). Admins can record a payment by hand on the client page (`admin.clients.payment`, `can:clients.approve`, `payment_recorded`, owners notified). Admin / agent visits are never held on the payment screen. No gateway yet. Subscriptions from before this were marked paid (`payment_method` legacy).
- **Violations (portal «المخالفات», red menu item):** `Violation` (`violations`, VIO-0001 per company, branch, violator number, date/time, place, description, photos / videos on the private disk listed in `media`, immediate action). `ViolationService`: an employee with `violations.report` reports in the open branch → owners + that branch's users with `violations.manage` are notified (`violation_reported`); the manager takes the corrective action outside the system and records it (`portal.violations.resolve`) → closed, reporter notified (`violation_resolved`). Reporters see only their own; managers their branch; files are served by `portal.violations.media` after `canView()`. Not tied to a plan module. Default roles: manager report + manage, user report (also backfilled by the migration).
- **Agent teams:** `agents.parent_id` (null = main account = the agency). Main accounts add members on «فريقي» (`agent.team.*`, middleware `agent.main`); members sign in on their own, see all the agency's clients (`Agent::agency()` / `agencyId()`; `clients.agent_id` is always the main account, referrals by a member count for it) and stop when the main account is deactivated (`canSignIn()`). Admin lists show main accounts only (`Agent::main()`); the agent page lists the team. Agent notifications go to the whole active team (`Agent::activeTeam()`).
- **Mailbox (all three areas, `{admin,agent,portal}.mailbox.*`, one `MailboxController`, views `mailbox/*`):** real-mail style threads with To / CC, files (private disk, `mail_attachments`), reply / reply all / forward, per-person folders (`mail_participants`: unread, important, star, archive, trash), read receipts (`mail_recipients.read_at`), drafts saved while typing (`mail_drafts`), «تعليم الكل كمقروء», «مهم / عاجل» (red bell notice). `App\Services\Mailbox\RecipientDirectory` is the rule set of who may write to whom (picker tokens `admin:1`, `team`, `client:3`, `branch:5`, `client_user:9`, `agency:2`, `agent:7`, `all_agents`, `my_clients`); «فريق SAFORA» (`team`) reaches admins with `mailbox.team`. `Mailbox::send()` never lets one thread hold two client companies: a send that spans several is split into one thread per company (BCC-like; the client's own agent joins its company's copy). Each recipient gets `SaforaNotice` `mail_received(_important)`. Mail tables are not audited (one `mail_sent` event instead). The portal mailbox is closed (403) during an admin / agent visit. «ترجمة إلى …» on a message from someone else: `{area}.mailbox.translate` → `App\Services\Mailbox\MessageTranslator` (Arabic ↔ English by letter count, Claude via `ClaudeClient`, `config('assistant.translation')`, model `claude-opus-5-5` at low effort with server-side refusal fallback), cached 30 days only, never stored on the message; the panel is labelled as a temporary machine translation of an original in the other language. Off without `ANTHROPIC_API_KEY` (or `MAIL_TRANSLATION_ENABLED=false`).
- **Employees & certificates (portal «العاملون والشهادات», HACCP pack after PRPs, plan module `Prp`):** `Employee` (`employees`, EMP-001 per company, per branch, not a portal account (optional `client_user_id`), `national_id` encrypted and shown masked, deactivated never deleted, `is_food_safety_officer`), `EmployeeHealthCertificate` (number, issuer, dates, scan; no medical fields; a renewal is a new row, the longest-running counts), `EmployeeTraining` (course, date, provider, result, `expires_on` = date + course validity unless given, group sessions share `session_code` and one file), `TrainingCourse` (`client_id` null = SAFORA library TRN-01…, seeded by the migration via `TrainingCourseSeeder`, edited at `admin/haccp/trainings` under `can:haccp.manage`; a company's own CT-01… added by owners on the portal courses screen; `audience` = `TrainingAudience` decides who must hold it). `App\Services\Employees`: `EmployeeRegister` (reads: visibility by branch, `EmployeeSummary` standing valid/expiring/expired/missing against the admin's alert window `settings.employees.alert_days` (default 30), branch overview for the admin / agent client pages, expired-certificate counts for the sidebar badge and the agent's «عملائي»), `EmployeeService` (writes, private-disk files under `clients/{id}/employees/`, timeline events), `ExpiryAlerts` (`safora:employees:expiry-alerts`, scheduled daily 07:00 in `routes/console.php`: owners + the branch's `employees.manage` users get `employee_document_expir*` once per stage — window, 7 days, expired — kept in `alert_stage`). Permissions `employees.view` / `employees.manage` (managers both, users view). Routes `portal.employees.*` (bindings: `employee` by code, `certificate`, `training`, `trainingCourse` = the company's own only); changes need the employee's branch open. Courses are shown as catalogue cards (`partials/training-course-card`, shared with the admin library; cover = `icon` + `color` from `TrainingCourse::ICONS` / `COVERS`, `description`, `topics` one per line, `hours`) and each has a course page `portal.employees.courses.show` (by code: who holds it, expired, missing); «الشهادات الصحية» = `portal.employees.certificates.index` (ID-card style card per employee). Demo data: `DemoEmployeeSeeder` (15 employees per company with certificates, trainings and a CT-01; local seeding; on a server `db:seed --class=DemoEmployeeSeeder --force`). «غير مسموح بالتعامل مع الغذاء» is a warning only.
- **Daily monitoring (portal «المراقبة اليومية», HACCP pack after «خطط الهاسب», plan module `Ccp`):** every CCP / OPRP hazard of the branch product plans is a control point (`App\Services\Monitoring\MonitoringBoard::points()`, key `productId|stage|hazard`, from `BranchPlanRows::controlPoints()`); per-branch settings in `monitoring_points` (active, `MonitoringFrequency` round / hours / daily / weekly, officer, location, order), the default frequency from the library limit (`stage_critical_limits.monitoring_frequency` / `monitoring_hours`, admin limit form). A **quality officer** (new default role `quality_officer`, `monitoring.record`) records a round (`portal.monitoring.round`, `MonitoringService::recordRound()`): `MonitoringReading` (`monitoring_readings`, MR-00001 per company, limit snapshot, `within_limit` judged by `MonitoringEvaluator`, same rules in the round's `window.monitoringRow`); a deviation needs the immediate action and the product decision (`ProductDisposition` release / rework / destroy / hold) taken by the officer; a hold stays open until the officer decides (`readings.release`); the manager (`monitoring.manage`) only follows up and notes («المتابعة»). Sign-off per company (`clients.monitoring_approval` none / daily / weekly + `monitoring_approval_day`, owner only): without it a day locks at its end, with it when signed (`monitoring_approvals`); a locked reading is corrected only by a manager, always with a reason (`corrections` JSON). Branch round times / grace minutes / default officer on `client_branches.monitoring_*`; SAFORA's defaults in `settings.monitoring` (admin «متابعة المراقبة» `admin.haccp.monitoring.*`, also a list of clients at risk). `MonitoringAlerts` (`safora:monitoring:alerts`, every 15 minutes in `routes/console.php`): late round → officers, ×2 → managers, 3 h → owners, once per stage (`monitoring_alerts`); holds over a day; sign-offs due after 09:00. Times in `config('safora.timezone')` (Asia/Riyadh; the app stays UTC). Members may cover more branches (`client_users.extra_branch_ids`, team form; `ClientUser::memberBranchIds()` / `coversBranch()`). Demo data: `DemoMonitoringSeeder` (every active company with an open portal: an officer + manager per branch, products for branches with no control point, sign-off daily / none / weekly in turn, 14 days of rounds through `MonitoringService` with deviations, one open hold, a missed round, sign-offs, one correction; no notifications; on a server `db:seed --class=DemoMonitoringSeeder --force`). Cards on the admin / agent client pages (`partials/monitoring-overview`), a column in the agent's «عملائي» (`partials/monitoring-activity`), home card «مهام المراقبة اليوم».
- **Company logo:** `clients.logo_path` (private disk), uploaded by owners on «حسابي» (`portal.account.logo`), printed as a data URI (`Client::logoDataUri()`) in the PRP form print header instead of the SAFORA wordmark.
- **Client lifecycle:** public registration or admin "new client" (`ClientRegistrationService::register()` / `createByAdmin()`, admin owner password is temporary) → pending → approve/reject → suspend/reactivate (`ClientApprovalService`, `ClientStatus`, throws `InvalidClientStatusTransition`). `clients.source` = `ClientSource` website/admin/agent. Admin "opens the portal as admin" (`ImpersonationController`): signs in the admin's own hidden support account in that company (`client_users.admin_id`, `ClientUser::supportAccountFor($client, $admin|$agent)`, owner-level access, excluded from `Client::users()`/`owner()` (scope `companyUsers()`: no `admin_id`, no `agent_id`), owner rules, plan limits and portal sign-in); audit log and client timeline attribute its work to the admin or agent (`AuditLogger::asAdmin()` returns whoever is behind the account). `PortalSession::startVisit()` marks the visit (`IMPERSONATOR_KEY` + `IMPERSONATOR_TYPE_KEY` = agent), `impersonator()` / `isAgentVisit()`. Any new query on `client_users` must exclude both columns.

## 2. Stack & commands

- Laravel 13, PHP 8.4, `spatie/laravel-translatable`, PHPUnit 12 (not Pest). MySQL locally (`DB_DATABASE=safora`), SQLite `:memory:` in tests.
- Frontend: Blade + Alpine 3 + Tailwind v4 (CSS-first, no `tailwind.config.js`) + Font Awesome 6, Vite 8. No Livewire/Inertia/Vue/React.
- `composer dev` (serve + vite), `composer test`, `php artisan test --compact tests/Feature/XTest.php`, `vendor/bin/pint --dirty --format agent`, `npm run build`.
- Seeding: `DatabaseSeeder` runs Plan → Sector → SectorCategory → Product → HaccpProgram → HaccpForm (176 EIB forms) → HaccpLibrary → HazardLibrary → Admin; in `local` also DemoClient, DemoStaff, DemoHaccpPlan, DemoEmployee, DemoMonitoring. Source data in `database/seeders/data/`.
- Artisan: `haccp:hazards:associate`, `haccp:forms:translate`, `haccp:library:translate` (fills missing English in the libraries, PRP content and the reference plans from the three glossaries; run it on the server after a glossary change), `safora:seed:export` then `safora:seed:merge-plans` (reference data, §3).

## 3. Domain model map (`app/Models`)

**Core, tenancy, billing**
- `Plan`, `PlanModule`, `Subscription` (cycle, discount, start/end, `isExpired()`).
- `SectorCategory`, `Sector`, `ClientSector` (pivot), `Product`.
- `Client` (code `CL-1001`, status, category, extraSectors, `subscription`, branches, users, roles, `owner`, materials, documents, activityLogs).
- `ClientBranch` (users, `products` via `branch_products`, haccpLinks) — deactivated, never deleted.
- `ClientUser` (`hasPermission()`, `accessibleBranches()`, `portalBlock()`, concern `ManagesPasswords`), `ClientRole` (`DEFAULTS` branch_manager/branch_user, `isWithinPermissionsOf()`).
- `ClientDocument` (private disk), `ClientRequest` (product requests, code CPR-0001), `ActivityLog` (per-client business timeline, rendered via `lang/*/activity.php`), `AuditLog` (system-wide, append-only audit trail), `Admin`, `AdminRole`.

**HACCP admin libraries**
- Raw-material library cards `admin/haccp/raw-materials` (`RawMaterialLibraryController`, read-only, from `RawMaterialLibrary::catalogue()`; the same data feeds the plans' «إضافة مادة من المكتبة»).
- `HaccpProgramGroup` ↔ `SectorCategory` (client sectors: hospitals, restaurants…, **not** the food `Sector`s) many to many (`haccp_program_group_category`; the old food-sector table `haccp_program_group_sector` is no longer read), edited as one matrix at `admin/haccp/program-sectors` (`ProgramGroupSectorController`, menu sub-item under PRPs, audited as `program_sectors_updated`). The portal follows it live: `HaccpProgram::visibleTo($client)` (index, search, `PortalCounts::programs()`, the `prpProgram` / `prpForm` bindings → 404) shows only the groups linked to the company's `sector_category_id`; a sector without links (or a company without one) sees no programs, only a notice. Records and facility versions of a hidden group are kept, left out of the counters (`HaccpRecord::visibleTo()`), and come back with the link. A new category starts with no links; any new portal query on programs / forms must use the scope.
- `HaccpProgramGroup` (7) → `HaccpProgram` (PRP-01…PRP-22, route key `code`, `ProgramStatus`) → `HaccpForm` (e.g. `PRP-05-F09`, `layout_type` = `FormLayout` (10 layouts), `config` JSON, soft deletes).
- `HaccpCriticalLimit` (CL-0001…, operator + min/max, soft deletes) ← `HaccpControlPoint` (CP-0001…, `ControlClass` CCP/OPRP/pending, S×L, decision & monitoring JSON).
- `HaccpPlanTemplate` (per product, JSON tables, `sectors`), `HaccpPlanRef` (shared plan sections), `HaccpTraceTemplate` (TR-…, 11 tabs).
- `Hazard` (HZ-B-001…, `HazardGroup`, soft deletes) → `HazardAssociation` (sector / product / step type + default S×L), `ProcessStepType`.

**Reference data (from the seed workbook, admin `admin/reference/*`, `can:haccp.manage`)**
- `Sector` keys are now `SEC-01…SEC-17`. Older library data still names the 28 prototype sectors; `SectorSeeder::LEGACY_KEYS` / `SectorSeeder::key()` map them (used by SectorCategory, HaccpLibrary and DemoClient seeders).
- **A product is a HACCP plan. There are no process templates** (removed with workbook v7): each product has its own stages.
- `StorageType` (DRY, CHILLED…). `Product` → exactly one sector + one storage type (required) (+ batch_code, activity, recall_example) → `stages()`.
- `ProductStage` (`product_stages`, P001-S01…, sequence, `next_stage_id`, `is_conditional`) → `StageHazard` (`stage_hazards`: general hazard, S, L, `score()` = S×L, `StageHazardClass` CCP/OPRP/PRP, control measure) → `StageCriticalLimit` (`stage_critical_limits`, 011-LC-0045-1 = product 011, card LC-0045, option 1; options on one card are alternatives, one `is_default`; operator `>=`/`<=`/`range`/`Validated`, value(s), unit, time, monitoring/responsible/correction/verification; `summary()` → "≥ 72 °C · ≥ 15 s").
- `Product::resequenceStages()` renumbers and relinks after every stage change; `Product::nextStageCode()`; `StageCriticalLimit::nextCard($product)`.
- `GeneralHazard` (LH-01…, group nullable = mixed) ↔ `Hazard` (HZ-…) via `general_hazard_hazard`.
- The product page (`admin/reference/products/show`) is the whole plan: plan table (`products/partials/plan-table`, one row per stage hazard, ✏️ dialog → `PlanRowController` saves S, L, class, control measure and the default limit together), flow diagram (`products/partials/flow-diagram`), and the stage editor (stages, hazards per stage, limit alternatives). Routes: `admin.reference.products.{stages,stages.hazards,stages.hazards.limits,plan-rows}.*`, scoped to the product.
- Data pipeline: `php artisan safora:seed:export [xlsx]` (default `docs/seed/SAFORA_Seed_v7.xlsx`) → `database/seeders/data/reference/*.json` → `SectorSeeder`, `StorageTypeSeeder`, `ProductSeeder`, `ProductStageSeeder`, `GeneralHazardSeeder` (+ stage hazards), `StageCriticalLimitSeeder` (bulk upserts). English names come from the hand-kept `database/seeders/data/reference/translations_en.csv` (Arabic → English; missing = Arabic fallback).
- New-plans workbooks (`docs/seed/SAFORA_Seed_New_Plans_Dec2026.xlsx`: products N001…, stages PN001-S01…, limits N001-L01-1) are appended by `php artisan safora:seed:merge-plans [xlsx]` (`App\Services\Haccp\PlanWorkbookMerger`): products are numbered from the decisions' `first_product_number` (401: room for products added in the admin, which take max + 1; PRD-0401…, related product's batch/activity/recall copied), stages renumbered P401-S01…, hazards with identical wording reuse one code, limits get cards `401-LC-nnnn-k` (several limits on one hazard = alternatives; none → option 0), every CCP/OPRP gets a card. Review decisions (skipped products, renames + English, sectors, junk stages, hazard aliases/types, skipped or wrong limits) live in `database/seeders/data/reference/merges/{workbook}.json`. Merged rows carry `source`/`source_id`; re-running replaces them with the same codes. **`safora:seed:export` rewrites the files from the main workbook only — always run `merge-plans` after it.**
- Delete guards: sectors / storage types with products, products used by a branch, and general hazards used at a stage cannot be deleted (flash `error`).
- **Admin assistant + plan drafts** (ported from the cruise project's chat, `docs/AI_CHAT_FROM_CRUISE.md`): a floating chat (`components/admin-assistant`, `adminAssistant()` in `resources/js/admin-assistant.js`) for `haccp.manage` admins, on when `ANTHROPIC_API_KEY` is set (`config/assistant.php`, kill switch `ASSISTANT_ENABLED`). `App\Services\Assistant`: `ClaudeClient` (Messages API over `Http::`), `AgentLoop` (tool rounds; thinking blocks go back only within the current turn, fixed history window, 400 retried without thinking), `ToolRegistry` + `Tools/*` (read the library, write only drafts), `SystemPrompt`. Conversations in `assistant_conversations` (session token). Its first skill drafts the HACCP plan of a new product, from a description (built on a similar library product) or an uploaded seed-workbook-layout `.xlsx` (`WorkbookDraftReader`, sheets 01/02/03/04/06, one draft per product, max 10). Drafts are `PlanDraft` (`plan_drafts`, DRF-0001, JSON `data`); **every change goes through `Haccp\Drafts\PlanDraftBuilder`**, which keeps the rules: each item has an origin (excel row / similar product code / admin / assistant), the assistant's own items are `suggested` until the admin accepts them, a limit value only comes from the workbook or is copied from a library limit by code (`copy_limit`; no operation takes a value from the model). `DraftGapFinder` (no AI) suggests stages / hazards most similar products have, S×L medians and limits to copy. Review page `admin/reference/plan-drafts/{code}` (accept / reject / remove, product details); «إنشاء المنتج» → `PlanDraftCommitter` creates the product, accepted stages, hazards (accepted new hazards become LH-xx), limits and option-0 cards through Eloquent (audited). `WorkbookReader` (`App\Services\Spreadsheet`) is the xlsx reader the seed commands share.
- S×L classification: `RiskClassRule` bands (`risk_class_rules`: min/max score → CCP/OPRP/PRP, null = None), edited as one set at `admin/reference/risk-classes` (menu after storage types; default bands from `RiskClassRuleSeeder`, seeded only when empty). `App\Services\Haccp\RiskClassifier::resolve()` is applied in `PlanRowRequest` and `StageHazardRequest`: a covered score overrides the posted class; an uncovered or unrated one keeps the manual class. Saving with "reclassify" rewrites every rated `stage_hazards.plan_class` (not the limits' `control_class`), then `StageLimits::addMissingCards()` gives every CCP/OPRP hazard without a limit an empty option-0 card (bulk insert, not audited), so "every CCP/OPRP hazard has a card" keeps holding.

**Portal product HACCP plans (11_ClientCenter, product-driven)**
- Every branch product is a HACCP plan. A branch reads the SAFORA plan (`product_stages` → `stage_hazards` → `stage_critical_limits`) until its first change copies it into `BranchProductPlan` (`branch_product_plans`: one JSON snapshot per branch + product, `base_signature` = SAFORA plan fingerprint at copy time → "updated by SAFORA" flag; restore deletes the copy). Logged as `plan_copied` / `plan_restored`.
- `App\Services\Haccp\PlanSlice` is the plan as plain data, keyed by codes (stage `P001-S03`, hazard = stage + `LH-xx`, limit `001-LC-0045-1`), with all edits (add/move/delete stages, hazards, limit alternatives, plan row, one default per card). `ProductPlans` builds SAFORA slices in batches, copies/edits under a row lock, detects outdated copies, document numbers (`HACCP-{batch}-{nnn}`). `BranchPlanRows` derives the CCP/OPRP, limits and hazard-card lists. Its caches reset per request (controllers outlive requests).
- Controllers `Portal\ProductPlan*`, `PlanHazardController`, `PlanLimitController`, `PlanControlPointController` (concern `WorksOnProductPlans`: products in view = open branch, or all accessible branches read-only). Routes `portal.product-plans.*`, `portal.plan-hazards.index`, `portal.plan-limits.index`, `portal.plan-controls.index`; `{planProduct}` binds by product **code** (always pass `$product->code` to `route()`), reads need gate `haccp.plans.view` (HACCP in the plan), writes `can:haccp_plans.manage` + an open branch that makes the product. S×L classes go through `RiskClassifier` like the admin requests.
- Plan document «بيانات الخطة»: `Portal\ProductPlanDocumentController` (`portal.product-plans.document*`, read `haccp.plans.view`, `document.update`/`document.restore` under `can:haccp_plans.manage` + open branch), button on the plan page. Same 14 sections as the admin's (`partials/plan-document/sections` shared with `admin/haccp/product-plans/show`, script `haccpPlanPage` with `lockStructure`: the flow/hazards/CCP/OPRP partials use `structEdit`). `App\Services\Haccp\BranchPlanDocuments`: stages, hazards and limits from the branch plan (`ProductPlans`), never edited here; document control, description, raw materials and the site tables (team, PRP matrix, verification: `SITE_TABLES`, `partials/plan-document/site-table`) are SAFORA's until the branch saves a `BranchPlanDocument` (`branch_plan_documents`, `base_signature` → «updated by SAFORA», logged `plan_document_copied` / `plan_document_restored`).
- Traceability: `Portal\ProductTraceController` (`portal.product-trace.*`, `can:traceability.manage`), a trace file per branch product. The branch reads SAFORA's file (`ProductTraceDocument::build()`: `product_trace_files`, else the template) until its first save keeps a `BranchTraceFile` (`branch_trace_files`, logged `trace_copied` / `trace_restored`). The forms and script are shared with the admin screen (`partials/trace-file/*`, `ProductTraceDocument::formSchema()`).
- The legacy `portal.haccp.*` module screens (manual linking to the old template libraries) and the Codex plan builder screens (`haccp-plans`, `haccp-team`, `process-flows`, `product-descriptions`, `raw-materials`, `packaging-materials`, `hazard-analysis`) are no longer in the portal menu; their routes and records are kept.

**Portal HACCP data**
- `HaccpRecord`: one record of a PRP form (`form_id`/`form_code`) **or** of a linked module section (`module`/`ref_id`/`section`); `data` JSON, draft/submitted, `nonconforming`, soft deletes.
- `HaccpFormHeader` (one per branch+form), `HaccpProgramCustom` + `HaccpProgramRevision` (company's own PRP version), `HaccpBranchLink` (branch ↔ library row, type plan/ctrl/limit/trace), `HaccpSeedMark` (section filled from template once).
- Codex plan builder: `HaccpTeamMember`, `RawMaterial` / `PackagingMaterial` (company codes RM-001 / PK-001 via `HasClientCode`), `ProductDescription` (allergens derived from raw materials), `ProcessFlow` → `ProcessStep` (rework link), `HazardAnalysis`, `HaccpPlan` (`HaccpPlanStatus` draft/approved; reads team/description/flow/analysis live) → `HaccpPlanControl` → `CcpReading` (`within_limit` auto).

## 4. Access control & tenancy (check this for every business change)

- Permissions are enums: `App\Enums\AdminPermission` and `App\Enums\ClientPermission`. Every `ClientPermission` maps to a `PlanModule` via `module()` — a client user only has a permission if their plan includes the module.
- `app/Providers/AppServiceProvider.php`: `registerPermissionGates()` turns every enum value into a Gate ability (`Gate::before`) and defines `haccp.module`; `registerTenantBindings()` scopes route-model binding to the signed-in user's `client_id` (another tenant's id → 404). Clients only resolve active programs/forms.
- Controllers additionally check that records belong to the **open branch**. `Portal/Concerns/RequiresBranch.php`: "all branches" mode is read-only.
- `App\Services\PortalSession` (scoped singleton): selected branch, all-branches mode, impersonator.
- Policies: `AdminPolicy`, `AdminRolePolicy`, `ClientRolePolicy`, `ClientUserPolicy` — no privilege escalation (can't grant more than you have; only owners manage owners; only super admins touch super admins).
- **Audit trail:** `App\Services\AuditLogger` (hooked in `AppServiceProvider::registerAuditTrail()`) records every Eloquent created/updated/deleted/restored plus login/logout/failed login/impersonation/registration, HTTP requests only (not console/seeders). Passwords and hidden attributes are masked; bookkeeping-only updates (timestamps, `last_login_at`, remember token) are skipped. Read-only page `admin/audit-logs` (`can:audit.view`); `AuditLog` throws on update/delete.
- **Developer account:** `admins.is_developer`, set only by `php artisan safora:developer {email}`. Holds every permission, is excluded by `Admin::visible()` (staff list, `activeSuperAdmins`, `{staff}` binding → 404), never audited, and kept out of client timelines and `reviewed_by`. Any new admin listing must use `->visible()`.
- **Show password (demo / test sites only):** `SAFORA_SHOW_PASSWORDS` (`config('safora.show_passwords')`, default off). While on, `ManagesPasswords` keeps an encrypted copy of every portal user's and agent's password in `readable_password` (never for admins or support accounts; older accounts at their next sign-in, in `LoginRequest`), and admins who manage the accounts (`clients.accounts` / `agents.manage`) get an eye button (`partials/show-password` → `admin.clients.users.password.show`, `admin.agents.password.show`, audited as `password_viewed`). A copy is shown only if it still matches the hash. `php artisan safora:passwords:recover` fills accounts still on the seeded demo password; before real clients sign in, turn the option off and run it with `--forget`.
- Middleware (`bootstrap/app.php`): `SetLocale` + `SecurityHeaders` on web; aliases `portal.access` (→ blocked page or start session), `admin.active`, `password.change:{guard}`.
- `ClientAccountService`: branch/user rules under a row lock (last branch, last owner, `max_sites` / `max_users`).
- `HaccpModule` enum (plan/ctrl/limit/trace) maps each portal module to its permission, plan module, and library model.

## 5. Where business logic lives

- `app/Services`: `ClientAccountService`, `ClientApprovalService`, `ClientRegistrationService`, `ClientSectorService`, `PricingService`, `ProductRequestService` (approval grants the sector and adds the product to the branch), `PortalSession`.
- `app/Services/Forms`: `FormConfigNormalizer` (whitelist trust boundary for studio configs), `LayoutConverter` (layout → record fields), `RecordValidator` (status + nonconformity), `FormTranslator`, `FormText` (`FormText::in()` picks locale text), `StandardForms`, `TrendChart`.
- `app/Services/Haccp`: `BranchLinks`, `ModuleForms`, `ModuleSeeder`, `LibrarySchema`, `TableNormalizer`, `LibraryTranslator`, `ProgramContent`, `DecisionTree` (CCP/OPRP/PRP), `HazardAnalysisService`, `HazardAssociationImporter`, `HaccpPlanBuilder` (12 Codex steps, change-since-approval).
- Validation: `app/Http/Requests/{Admin,Portal,Auth}` + shared requests and `Concerns/ReadsTranslations`. There is no `app/Actions`.
- Rule: `app/Rules/SaudiCrNumber.php`.

## 6. Routes (`routes/web.php` only)

- `/` → `/portal`; `POST /locale/{locale}` (`locale.update`).
- **Admin** — prefix `admin`, names `admin.`, middleware `auth:admin, admin.active, auth.session, password.change:admin`. Each group guarded by `can:<AdminPermission>` (clients.view/approve/suspend/documents/impersonate/accounts/sectors, plans.manage …). HACCP libraries under `admin/haccp/*` (`admin.haccp.*`) with `can:haccp.manage`: programs, forms (+status/copy/print/map), limits, points, trace, hazards (+associations), plans (+shared). Assistant: `admin.assistant.{message,upload,reset}` (`can:haccp.manage`, `throttle:assistant`, 404 when off); drafts `admin.reference.plan-drafts.{index,show,update,destroy,decide,remove,commit}`.
- **Portal** — prefix `portal`, names `portal.`, middleware `auth:client, auth.session, password.change:client`, then `portal.access`. Groups: home/account/branch switch, branches, `prp.*` (`prp.access` + `records.*`), products (`products.update`, `products.destroy` = remove one product from the open branch), product-requests, product plans (`product-plans.*`, `plan-hazards`, `plan-limits`, `plan-controls`), `product-trace.*` (`can:traceability.manage`), subscription, team members/roles. Legacy, off the menu but kept: `haccp/{module}` (`can:haccp.module,module`, records CRUD + `records.sync`) and the Codex plan builder (`raw-materials`, `packaging-materials`, `product-descriptions`, `haccp-team`, `process-flows`, `hazard-analysis`, `haccp-plans` — all `haccp_plans.manage`).
- Use `php artisan route:list --name=portal.haccp` (etc.) rather than guessing.

## 7. Frontend conventions

- Layouts are anonymous components in `resources/views/components/layouts/`: `base` (sets `<html lang dir>`), `admin` (dark sidebar nav, `@can` gating, `eyebrow`/`heading`/`intro` props, `actions` slot), `portal` (impersonation banner + `<x-portal-sidebar>`), `auth`.
- Portal nav is built in `app/View/Components/PortalSidebar.php` and follows mockup 11 exactly (details in §9a): home, products, HACCP pack (PRPs, employees, plans, monitoring, hazards, limits, trace), ISO pack (8 ISO items, locked / *soon*), then product requests and «حسابي». Branches, team and subscription have no menu item: «حسابي» (`portal/account`) lists them and links to their screens. Badges come from `App\Services\PortalCounts` (scoped; also feeds the home page). Admin nav lives in `components/layouts/admin.blade.php`.
- **Top bar (all three areas):** `<x-topbar-actions area="admin|agent|portal">` = language menu, notifications bell (latest 6, unread count, mark all read) and the user menu (profile, notifications, sign out). The sidebars no longer carry the user, language or sign-out. Portal profile = «حسابي» `#me`; inside a portal visit the support account's email is hidden (`show-email`).
- **Notifications:** Laravel database notifications (`notifications` table, `Notifiable` on `Admin`, `Agent`, `ClientUser`), one class `App\Notifications\SaforaNotice` (translation key under `lang/*/notifications.php` + params, relative URL, icon, tone). `App\Services\Notifier` decides recipients: approvers (`clients.approve`, visible, active) ← new clients and product requests; owners + requester ← request decisions; the client's agent ← approve/reject/suspend/reactivate; owners ← approval. Developer and support accounts are never notified; notification rows are not audited. Routes `{admin,agent,portal}.notifications.{index,open,read-all}` → `NotificationController` (works on `$request->user()` only).
- Shared Blade: `resources/views/components/*` (`flash`, `credentials-card`, `locale-switcher`, `permission-matrix`, …) and `resources/views/partials/*` (branch fields, user fields, login fields, password form, status toggle).
- Styling: Tailwind v4 `@theme` tokens in `resources/css/app.css` (`ink`, `canvas`, `brand` #fd8118, emerald/rose/amber/teal + deep/soft, `shadow-card`) and component classes `.card .lbl .fld .fld-error .btn-primary .btn-dark .btn-ghost .btn-danger .nav-link .pill .topbar-btn .topbar-menu .topbar-menu-item`. Reuse them; don't invent new palettes. Buttons are outlined at rest (primary = orange border, white fill) and fill with a small lift on hover — don't hand-write orange-filled buttons (`bg-brand text-ink`), use `btn-primary` with size utilities.
- RTL: use logical utilities (`ms-`, `me-`, `ps-`, `start-`, `border-s`) and `rtl:` / `ltr:` variants (e.g. `rtl:rotate-180` on arrows). Never hard-code left/right.
- Alpine: inline `x-data` objects; shared helpers are put on `window` inside `@once` (e.g. `window.libraryTable` in `admin/haccp/library/table-editor.blade.php`). `resources/js/app.js` boots Alpine and holds the shared components `liveForm()` (a form saved over AJAX as JSON: `x-data="liveForm({ failed: '…' })" @submit.prevent="submit()"`, `errors`/`error('name.ar')`, `message`; on success it calls `refreshLiveRegions()`, which re-reads the page and swaps every `[data-live="key"]` element, used by the portal plan's stage form) and these two: `listSearch()` (live list filter — mark rows `data-search="…"`, optional `data-search-group`, use `<x-search-input />` + `<x-search-empty />`; folds Arabic hamza/ة/ى/harakat and case; spread it to combine: `x-data="{ open: false, ...listSearch() }"`) and `portalShell` (portal layout: mobile drawer + desktop sidebar collapsed to icons, saved in localStorage `safora_portal_sidebar_collapsed`, applied early as `html[data-sidebar=collapsed]` → Tailwind variant `collapsed:`, used as `lg:collapsed:…`).
- Translatable content: JSON `{ar,en}` columns via spatie (falls back to ar); editors use an ar/en toggle.

## 8. Localization

- `config/safora.php` `locales`: ar (rtl, default), en (ltr). `SetLocale` stores locale in session and syncs to the account. Note `config/app.php` defaults to `en`; `.env.example` sets `ar`.
- Matching files in `lang/ar` and `lang/en`: accounts, activity, admin, clients, common, critical_limits, employees, flows, forms, haccp, haccp_plan, hazards, library, materials, modules, monitoring, permissions, plans, portal, product_plans, products, prp, reference, requests, team, trace. `lang/ar` additionally has auth, pagination, validation.
- **Always add a key to both languages.** New permission → also label it in `lang/*/permissions.php`.
- **Names typed by people are bilingual too** (the English interface must show no Arabic data). Companies, branches, people, cities and roles keep what was typed in the column and an optional English twin `{field}_en` (`clients.company_en`, `contact_name_en`; `client_branches.name_en/city_en/address_en/manager_en`; `employees.name_en/job_title_en`; `client_users`, `admins`, `agents` `name_en` (+ `title_en`, `city_en`); `admin_roles` / `client_roles` `name_en`, `description_en`). Trait `HasEnglishText` (`ENGLISH_TEXT`) returns the English in the `en` locale when filled; **forms and copies use `typed($field)` / `getAttributes()`**, never the accessor, or English lands in the Arabic column. Form field: `partials/bilingual-input` (typed field + «EN» field). Partial selects must add the `_en` column (`'branch:id,name,name_en'`).
- `App\Services\Translation\EnglishFiller` gives missing English after the response (`app()->terminating`, models in `NAMES` + the reference `LIBRARY`): glossaries first, then Claude (`EnglishTranslator`, `config('assistant.english_fill')`, off without `ANTHROPIC_API_KEY` or with `ENGLISH_FILL_ENABLED=false`, off in tests via `phpunit.xml`). Typed English is never replaced. `php artisan safora:english:fill [--dry-run]` fills what is still missing (run it on the server after a deploy that adds data).
- Stored copies of names (timeline `properties`, notification `params`) are `NameText::of($model)` = `{ar, en, ref}`; `ActivityLog::description()` / `SaforaNotice::localizedParams()` read them per reader (`NameText::in`, the `ref` picks up English added later). Mail To/CC labels read the record live (`Recipient::labelText`). Plan-draft notes and reasons are stored as `PlanDraftBuilder::message($key, $params)` and shown with `PlanDraftBuilder::say()`. Lists join with `__('common.list_separator')`, never a hard-coded «، ». What stays as entered: audit-log values, mail and violation texts (mail has «ترجمة»), record entries, uploaded workbook data in drafts.

## 9. Page map: mockups → Blade

The design source is `docs/html-assets/*.html` — self-contained Arabic prototypes (Tailwind CDN, Alpine, localStorage, no shared assets). Specs in `docs/sprints/` (`03_BUSINESS_RULES.md` = business rules, `04_DATA_MODEL.md`, `05_SPRINTS.md` = roadmap, `06_I18N.md`).

| Mockup | Implemented by |
|---|---|
| `0_HACCPCenter.html` (PRP command center) | `admin/haccp/programs.blade.php`; admin shell `components/layouts/admin.blade.php` |
| `1_Dashboard.html` (ISO 22000 center) | **not built** (Sprint 10) |
| `2_FormBuilder.html` (form studio) | `admin/haccp/forms/*` (HACCP only; `std=iso` not built) |
| `3_MonthlyGridLog.html` | **not built** (engine has `matrix_month` layout) |
| `4_IncidentsCAPA.html` | **not built** |
| `5_HACCPPlans.html` (every product is a plan: 14 sections, raw materials, edit mode) | `admin/haccp/product-plans/*` (`ProductPlanDocument`, `product_plan_details`, raw-material library `database/seeders/data/reference/raw_materials.json` via `RawMaterialLibrary`); fixed sections read `HaccpPlanRef`. Legacy templates `admin/haccp/plans/*` are off the menu |
| `6_TraceabilityRecall.html` (a trace file per product, TR-F01…F11) | `admin/haccp/product-trace/*` (`ProductTraceDocument`, `product_trace_files`; no row = generated from the template). Legacy `admin/haccp/trace/*` is off the menu |
| `7_SectorManagement.html` ("full files") | **not built**; «الملفات الكاملة» removed from the admin menu at the client's request |
| `8_CoreSOPs.html` | **not built** |
| `9_CriticalLimits.html` (product stage limits by sector) | `admin/haccp/critical-limits/index` (`CriticalLimitBoard`, `LimitDisplay`; writes through `StageLimits`). Legacy CL library `admin/haccp/limits/*` is off the menu |
| `10_CCPLibrary.html` | `admin/haccp/points/*` |
| `12_Products.html` (products = HACCP plans: list + plan view with plan table, flow diagram and stage editor) | `admin/reference/products/*` (main menu entry) |
| `13_Sectors.html`, `14_StorageTypes.html`, `15_GeneralHazards.html`, `16_RiskClasses.html` — all five pages (with 12) are identical copies of one shared template except `<title>`, the header comment and `const PAGE`; edit one and copy to the others. The workbook data is in the shared `reference-data.js` (≈7 MB); browser edits are saved as small tables + S×L bands (`risk`) + per-product plan slices under `safora.reference.v2` | `admin/reference/{sectors,storage-types,risk-classes,general-hazards}/*` |
| `11_ClientCenter.html` (admin clients + portal; the admin pages share `<x-client-center-tabs>`: clients · requests · sector categories (`admin/categories/index`, `can:categories.manage`) · plans; uses the 17 `SEC-xx` sectors and 360 workbook products, old keys mapped by `secKey()`) | admin: `admin/clients/*`, `admin/requests/index`, `admin/plans/index`; portal: `resources/views/portal/*`, screen by screen in **§9a** |

Seed data workbook: `docs/seed/SAFORA_Seed_v7.xlsx` (Arabic; CSV copy `SAFORA_Seed_v7_CSV.zip`; v6 kept for history). Sheets: 01 360 products, 02 3513 product stages (P001-S01…), 03 hazard library (`LH-xx` → `HZ-*`), 04 9584 stage hazards (S, L, class), 05 control plan (1691 CCP/OPRP rows), 06 6619 critical-limit options, 07 17 sectors, 08 storage types, 09–10 Saudi regulatory scopes and product ↔ scope links, 11 data issues (open decisions). Imported: 01–04, 06, 07, 08. Not yet: 05 control plan, 09–10 regulatory scopes.

New-plans workbook: `docs/seed/SAFORA_Seed_New_Plans_Dec2026.xlsx` (Arabic + some English; CSV copy `SAFORA_Seed_New_Plans_Dec2026_CSV.zip`), 112 client HACCP plans, merged on top of v7 by `safora:seed:merge-plans` (§3) with the decisions in `database/seeders/data/reference/merges/SAFORA_Seed_New_Plans_Dec2026.json`. Same sheets as v7 plus 12 duplicates found inside the workbook and 13 overlap with the v7 products. Result: 110 products PRD-0401…PRD-0510 (N018 = copy of N017, N079 = flow only: skipped), 1394 stages (31 column headers / placeholders read as stages dropped), 236 new hazards LH-047… (no `HZ-*` links yet; 20 codes merged into existing ones), 2729 stage hazards, 1097 limit rows. Reference totals after the merge: 470 products, 4907 stages, 282 hazards, 12313 stage hazards, 7716 limit rows. Open review items: 68 products overlap v7 products (kept as separate products, e.g. 22 BUSU cakes ↔ PRD-0032 كيك), most new limits are text only, ~1200 stage hazards have no S×L, 178 stages and 86 hazards are English only, 43 merged products have no batch code.

Not built from mockup 11: compliance dashboard, the ISO pack screens (8 ISO items are in the menu, locked or *soon*; «الإجراءات والنماذج» was removed on request), the plan records workspace (the PRP records grid is built, see the `ws.formCode` row in §9a). The HACCP center menu's "general hazard library" opens `admin/reference/general-hazards` (mockup 15); the old HZ library `admin/haccp/hazards` is off the menu. Built with **no** mockup (off the menus): portal Codex plan builder (`portal/haccp-plans`, `haccp-team`, `process-flows`, `hazard-analysis`, `product-descriptions`, `materials`) and admin `haccp/hazards`.

## 9a. Client portal = mockup 11 (read before touching any portal screen)

The client portal must look and behave like the CLIENT PORTAL part of `docs/html-assets/11_ClientCenter.html` (admin → «دخول كعميل»). The user compares them side by side, so **before changing a portal screen, open the mockup next to the app and compare**. Serve the mockups with `php -S 127.0.0.1:8123 -t docs/html-assets` (the browser pane can't open `file://`); in the mockup, `Alpine.$data(<root>).goTab('<key>')` jumps to a tab.

| Mockup tab (`portalMenu` key) | Route / view | Notes |
|---|---|---|
| shell | `components/layouts/portal.blade.php`, `components/portal-sidebar.blade.php`, `components/portal-nav-item.blade.php`, `App\View\Components\PortalSidebar` | White top bar (company, open branch, `x-topbar-actions`; mobile adds the menu button for the drawer) — asked for by the client, not in the mockup. Branch strip («الفرع الحالي» + branch buttons) only with 2+ branches or all-branches mode. Impersonation banner on top. |
| menu | `PortalSidebar` | Exactly: الرئيسية, المنتجات · حزمة الهاسب (برامج المتطلبات الأولية PRPs, العاملون والشهادات, خطط الهاسب, المراقبة اليومية, مكتبة المخاطر, الحدود الحرجة والحرارة, التتبع والاستدعاء) · حزمة الأيزو (8 ISO items, locked by plan / *soon*; the mockup's «الإجراءات والنماذج» was removed on request, don't add it back) · طلبات المنتجات, حسابي. Badges from `App\Services\PortalCounts` (scoped): products in view, active programs, products (plans/trace), hazard cards, limits **with a value**, pending requests. **Do not add** branches/team/subscription or the legacy/Codex screens back to the menu. |
| `home` | `portal.home` → `Portal\HomeController`, `portal/home.blade.php` | «مرحباً X / بوابة {company}» + category; subscription card (plan, cycle, end date, days left, period bar); ≤30 days warning; 4 counters (قطاعاتي, منتجات الفرع, الإجراءات, سجلات النماذج); branch comparison for owners with 2+ branches (in every branch); food-safety data (`PortalCounts::safety()`, all limits); «وحدات بوابتك» (all `PlanModule`s in the mockup order, «متاحة في خطتك» / «متاحة في {plan}»). Arabic plan names already start with «خطة». |
| `products` | `portal.products.index` → `Portal\ProductController`, `portal/products/index.blade.php` | One card: «كل قطاعاتي» tab first and default (`sector=all` / no param: every allowed sector, sector badge per card, one save covers them all), then sector tabs (chosen/total, «ممنوح»/«مضاف»), search + تحديد الكل / إلغاء التحديد, two-column product grid (green when chosen, English name under), side list «منتجات الفرع» grouped by sector with plan link and ✕ (`products.destroy`). Saving is a button (the mockup saves instantly). All-branches mode: read-only, no `products[]` inputs. «+ إضافة قطاع» (owners, open branch): dialog of the sectors not yet allowed → `portal.sectors.store` adds them **instantly, no request** (`ClientSectorService::addByClient()`, source `added`, timeline `sectors_added`); a sector the company added shows «أضفت هذا القطاع لحسابك · إزالة القطاع» → `portal.sectors.destroy` (key in the body: keys may contain «/»), which also drops its products from the branches. Granted / category sectors can't be removed from the portal. The dialog search also matches product names via `portal.products.catalog` (`App\Services\ProductCatalog`: every active sector, catalogue + own private products only, Arabic folding + light stemming) and shows «يطابق: …». The request form (`product-requests`) runs the same search while the name is typed and offers `portal.products.adopt` (owner: adds the sector first; `products.manage`: open branch only). |
| `prp` | `portal.prp.*` → `Portal\PrpController`, `portal/prp/index.blade.php` | Lead text with program count, 4 counters («نسخة المنشأة n / total»), search + group tabs (Alpine), cards with «قالب SAFORA / نسخة منشأتك · إصدار v / مراجع داخلياً» and «n نموذج · m سجل». |
| `ws.formCode` (PRP form records) | `portal.prp.forms.show` → `Portal\FormWorkspaceController`, `portal/prp/workspace.blade.php` + `partials/grid-script` (`window.prpGrid`), `App\Services\Forms\RecordGrid` | One-line «رأس النموذج» bar (opens the header form); toolbar: filters with counts (الكل/اليوم/ناقصة/عدم مطابقة, in the browser), live search, «اليوم n», «إضافة في سطر», «إضافة بنموذج» (→ `records.create`), «نسخ آخر سجل», «طباعة». Excel-like grid: fx bar (cell ref + full value, two-way), column letters, 📌 pins (localStorage per form, carried to new rows), saved rows read-only until ✏️ / F2 / double-click, always one empty new row. Enter saves the row as JSON through `records.store` / `records.update` (same `RecordValidator`, 422 → per-cell errors; no open branch → 409), Tab, ↑↓, Ctrl+D, Esc. Loads the latest `RecordGrid::LIMIT` records. Reference tables with no records show their seed rows as unsaved «من القالب» rows. |
| `haccp` | `portal.product-plans.*` | One card per branch product (product-driven plans, see §3). The plan page's dark «بيانات الخطة» button opens the plan document (`portal.product-plans.document`, §3). |
| `hazards` | `portal.plan-hazards.index` | Hazard cards from the branch plans. |
| `limits` | `portal.plan-limits.index` → `Portal\PlanLimitController` | 3 counters (shown, CCP, temperature), sector panel (all + sectors with temperature count), filters as links (الكل/CCP/OPRP, حرارة, «المراحل بلا رقم n»). **Default lists only limits with a value**; `blank=1` lists the ones without. Cards grouped per product (standard/deviation, alternatives, details, footer code · group · hazard · S×L); ✏️ goes to the stage in the product plan. |
| `ctrl` (from home) | `portal.plan-controls.index` | CCP / OPRP list; the sidebar highlights «خطط الهاسب». |
| `trace` | `portal.product-trace.*` → `Portal\ProductTraceController` | Card per branch product (TR-{code} · batch, sector, dark «السجلات» button, the 11 forms). File screen = shared `partials/trace-file/*` (see §3). |
| — (not in the mockup, asked for by the client) | `portal.employees.*` → `Portal\EmployeeController`, `EmployeeRecordController`, `TrainingCourseController`, `portal/employees/*` | «العاملون والشهادات» in the HACCP pack after PRPs (red badge = active employees with an expired / missing health certificate): list (counters, officer banner, tabs, search), employee form, profile (certificate + renew dialog, required courses, training dialog), group session, training matrix, courses, print register, CSV. Home card «شهادات وتدريب تنتهي قريباً». |
| `requests` | `portal.product-requests.*` | One card: lead + «طلب إضافة منتج جديد» toggles the form (opens on `#new` / errors), list below. |
| `account` | `portal.account.edit` → `Portal\AccountController@edit` | بيانات المنشأة · me (+ «تعديل بياناتي»: name, language, password) · الفروع (add/edit/stop → `portal.branches.*`) · المستخدمون والصلاحيات (→ `portal.team.*`, roles on the team page) · الاشتراك والدخول (→ `portal.subscription`) · المستندات. Branch/team/subscription pages highlight «حسابي». Admin inside the portal sees a notice instead of the me/password form (never the support account's internal email). |

Legacy screens that are **not** the mockup (keep off the menu, don't extend them for the portal UI): `portal.haccp.*` (old template libraries, empty for the 17 `SEC-xx` sectors) and the Codex plan builder (`haccp-plans`, `haccp-team`, `process-flows`, `product-descriptions`, `raw-materials`, `packaging-materials`, `hazard-analysis`).

## 9b. Deploying to the server

Hosting is shared cPanel with no npm (inode limit). Steps, in order:
1. Tests green, `vendor/bin/pint`, `npm run build`. Commit, fast-forward `main`, push `main` (only with the user's go-ahead).
2. If `public/build` changed (new CSS/JS hash): zip `public/build/*` locally and upload it with cPanel File Manager **opened at `~/safora/public`** (its Upload button). Uploading through `upload-ajax.html?dir=/home/...` can land the file in a nested `~/home/<user>/...` folder.
3. In cPanel Terminal: **check the zip is there (`ls ~/safora/public/build.zip`) before deleting anything**, then unzip into the build folder and delete the zip. Windows zips make `unzip` warn about backslashes and exit 1 — don't chain the next step with `&&`.
4. Once only: a cPanel cron `* * * * * cd ~/safora && php artisan schedule:run >> /dev/null 2>&1` (the daily employee expiry alerts and the 15-minute monitoring alerts need it).
5. Run the deploy script (git pull, composer, `migrate --force`, optimize), log to a file, check `EXIT=0` and the new migrations.
6. Check the live pages (admin → «دخول البوابة كأدمن» for the portal; that entry is logged on the client timeline).

## 10. Gotchas

- Two different flow-diagram UIs in the portal: `portal/process-flows/show.blade.php` (the `ProcessFlow`/`ProcessStep` models, plan builder) vs `portal/haccp/partials/flow-diagram.blade.php` (`HaccpRecord` rows in section `flow` of a linked plan, saved in one request via `portal.haccp.records.sync` → `ModuleRecordController::sync()`). Know which one a change targets.
- Some `x-for` loops use index keys; reordering can move focus/state between rows.
- Branches are deactivated, never deleted. Forms, limits, hazards and records soft-delete.
- Blade: never mix inline `@php(...)` with `@php … @endphp` blocks in one view — the compiler pairs them wrongly (ParseError / undefined variable). Use blocks only.
- `.ai/rules` does not exist in this repo. `MY_NOTES.md` is the developer's private, git-excluded notes — don't copy it into shared files.

## 11. Change checklist

1. Find the controller via `php artisan route:list`, then read its Form Request, service, and policy before editing.
2. Gate new actions with the right permission enum (new permission → enum + `module()` mapping + `lang/*/permissions.php`).
3. Keep tenant scoping: bind through `registerTenantBindings()` and check the open branch.
4. Put business rules in `app/Services`, not controllers or Blade.
5. Update both `lang/ar` and `lang/en`; use RTL-safe utilities and existing component classes.
6. Add or extend the matching `tests/Feature/*Test.php` (all use `RefreshDatabase` + factories); `SecurityAuditTest` checks every route is protected.
7. Run `vendor/bin/pint --dirty --format agent` and the narrow test file.
8. For any screen with a mockup (§9 / §9a): open the mockup next to the app in the browser and compare before calling it done; `npm run build` when new Tailwind classes were added.

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
