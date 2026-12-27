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

### Client retest: task team permissions and task clocks

In **Employee Management → Employee Task Management → Manage Task Teams**, an
administrator with Employee Task Read and Update access selects an active manager
(or read-only monitor), checks the active staff profiles in the current project,
and reviews/saves the assignment. Clearing all selections revokes the team's
access. Assignments are separately typed records in the existing
`pending_updates` table; they do not change CRM observation permissions or the
role's existing native permissions. Non-admin users can read their own work;
explicit team membership adds only the selected employees' tasks. Create/Update/
Delete permissions still gate their respective management actions. A manager
without a configured team cannot create assignments. Existing tasks and historical
execution notes are retained. Future recurrence generation pauses a schedule if its
creator no longer has permission to assign that employee; an authorized admin can
review the schedule.

Retest:
- As admin, create a team for a read/create-only manager; select Employee A but
  not B. Manager sees A's tasks and can assign A, not B. The manager cannot edit
  or send A's task for rework until Update permission is granted.
- A manager with Update can send a completed team task to Rework with note;
  in-progress/cancelled tasks cannot be sent to Rework. Only the assigned employee
  can start/stop the work timer. The timer authorization message is explicit.
- Create task offers only New/Pending, preserves the chosen status, and rejects
  any forged Completed/Rework/Cancelled initial status.
- Due date is inclusive in PKT. On the last day show remaining time, after the
  deadline show actual overdue time, and after late completion freeze the elapsed
  delay and display Completed late.
- Open a row speed-dial action menu. Automatic refresh waits until the menu
  closes; even an already-running read is deferred if the menu opens during it.
  Healthy authenticated Pusher uses event invalidation, not periodic AJAX.
- Revoke the team and verify unrelated/previously managed tasks disappear from
  web, mobile and Robin; direct action requests are denied.
