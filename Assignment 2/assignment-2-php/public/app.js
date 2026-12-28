"use strict";

/* Assignment 2 front end. Same look and same interactions as Assignment 1, but the cases now live
   on the PHP server: they are loaded, created, updated and deleted with fetch + async/await.
   User text is always inserted with textContent (never innerHTML), so it cannot inject HTML. */

/* ---------- Settings that come from the server (same lists as Assignment 1) ---------- */
const { expiryDays: EXPIRY_DAYS, categories: CATEGORIES, locations: LOCATIONS } = window.CASEBOARD;
let currentUser = window.CASEBOARD.user;
let csrf = document.querySelector('meta[name="csrf-token"]').content;
let cases = [];          // the cases currently shown
let authMode = "login";

/* ---------- Page elements ---------- */
const $ = id => document.getElementById(id);
const form = $("case-form"), formMsg = $("form-msg");
const authForm = $("auth-form"), authMsg = $("auth-msg");
const filters = $("filters"), fQuery = $("f-query"), fStatus = $("f-status"), fCategory = $("f-category");
const box = $("cases"), emptyMsg = $("empty"), countMsg = $("count"), stats = $("stats");
const loadingMsg = $("loading"), loadError = $("load-error");
const matchSelect = $("match-select"), matchList = $("match-list"), matchMsg = $("match-msg");

