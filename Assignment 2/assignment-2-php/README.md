# Assignment 2: PHP and Fetch (built on Assignment 1)

Repo: https://github.com/MAK049/Web-Dev-Project.git
Assigned idea: Lost and Found Caseboard. Rule carried over from Assignment 1: found items older than 30 days are flagged "move to storage" (`EXPIRY\_DAYS` in `src/bootstrap.php`, now decided on the server).

## What stayed the same

Same fields, 12 categories, 8 sample records, colours (`public/styles.css` variables), layout, 600px and 960px breakpoints, filters, matching scores and resolve button. Added: the six campus locations your sample records used (Library, Cafeteria, Hostel block, Sports ground, Lecture hall A, Main gate) to the location list, because A1's dropdown did not contain them.

## Run

Needs PHP 8.x with `pdo\_sqlite` and `mbstring` (both on by default in XAMPP; Ubuntu: `sudo apt install php-cli php-sqlite3 php-mbstring php-curl`).

```
cd assignment-2-php
php seed.php                       # creates data/caseboard.sqlite with the 8 A1 records
php -S 127.0.0.1:8080 -t public    # open http://127.0.0.1:8080
```

Demo logins (local only): `desk@example.com / deskpass123` (help desk staff), `ali@example.com / student123` (also sara, bilal, hina).
Staff can change any case; students only their own. Anyone can browse.

## Test

`bash tests/run.sh` resets the database, starts a server and runs 18 tests (all passing when written): A1 filters, expiry rule and matching, invalid and missing input, future date, no login, missing CSRF token, successful create/update/resolve, another user blocked (403), SQL-injection text, 404, wrong password, duplicate email, script tag stored as text.

## Requirement map

|Requirement|Where|
|-|-|
|PDO + SQLite, schema, seed|`schema.sql`, `seed.php`, `db()` in `src/bootstrap.php`|
|CRUD with prepared statements|`public/api/cases.php`|
|JSON endpoints + Fetch/async-await|`public/api/\*.php`, `api()` in `public/app.js`|
|Loading, empty, error, success states|`loadCases()`, `#loading`, `#empty`, `#load-error`, `#form-msg`|
|Server validation|`src/validation.php` (same rules as the A1 form)|
|Output encoding|`e()` in PHP; client uses `textContent`, never `innerHTML`|
|Session ownership + CSRF|`can\_modify()`, `require\_login()`, `require\_csrf()` (`X-CSRF-Token` header)|
|Browser storage|only the last chosen status/category filter|
|A1 matching, now on the server|`score\_match()` in `src/bootstrap.php`, `public/api/matches.php`|

No course scaffold was provided, so sessions and CSRF are written from scratch; swap in the scaffold if you have one.

## Screenshots

Add three: mobile (375px), tablet (768px), desktop (1280px).



