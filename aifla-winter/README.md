# AIFLA Winter Classes Portal

A standalone PHP/MySQL admission and fee collection portal for AI FUTURE LEADERS ACADEMY.

## Included
- Admin login and first-run administrator setup
- Student registration and searchable student directory
- Fixed fee structure: Rs. 1,000 one-time admission + Rs. 8,000 course fee
- Separate admission/course fee accounting and partial course installments
- Server-side payment validation and unique receipts
- Student fee ledger and receipt history
- Three-copy receipt: OFFICE COPY, TEACHER COPY, STUDENT COPY
- A4 landscape print layout with two dashed vertical cutting guides
- Date-filtered reports and CSV export
- Activity logging and CSRF protection

## Installation
1. Create a MySQL database named `aifla_winter_classes` in your hosting control panel, or import `database.sql` which creates it.
2. Import `database.sql` using phpMyAdmin.
3. Edit `config.php` and set `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, and `BASE_URL` if needed.
4. Upload the complete `aifla-winter` folder to your PHP hosting account.
5. Ensure `uploads/photos/` is writable if you later add photo upload functionality.
6. Visit `/install.php` and create the first administrator. Use a strong password of at least 10 characters.
7. Sign in at `/login.php`.
8. After creating the administrator, restrict or remove `install.php` from public access.

## Default financial rules
- Admission fee: Rs. 1,000 (one time)
- Course fee: Rs. 8,000 (two months)
- Total payable: Rs. 9,000

These values are currently fixed in the application logic. If they change, update the fee calculations in `includes/bootstrap.php` and the fee labels in `index.php`, then test existing accounts carefully.

## Receipt printing
Open a transaction from Receipt Management or a student's Fee Ledger and select **Print Three Copies**. The print stylesheet is configured for A4 landscape, with three equal-width copies side by side:
- Office Copy
- Teacher Copy
- Student Copy

For best results, choose A4, Landscape, scale 100%, and enable background graphics in the browser print dialog. Browser printer margins may vary; use "None" or minimum margins if available.

## Security notes
- Change database credentials before deployment.
- Use HTTPS.
- Keep regular database backups.
- Use a strong admin password.
- Do not expose `config.php` or database backups publicly.
- Financial transactions are not deleted from the UI. For a correction/void process, have an authorized administrator implement a reviewed workflow with reason capture and audit controls.

## Current scope / limitations
- Single administrator role in this first release.
- Student photo upload UI is not included; the database has a photo field reserved.
- Payment transactions can be viewed and printed; transaction voiding is intentionally not exposed in the UI until a reasoned approval workflow is added.
- The receipt shows the total program payable and the remaining overall balance. The "previously paid" figure is shown for the selected fee category.
- The portal is a deployable starter release; test it on a staging database and verify print alignment on your own printer before live financial use.
