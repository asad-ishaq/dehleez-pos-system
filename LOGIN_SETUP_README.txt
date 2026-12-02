DEHLEEZ POS — LOGIN INTEGRATION

This ZIP is based on your uploaded existing dehleez project and adds a login gate while retaining your existing pages and database connection settings.

INSTALL IN XAMPP
1. Back up your current C:\\xampp\\htdocs\\dehleez folder first.
2. Extract this ZIP. Copy the included dehleez folder over your existing project folder, allowing the new/updated files to merge. Do not delete your database.
3. Start Apache and MySQL in XAMPP.
4. Open http://localhost/dehleez/setup-admin.php
5. Create your Root Admin account. This page redirects to login after the first user is created.
6. Sign in at http://localhost/dehleez/login.php. All existing application pages now require login.

The Users table is created automatically by setup-admin.php. The SQL migration is also included under database/ if you prefer to run it in phpMyAdmin first.

IMPORTANT
- Keep your original database and take a folder backup before merging.
- The existing DB config remains localhost / database dehleez_pos / root with blank password, matching the uploaded project. Change it if your local MySQL credentials differ.
- If the app shows a PHP/MySQL error after login, send the exact error text or screenshot. This integration was code-reviewed against the uploaded files but not run inside your local XAMPP instance.
