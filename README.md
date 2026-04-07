# Glossary Tooltip — Drupal Module

Drupal 8/9/10/11 custom module that scans page content for glossary term matches and displays their descriptions as interactive tooltips on hover (desktop) or tap (mobile).

---

## Requirements

- PHP 7.4+
- Drupal 8, 9, 10, or 11
- Taxonomy module (Drupal core, enabled by default)

---

## Setup with DDEV (Linux / macOS / Windows)

**Prerequisites:** [Docker Desktop](https://www.docker.com/products/docker-desktop/) and [DDEV](https://ddev.readthedocs.io/en/stable/#installation) installed.

### 1. Create a Drupal 9 project

```bash
mkdir drupal9 && cd drupal9
ddev config --project-type=drupal9 --docroot=web --create-docroot
ddev start
ddev composer create-project drupal/recommended-project:^9 . --no-install
ddev composer install
ddev drush site:install --account-name=admin --account-pass=admin -y
```

### 2. Copy the module

```bash
mkdir -p web/modules/custom
cp -r /path/to/glossary_tooltip web/modules/custom/
```

### 3. Install the module

```bash
ddev drush en glossary_tooltip -y
ddev drush cr
```

### 4. Open the site

```bash
ddev launch
```

Credentials: `admin` / `admin`

---

## Setup with Laragon (Windows)

**Prerequisites:** [Laragon](https://laragon.org/download/) with PHP 7.4+ and MySQL.

### 1. Create a Drupal project

```
cd C:\laragon\www
composer create-project drupal/recommended-project drupal9
cd drupal9
```

### 2. Install Drupal

1. Open Laragon → click **Start All**
2. Create a MySQL database named `drupal9` via HeidiSQL (New → Session: host `127.0.0.1`, user `root`, password empty)
3. Open `http://drupal9.test` in the browser and complete the Drupal installer:
   - Database type: **MySQL**
   - Database name: `drupal9`
   - Host: `127.0.0.1`
   - Username: `root`
   - Password: *(leave empty)*

### 3. Copy the module

```
xcopy /E /I C:\path\to\glossary_tooltip web\modules\custom\glossary_tooltip
```

### 4. Install the module

```
vendor\bin\drush.bat en glossary_tooltip -y
vendor\bin\drush.bat cr
```

---

## Quick Demo (recommended for testing)

The bundled demo submodule creates 5 glossary terms and a demo article automatically.

**DDEV:**

```bash
ddev drush en glossary_tooltip glossary_tooltip_demo -y
ddev drush cr
```

**Laragon / Windows:**

```
vendor\bin\drush.bat en glossary_tooltip glossary_tooltip_demo -y
vendor\bin\drush.bat cr
```

Then open the demo page:

```
/admin/content  →  "Glossary Tooltip — Demo Page"  →  View
```

You should see the words **arthritis**, **heart disease**, **diabetes**, **obesity**, and **nutrition** underlined. Hovering over any of them shows the tooltip.

**Remove demo content:**

```bash
# DDEV
ddev drush pmu glossary_tooltip_demo -y && ddev drush cr

# Laragon / Windows
vendor\bin\drush.bat pmu glossary_tooltip_demo -y
vendor\bin\drush.bat cr
```

---

## Manual Setup (without demo)

### 1. Add glossary terms

Go to **Structure → Taxonomy → Glossary → Add term**

- **Name** — the word or phrase to highlight (e.g. `heart disease`)
- **Description** — the text shown in the tooltip
- Status → **Published**

### 2. Add content

Create any node (Article, Basic page, etc.) with body text that contains a glossary term name. Open the node on the frontend — matching words will be highlighted and interactive.

### 3. Clear cache after any changes to terms

```bash
ddev drush cr
# or on Windows:
vendor\bin\drush.bat cr
```

---

## Running Tests

### Install PHPUnit

```
composer require --dev phpunit/phpunit:"^9.6.21" --with-all-dependencies
```

### Unit tests (no database required)

```bash
# Linux / macOS
vendor/bin/phpunit web/modules/custom/glossary_tooltip/tests/src/Unit \
  --bootstrap web/modules/custom/glossary_tooltip/tests/bootstrap.php

# Windows
vendor\bin\phpunit web\modules\custom\glossary_tooltip\tests\src\Unit --bootstrap web\modules\custom\glossary_tooltip\tests\bootstrap.php
```

Expected output: `OK (21 tests, 33 assertions)`

### Kernel tests (database required)

**Linux / macOS:**

```bash
export SIMPLETEST_DB=mysql://root:@127.0.0.1/drupal9
export SIMPLETEST_BASE_URL=http://drupal9.test
vendor/bin/phpunit web/modules/custom/glossary_tooltip/tests/src/Kernel \
  --bootstrap web/core/tests/bootstrap.php
```

**Windows:**

```
set SIMPLETEST_DB=mysql://root:@127.0.0.1/drupal9
set SIMPLETEST_BASE_URL=http://drupal9.test
vendor\bin\phpunit web\modules\custom\glossary_tooltip\tests\src\Kernel --bootstrap web\core\tests\bootstrap.php
```

---

## How It Works

1. On full-page node views, `hook_node_view` registers a `#post_render` callback via `GlossaryTooltipProcessor`.
2. The processor loads all published glossary terms once per request, builds a single combined regex sorted longest-first to avoid partial matches, then walks the rendered HTML using `DOMDocument` + `DOMXPath` — safely skipping `<a>`, `<script>`, `<style>`, `<h1>`, `<h2>`, `<h3>`, and already-wrapped terms.
3. Each matched word is wrapped in `<span class="glossary-tooltip-term">` with the description and URL stored in `data-` attributes.
4. JavaScript (`Drupal.behaviors`) builds the tooltip card dynamically and positions it above or below the term based on available viewport space.
5. The render cache is tagged with `taxonomy_term_list` — it invalidates automatically when any glossary term is added, edited, published, unpublished, or deleted.

---

## File Structure

```
glossary_tooltip/
├── glossary_tooltip.info.yml         Module definition
├── glossary_tooltip.module           hook_node_view + post-render callback
├── glossary_tooltip.install          Creates the Glossary vocabulary on install
├── glossary_tooltip.services.yml     Registers GlossaryTooltipProcessor service
├── glossary_tooltip.libraries.yml    CSS + JS asset library
├── config/install/
│   └── taxonomy.vocabulary.glossary.yml
├── src/
│   └── GlossaryTooltipProcessor.php  Core processing logic
├── css/
│   └── glossary_tooltip.css
├── js/
│   └── glossary_tooltip.js
├── tests/
│   ├── bootstrap.php
│   └── src/
│       ├── Unit/
│       │   └── GlossaryTooltipProcessorTest.php  (21 unit tests, no DB)
│       └── Kernel/
│           └── GlossaryTooltipKernelTest.php     (8 kernel tests, DB required)
└── modules/
    └── glossary_tooltip_demo/        Optional submodule with sample content
```

---

## Tooltip Behaviour

| Scenario | Behaviour |
|---|---|
| Description ≤ 100 chars | Tooltip shows full description |
| Description > 100 chars | Description clamped to 3 lines + **Read more** link to term page |
| Multi-word term (e.g. `heart disease`) | Matched as a phrase, not split into individual words |
| Term inside a link | Skipped — existing links are never broken |
| Term inside h1 / h2 / h3 | Skipped — headings are not processed |
| Term already wrapped | Skipped — no double-wrapping on repeated renders |
| Glossary term updated | Node render cache invalidated automatically |
| Hover (desktop) | Tooltip opens; 120 ms grace period when cursor moves to tooltip |
| Click / tap (mobile) | Tooltip toggles |
| Click outside tooltip | Tooltip closes |
| Keyboard Enter / Space | Tooltip toggles |
| Keyboard Escape | Tooltip closes |
