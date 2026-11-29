EQUIPTRACK - SCHOOL EQUIPMENT BORROWING SYSTEM


Student: 26-10913/Password123454321
Admin:  gelbert / Equip#Track2026!
Instructor: INST-004 / Password123454321 
Staff: STAFF-006 /Password123454321


INFINITYFREE SETUP
1. Create a MySQL database in the InfinityFree control panel.
2. Open its phpMyAdmin, select the new database, and import
   database/equiptrack_infinityfree.sql.
3. Configure config/deployment.php with the hosting database details and full
   site URL. Keep this file private and leave config/.htaccess in place.
4. Upload the application folders, the pages folder, and the root config.php/index.php files to the hosting document
   root. Make sure assets/EquipTrack_System_Proposal_IT309.pdf is uploaded too. Keep the root .htaccess, config/.htaccess, and includes/.htaccess.
5. Open /setup_admin.php once, enter the first_admin_setup_key from your private
   config/deployment.php, and create your administrator account. Then sign in
   at /login.php?login_type=admin. The setup page locks after the account is
   created.

Create or approve Student,
Instructor, and Staff accounts through the administrator portal. New accounts
must change their initial password at first sign-in.

PASSWORD REQUIREMENTS
- Student, Instructor, and Staff passwords require at least 6 characters,
  uppercase and lowercase letters, and a number. Common passwords are rejected.
- Admin passwords require at least 12 characters, mixed case, a number, and a
  symbol.
- Admin-created borrower accounts require an initial password of at least 8
  characters and must change it at first sign-in.

SYSTEM NOTES
- Students use the users and borrowers tables. Instructors and Staff have
  separate account tables. Transactions use borrower_type and borrower_id.
- Equipment fields include code, name, category, location, and quantity.
- Password reset emails require SMTP settings in config/deployment.php.
- The database import creates tables and baseline settings only. It does not
  create accounts or sample equipment; run the CLI setup helper for those.
