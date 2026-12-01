# Definition navigation and recurring Employee Tasks — deployment & acceptance

## Scope (current batch)
- Definition navigation groups master/setup links by Projects, Plots & Inventory, Accounts, Voucher, Labour, Material & Supply, Attendance and Task Management. "Definition Category" and "Pages" in the client's reference were column headings, not master records.
- Operational Plot Sales, Labour attendance, stock transactions, task assignments and approvals stay in their operational tabs. Existing permission checks, routes and database records are preserved.
- Labour Site List / Add Labour and Stock Items / Parties shortcuts open their relevant existing sections.
- Employee Task Management supports one-time assignments and optional scheduled repeats.
- Task Name & Repeat Setting is a dedicated Definition screen for recurring rules, due offsets, monthly/weekly/daily intervals, editing and pause/resume.
- One new table for task recurrence rules plus two nullable fields on employee_tasks. No separate duplicate task/notification storage.
- Scheduled command creates new task instances with a unique recurrence+scheduled timestamp key and database notification to assignee. Completed tasks notify the creator and authorized project managers. Task notifications have typed data for later mobile and real-time delivery.

## Deferred (not part of this release)
WebSocket broadcasting via Reverb/Pusher, native mobile push tokens, notification sounds/audio handling, and standardized approval/attendance push notifications are not yet installed; they require a separate cross-module transport rollout. Database task notifications currently work through the existing Laravel notifications table.

## One-time deployment
1. Pull branch upgrade/laravel-framework.
2. Deploy app/Console, app/Http/Controllers/EmployeeTaskController.php, app/Http/Controllers/TaskRecurrenceController.php, app/Models/EmployeeTask.php, app/Models/EmployeeTaskRecurrence.php, app/Notifications/EmployeeTaskNotification.php, app/Services/Tasks/RecurringTaskGenerator.php, routes/web.php, resources/views/admin/layouts/sidebar-menu.blade.php, resources/views/admin/employee-tasks, resources/views/admin/labours/index.blade.php, resources/views/admin/stocks/index.blade.php, public/js/bm-capsule-navigation.js, and the migration in database/migrations/2026_12_01_160000_add_recurring_employee_task_rules.php. Do not overwrite live .env, vendor or storage.
3. Run (from Laravel project root):
   php artisan migrate --path=database/migrations/2026_12_01_160000_add_recurring_employee_task_rules.php --force
   php artisan optimize:clear
   php artisan view:cache
   php artisan schedule:list
4. Configure one hosting cron job every minute, from the real Laravel project root, executing "php artisan schedule:run" with the hosting PHP CLI binary. Confirm actual paths with pwd and which php. Do not configure two identical cron jobs.
5. First time test manually: create a test recurring rule scheduled a few minutes ahead; run php artisan tasks:generate-recurring only after it is due (or let cron run). Confirm exactly one task occurrence, notification and correct project assignee. Run the generator again and confirm no duplicate. Mark task Complete and verify a single creator/admin notification.
6. Inspect the Definition tab for each permission profile. Check that Stock and Labour shortcuts open the correct sections, and operational links remain available. Existing bookmarked routes must still work.
7. Browser-refresh cached public/js/bm-capsule-navigation.js after upload.

## Scheduling semantics
- Each schedule repeats every N days, weeks or months, and creates a new independent task at next_run_at.
- due_after_days determines the deadline relative to each generated assignment.
- When cron was offline, historical missed occurrences are not all replayed, avoiding a flood. The rule continues from its next computed slot.
- A paused rule does not generate tasks; resume requires a future next-run time.
- An inactive/deleted assignee stops recurrence generation without assigning to someone else.
- Server app timezone is Asia/Karachi, verify on deployment.