function el(tag, cls, text) {
  const e = document.createElement(tag);
  if (cls) e.className = cls;
  if (text) e.textContent = text;
  return e;
}
const pad = n => String(n).padStart(2, "0");
function toISO(d) { return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`; }

/* ---------- Talking to the server ---------- */
async function api(url, options = {}) {
  const headers = { Accept: "application/json" };
  if (options.body) headers["Content-Type"] = "application/json";
  if (options.method && options.method !== "GET") headers["X-CSRF-Token"] = csrf;
  let res;
  try {
    res = await fetch(url, { credentials: "same-origin", ...options, headers });
  } catch {
    throw { message: "Could not reach the server. Check your connection and try again.", fields: {} };
  }
  let data = {};
  try { data = await res.json(); } catch { /* body was not JSON */ }
  if (!res.ok) throw { status: res.status, message: data.error || "Request failed.", fields: data.fields || {} };
  return data;
}

function showFieldErrors(f, fields = {}) {
  f.querySelectorAll("[data-error-for]").forEach(p => {
    const name = p.dataset.errorFor;
    p.textContent = fields[name] || "";
    const input = f.elements[name];
    if (input && !(input instanceof RadioNodeList)) input.setAttribute("aria-invalid", fields[name] ? "true" : "false");
  });
}
function showFormMsg(text, isError) {
  formMsg.textContent = text;
  formMsg.className = isError ? "error" : "ok";
}

/* ---------- Board: load with loading, error, empty and success states ---------- */
const PREF_KEY = "caseboard-filters";   // the only thing kept in browser storage (non-sensitive)

function savePrefs() {
  try { localStorage.setItem(PREF_KEY, JSON.stringify({ status: fStatus.value, category: fCategory.value })); } catch { /* storage blocked */ }
}
function loadPrefs() {
  try {
    const p = JSON.parse(localStorage.getItem(PREF_KEY) || "{}");
    if (["all", "lost", "found", "resolved"].includes(p.status)) fStatus.value = p.status;
    if (p.category === "all" || CATEGORIES.includes(p.category)) fCategory.value = p.category;
  } catch { /* ignore bad data */ }
}

let loadCounter = 0;   // so a slow old request cannot overwrite a newer one
async function loadCases() {
  const mine = ++loadCounter;
  const params = new URLSearchParams({ q: fQuery.value.trim(), status: fStatus.value, category: fCategory.value });
  loadError.hidden = true; emptyMsg.hidden = true; loadingMsg.hidden = false;
  box.replaceChildren(); countMsg.textContent = "";
  try {
    const res = await api("api/cases.php?" + params);
    if (mine !== loadCounter) return;
    cases = res.data;
    loadingMsg.hidden = true;
    renderCases(res);
  } catch (err) {
    if (mine !== loadCounter) return;
    loadingMsg.hidden = true;
    $("load-error-text").textContent = err.message + " ";
    loadError.hidden = false;
  }
}

function buildCard(c) {
  const card = el("article", `card ${c.type}${c.resolved ? " resolved" : ""}`);
  card.append(el("h3", "", c.name));

  const badges = el("p");
  badges.append(el("span", `badge ${c.type}`, c.resolved ? `${c.type} (resolved)` : c.type));
  if (c.needs_storage) {
    badges.append(" ", el("span", "badge warn", `Over ${EXPIRY_DAYS} days: move to storage`));
  }
  card.append(badges);
  card.append(el("p", "meta", `${c.category} - ${c.location} - ${c.date}`));
  card.append(el("p", "", c.description));
  card.append(el("p", "meta", `Contact: ${c.contact} - Reported by ${c.reporter}`));

  if (c.can_edit) {
    const actions = el("div", "card-actions");
    if (!c.resolved) actions.append(actionButton("Mark resolved", "secondary", "resolve", c.id));
    actions.append(actionButton("Edit", "secondary", "edit", c.id));
    actions.append(actionButton("Delete", "danger", "delete", c.id));
    card.append(actions);
  }
  return card;
}
function actionButton(label, cls, action, id) {
  const b = el("button", cls, label);
  b.type = "button"; b.dataset.action = action; b.dataset.id = id;
  b.setAttribute("aria-label", `${label}: case ${id}`);
  return b;
}

function renderCases(res) {
  box.replaceChildren(...cases.map(buildCard));
  emptyMsg.hidden = cases.length > 0;                      // empty state
  countMsg.textContent = `${res.count} of ${res.total} cases shown`;
  stats.textContent = `${res.stats.lost_open} lost open, ${res.stats.found_open} found open, ${res.stats.resolved} resolved`;
  renderMatchOptions();
}

/* ---------- Interaction 2: matching (the scoring now runs on the server) ---------- */
async function renderMatchOptions() {
  const keep = matchSelect.value;
  try {
    const res = await api("api/cases.php?status=lost");
    matchSelect.replaceChildren(new Option("Choose a lost report", ""),
      ...res.data.map(c => new Option(`${c.name} (${c.location})`, c.id)));
    matchSelect.value = res.data.some(c => String(c.id) === keep) ? keep : "";
  } catch { /* the board already shows its own error */ }
  renderMatches();
}

async function renderMatches() {
  matchList.replaceChildren();
  matchMsg.className = "";
  if (!matchSelect.value) { matchMsg.textContent = "Choose a lost report to see likely matches."; return; }
  matchMsg.textContent = "Looking for matches…";
  try {
    const res = await api(`api/matches.php?id=${encodeURIComponent(matchSelect.value)}`);
    if (res.data.length === 0) { matchMsg.textContent = "No likely matches yet. Check again after new items are found."; return; }
    matchMsg.textContent = "";
    for (const r of res.data) {
      matchList.append(el("li", "", `${r.name} - ${r.location}, ${r.date} (score ${r.score})`));
    }
  } catch (err) {
    matchMsg.textContent = err.message; matchMsg.className = "error";
  }
}

/* ---------- Form: add and edit ---------- */
function resetForm() {
  form.reset();
  form.elements.id.value = "";
  $("case-submit").textContent = "Add case";
  $("cancel-edit").hidden = true;
  $("report-h").textContent = "Report an item";
  showFieldErrors(form);
}

function startEdit(c) {
  form.elements.id.value = c.id;
  form.elements.type.value = c.type;
  for (const k of ["name", "category", "location", "date", "contact", "description"]) form.elements[k].value = c[k];
  $("case-submit").textContent = "Save changes";
  $("cancel-edit").hidden = false;
  $("report-h").textContent = "Edit case";
  showFormMsg("", false);
  $("report").scrollIntoView({ behavior: "smooth" });
  form.elements.name.focus();
}

form.addEventListener("submit", async e => {
  e.preventDefault();
  showFieldErrors(form); showFormMsg("", false);
  if (!form.checkValidity()) { form.reportValidity(); return; }   // browser validation first; the server checks again
  const d = new FormData(form);
  if (d.get("date") > toISO(new Date())) { showFormMsg("The date cannot be in the future.", true); return; }

  const id = d.get("id");
  const payload = Object.fromEntries(d);
  delete payload.id;
  const button = $("case-submit");
  button.disabled = true;
  try {
    if (id) {
      const existing = cases.find(c => String(c.id) === id);
      payload.resolved = existing ? existing.resolved : false;
    }
    await api(id ? `api/cases.php?id=${encodeURIComponent(id)}` : "api/cases.php",
      { method: id ? "PUT" : "POST", body: JSON.stringify(payload) });
    resetForm();
    showFormMsg(id ? "Case updated." : "Case added to the board.", false);
    await loadCases();
  } catch (err) {
    showFieldErrors(form, err.fields);
    showFormMsg(err.message, true);
  } finally {
    button.disabled = false;
  }
});
$("cancel-edit").addEventListener("click", () => { resetForm(); showFormMsg("", false); });

/* ---------- Card buttons (resolve, edit, delete) ---------- */
box.addEventListener("click", async e => {
  const { action, id } = e.target.dataset;
  if (!action) return;
  const c = cases.find(x => String(x.id) === id);
  try {
    if (action === "edit") { startEdit(c); return; }
    if (action === "resolve") {
      await api(`api/cases.php?id=${encodeURIComponent(id)}`, { method: "PATCH", body: JSON.stringify({ resolved: true }) });
      showFormMsg("Case marked resolved.", false);
    }
    if (action === "delete") {
      if (!window.confirm(`Delete "${c.name}"? This cannot be undone.`)) return;
      await api(`api/cases.php?id=${encodeURIComponent(id)}`, { method: "DELETE" });
      showFormMsg("Case deleted.", false);
    }
    await loadCases();
  } catch (err) {
    showFormMsg(err.message, true);
  }
});

/* ---------- Filters ---------- */
let searchTimer;
filters.addEventListener("input", () => {
  savePrefs();
  clearTimeout(searchTimer);
  searchTimer = setTimeout(loadCases, 250);     // wait for the user to stop typing
});
filters.addEventListener("reset", () => setTimeout(() => { savePrefs(); loadCases(); }, 0));
filters.addEventListener("submit", e => e.preventDefault());
matchSelect.addEventListener("change", renderMatches);
$("retry").addEventListener("click", loadCases);

/* ---------- Login, register, logout ---------- */
function setUser(user) {
  currentUser = user;
  authForm.hidden = Boolean(user);
  form.hidden = !user;
  $("report-h").textContent = user ? "Report an item" : "Log in to report";
  const account = $("account");
  account.replaceChildren();
  if (user) {
    account.append("Signed in as ", el("strong", "", user.name), user.role === "staff" ? " (help desk)" : "");
    const out = el("button", "secondary light", "Log out");
    out.type = "button"; out.id = "logout-btn";
    out.addEventListener("click", logout);
    account.append(out);
  }
}

function setAuthMode(mode) {
  authMode = mode;
  const reg = mode === "register";
  $("auth-name-wrap").hidden = !reg;
  authForm.elements.name.required = reg;
  authForm.elements.password.autocomplete = reg ? "new-password" : "current-password";
  $("auth-submit").textContent = reg ? "Register" : "Log in";
  $("auth-switch").textContent = reg ? "Have an account? Log in" : "Need an account? Register";
  authMsg.textContent = ""; showFieldErrors(authForm);
}
$("auth-switch").addEventListener("click", () => setAuthMode(authMode === "login" ? "register" : "login"));

authForm.addEventListener("submit", async e => {
  e.preventDefault();
  showFieldErrors(authForm); authMsg.textContent = "";
  if (!authForm.checkValidity()) { authForm.reportValidity(); return; }
  try {
    const data = await api(`api/auth.php?action=${authMode}`, { method: "POST", body: JSON.stringify(Object.fromEntries(new FormData(authForm))) });
    csrf = data.csrf;
    authForm.reset();
    setUser(data.user);
    await loadCases();                // reload so the Edit and Delete buttons appear
  } catch (err) {
    showFieldErrors(authForm, err.fields);
    authMsg.textContent = err.message;
  }
});

async function logout() {
  try {
    const data = await api("api/auth.php?action=logout", { method: "POST", body: JSON.stringify({}) });
    csrf = data.csrf;
    resetForm();
    setUser(null);
    await loadCases();
  } catch (err) { showFormMsg(err.message, true); }
}
const existingLogout = $("logout-btn");
if (existingLogout) existingLogout.addEventListener("click", logout);

/* ---------- Start-up ---------- */
function fillSelect(select, values) { values.forEach(v => select.append(new Option(v, v))); }
fillSelect($("category"), CATEGORIES);
fillSelect($("location"), LOCATIONS);
fillSelect(fCategory, CATEGORIES);
$("date").max = toISO(new Date());
loadPrefs();
loadCases();
