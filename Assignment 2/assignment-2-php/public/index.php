<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$user = current_user();
$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e($csrf) ?>">
  <title>Lost and Found Caseboard</title>
  <link rel="stylesheet" href="styles.css">
  <script src="app.js" defer></script>
</head>
<body>
  <a class="skip" href="#board">Skip to case board</a>

  <header class="site-header">
    <h1>Lost and Found Caseboard</h1>
    <p>For the campus help desk: log items, match lost reports to found items, close cases.</p>
    <nav aria-label="Page sections">
      <a href="#report">Report</a>
      <a href="#board">Board</a>
      <a href="#matches">Matches</a>
    </nav>
    <p id="account" class="account" aria-live="polite">
      <?php if ($user): ?>
        Signed in as <strong><?= e($user['name']) ?></strong><?= $user['role'] === 'staff' ? ' (help desk)' : '' ?>
        <button type="button" id="logout-btn" class="secondary light">Log out</button>
      <?php endif; ?>
    </p>
    <ol class="steps" aria-label="How the desk uses this board">
      <li>Log every lost report and found item</li>
      <li>Check likely matches for each lost report</li>
      <li>Mark the case resolved when the owner collects it</li>
    </ol>
  </header>

  <main class="layout">
    <section id="report" class="panel" aria-labelledby="report-h">
      <h2 id="report-h"><?= $user ? 'Report an item' : 'Log in to report' ?></h2>

      <!-- Shown when logged out -->
      <form id="auth-form" novalidate <?= $user ? 'hidden' : '' ?>>
        <p class="meta" id="auth-help">Anyone can browse the board. Log in to add or change cases.</p>
        <div id="auth-name-wrap" hidden>
          <label for="auth-name">Your name</label>
          <input id="auth-name" name="name" type="text" minlength="2" maxlength="60" autocomplete="name">
          <p class="field-error" data-error-for="name"></p>
        </div>
        <label for="auth-email">Email</label>
        <input id="auth-email" name="email" type="email" required autocomplete="email">
        <p class="field-error" data-error-for="email"></p>
        <label for="auth-password">Password (8 or more characters)</label>
        <input id="auth-password" name="password" type="password" required minlength="8" autocomplete="current-password">
        <p class="field-error" data-error-for="password"></p>
        <button type="submit" id="auth-submit">Log in</button>
        <button type="button" id="auth-switch" class="secondary">Need an account? Register</button>
        <p id="auth-msg" role="status" class="error"></p>
      </form>

      <!-- Shown when logged in (also used for editing) -->
      <form id="case-form" novalidate <?= $user ? '' : 'hidden' ?>>
        <input type="hidden" name="id" value="">
        <fieldset>
          <legend>This item was</legend>
          <label><input type="radio" name="type" value="lost" required> Lost</label>
          <label><input type="radio" name="type" value="found"> Found</label>
        </fieldset>
        <p class="field-error" data-error-for="type"></p>

        <label for="name">Item name</label>
        <input id="name" name="name" type="text" required minlength="3" maxlength="40" placeholder="Blue water bottle">
        <p class="field-error" data-error-for="name"></p>

        <label for="category">Category</label>
        <select id="category" name="category" required>
          <option value="">Choose a category</option>
        </select>
        <p class="field-error" data-error-for="category"></p>

        <label for="location">Where</label>
        <select id="location" name="location" required>
          <option value="">Choose a location</option>
        </select>
        <p class="field-error" data-error-for="location"></p>

        <label for="date">Date lost or found</label>
        <input id="date" name="date" type="date" required>
        <p class="field-error" data-error-for="date"></p>

        <label for="contact">Contact email</label>
        <input id="contact" name="contact" type="email" required placeholder="name@students.nust.edu.pk">
        <p class="field-error" data-error-for="contact"></p>

        <label for="description">Description</label>
        <textarea id="description" name="description" rows="3" required minlength="10" maxlength="200"
          placeholder="Colour, brand, marks, what is inside"></textarea>
        <p class="field-error" data-error-for="description"></p>

        <button type="submit" id="case-submit">Add case</button>
        <button type="button" id="cancel-edit" class="secondary" hidden>Cancel edit</button>
        <p id="form-msg" role="status"></p>
      </form>
    </section>

    <div class="stack">
      <section id="board" class="panel" aria-labelledby="board-h">
        <h2 id="board-h">Case board</h2>
        <p id="stats" class="stats"></p>

        <form id="filters" class="filters" aria-label="Filter cases">
          <div>
            <label for="f-query">Search</label>
            <input id="f-query" type="search" placeholder="Name, place or detail">
          </div>
          <div>
            <label for="f-status">Status</label>
            <select id="f-status">
              <option value="all">All cases</option>
              <option value="lost">Lost, open</option>
              <option value="found">Found, open</option>
              <option value="resolved">Resolved</option>
            </select>
          </div>
          <div>
            <label for="f-category">Category</label>
            <select id="f-category"><option value="all">All categories</option></select>
          </div>
          <button type="reset" class="secondary">Clear filters</button>
        </form>

        <p id="count" role="status"></p>
        <p id="loading" class="empty" role="status" hidden>Loading cases…</p>
        <div id="load-error" class="empty error-box" role="alert" hidden>
          <span id="load-error-text"></span>
          <button type="button" id="retry" class="secondary">Try again</button>
        </div>
        <div id="cases" class="grid"></div>
        <p id="empty" class="empty" hidden>No cases match these filters. Clear a filter or add a new case.</p>
      </section>

      <section id="matches" class="panel" aria-labelledby="matches-h">
        <h2 id="matches-h">Find matches for a lost report</h2>
        <label for="match-select">Lost report</label>
        <select id="match-select"></select>
        <ol id="match-list" class="matches"></ol>
        <p id="match-msg" role="status"></p>
      </section>
    </div>
  </main>

  <footer class="site-footer">
    <p>Assignment 2: cases are now saved on a PHP server (SQLite) and loaded with Fetch.</p>
  </footer>

  <script>
    window.CASEBOARD = <?= json_encode([
        'expiryDays' => EXPIRY_DAYS,
        'categories' => CATEGORIES,
        'locations'  => LOCATIONS,
        'user'       => $user ? ['id' => (int)$user['id'], 'name' => $user['name'], 'role' => $user['role']] : null,
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  </script>
</body>
</html>
