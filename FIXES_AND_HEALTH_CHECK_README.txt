UNIRE CRM - FIXES AND SYSTEM HEALTH CHECK

Included changes:
- Contact create path now inserts new contacts; edit path records UPDATE audit events.
- Contact status is optional in the form; empty values retain the current/default status.
- Company prospect form values are normalized to the database enum High/Medium/Low.
- Company Closed / Company Closed form status is normalized to Existing for the Existing Companies lifecycle list.
- Admin role can access user management and global CRM record scope; Settings, master management, bulk upload/export, Activity Logs and System Health Check remain Super Admin-only.
- Super Admin sidebar includes System Health Check.
- System Health Check performs read-only database/schema/PHP/filesystem checks. It does not mutate CRM records or auto-repair.

Deployment:
1. Back up the live CRM files and database.
2. Upload/replace the files from this ZIP, preserving your existing config.php, uploads, and environment-specific files.
3. If System Health Check reports that company lifecycle status is not VARCHAR, run DBupdate_Files/20261208_company_client_lifecycle.sql after taking a database backup.
4. Sign in as Super Admin and open System Health Check.

Validation performed: PHP syntax lint on all PHP files in this package. This is not a live database/runtime integration test. Verify on staging before production deployment.

LOCAL-ONLY HEALTH CHECK / GIT
-----------------------------
The System Health Check page is intended for local development only.
The following entry is added to .gitignore so Git will not track this page:
  /modules/system_health_check.php

The navigation link in includes/sidebar.php is a change to an already tracked
file. Git cannot ignore only one link/line inside a tracked file. Keep that
navigation change local and do not commit/push it. If you commit the sidebar
change, the link code can reach live even though the ignored health-check PHP
file will not be deployed. The health-check page itself remains in this ZIP
for local testing.
