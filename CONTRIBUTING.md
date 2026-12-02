# Contributing to SLAED CMS

> **Contribution Guidelines for SLAED CMS 8.0**

Thank you for your interest in contributing to SLAED CMS. This document describes the current contribution workflow, coding conventions, and project-specific rules that contributors should follow.

## Table of Contents

- [Code of Conduct](#code-of-conduct)
- [Getting Started](#getting-started)
- [Development Setup](#development-setup)
- [Coding Standards](#coding-standards)
- [Template Runtime Guidance](#template-runtime-guidance)
- [Commit Guidelines](#commit-guidelines)
- [Pull Request Process](#pull-request-process)
- [Testing](#testing)
- [Documentation](#documentation)

---

## Code of Conduct

Please read and follow our [Code of Conduct](CODE_OF_CONDUCT.md) before contributing.

---

## Getting Started

### Prerequisites

- **PHP:** 8.4+ (`composer.json` declares `>=8.4`)
- **Database:** PDO MySQL-compatible server (MySQL 8.0.16+ or MariaDB 10.5.2+)
- **Web Server:** Apache, Nginx, or IIS
- **Extensions:** PDO, JSON, mbstring, GD and cURL are required; Sodium, Fileinfo, Zip and Zlib are suggested: Sodium verifies an update signature faster than the pure-PHP fallback, Fileinfo, Zip and Zlib sharpen upload validation, and Zip and Zlib turn on the archives of their kind
- **Tools:** Git, Composer, Node (for the browser and visual gates)

### Fork and Clone

```bash
git clone https://github.com/YOUR-USERNAME/SLAED.git
cd SLAED

git remote add upstream https://github.com/SLAED-CMS/SLAED.git
```

---

## Development Setup

### 1. Database

Create an empty database on MariaDB 10.5.2+ or MySQL 8.0.16+. Do not import the schema by hand: the files in
`storage/update/sql/` carry the placeholders `{prefix}`, `{engine}`, `{charset}` and `{collate}`, which only the
installer fills in.

### 2. Writable Directories

PHP has to create files and folders in `config/`, `storage/` and `uploads/`. Where PHP runs under another account than the
one that owns the files, make that account the owner or open writing to its group:

```bash
chown -R <php-account> config/ storage/ uploads/
# or, with the account in the group of the folder
chmod -R 775 config/ storage/ uploads/
```

Where PHP runs under your own account, nothing has to change.

### 3. Installation

Open `setup.php` in the browser and walk its seven stops. The run writes `config/db.php`, `config/global.php`,
`config/security.php`, `config/layout.php`, `config/update.php` and `config/scheduler.php`, renames `admin.php` to the panel name you give, creates the first
administrator with the Node types and deletes `setup.php` at the end. In a working copy, keep `admin` as the panel
name and commit nothing the run changed: the deleted `setup.php` and the configuration files it rewrites
(`global.php`, `security.php`, `layout.php`, `scheduler.php` and the Node package `node.php`, `fields.php`,
`uploads.php`, `ratings.php`), which `git status` lists. A second installation needs
`git checkout -- public/setup.php config/` and the removal of
`config/db.php` and `config/update.php`, which git ignores.

### 4. Configuration

Review the files in `config/` and adjust local settings as needed for your environment.

---

## Coding Standards

### Core Principles

1. **Fast** - Avoid wasteful SQL, I/O, and repeated rendering work.
2. **Stable** - Prefer predictable behavior and small, safe changes.
3. **Effective** - Reuse real project patterns instead of inventing new ones.
4. **Productive** - Keep modules and helpers understandable.
5. **Secure** - Validate input, use prepared statements, and protect state-changing flows.

### Function Naming

Project functions use `verbNoun` naming with the approved verb set:

| Verb | Purpose |
|------|---------|
| `get` | Retrieve data |
| `set` | Save or assign |
| `add` | Create |
| `update` | Modify |
| `delete` | Remove |
| `is` | Boolean check |
| `check` | Validation |
| `filter` | Sanitization or normalization |

```php
function getTheme(): string {}
function setHead(array $seo = []): void {}
function addHackReport(string $msg): void {}
function isAdmin(bool $super = false): bool {}
function checkSiteToken(string $tok = '', string $scope = 'ajax'): bool {}
function filterText(string $message, int $type = 0): string {}
```

Additional constraints:

- apply these naming rules to new code and to existing code that is explicitly
  being rewritten or refactored
- function names must use `camelCase`
- function names must use letters only
- function names must not contain `_`
- function names must not contain digits
- function names must be 6-24 characters long
- function names must follow verb + noun

Template helper functions in `core/helpers.php` follow the current project naming split:

- shared template helpers: `getTpl...()`
- admin-scoped template helpers: `getTplAdmin...()`

### Variable Naming

- Prefer short variable names.
- Use lowercase variable names in the existing project style.
- Avoid unnecessary compound names.

Current repository rules are stricter than the examples in this section:

- variable names must be lowercase only
- variable names must use letters only
- variable names must not use digits
- variable names must be 2-8 characters long, except loop counters (`$i`, `$j`, `$k`) and parameters of single-expression closures (`fn($v) => ...`)

```php
$id = 0;
$cfg = [];
$list = [];
$text = '';
```

### Strings and Arrays

- Prefer single quotes for plain strings.
- Use short array syntax `[]`.
- Keep string concatenation consistent with the surrounding file style.

```php
$text = 'Hello';
$list = ['a', 'b'];
$html = '<div class="'.$cls.'">'.$text.'</div>';
```

### SQL

Use prepared statements with named placeholders through `Database` methods:

```php
$db->getSqlQuery(
    'SELECT id, name FROM '.PREFIX_DB.'_users WHERE id = :id',
    ['id' => $id]
);
```

Never concatenate user-controlled input into SQL strings.

### Input Validation

Use `getVar()` instead of raw `$_GET`, `$_POST`, or `$_REQUEST` access:

```php
$id = getVar('post', 'id', 'num');
$name = getVar('post', 'name', 'name', '');
$url = getVar('post', 'url', 'url', 'https://');
$text = getVar('post', 'text', 'text', '');
```

The type map in `getVar()` carries `num`, `let`, `word`, `name`, `title`, `text`, `url`, `var`, `bool`, `time`, `date` and `raw`.

### Constants

Use `_UPPER_CASE` constants:

```php
define('_ERR_FILE', 'File not found: %1$s');
define('_USR_ACTIVE', 'User is active');
```

If a new user-facing constant is required, update all bundled locales where that constant is expected.

### Config Files

Reserved files in `config/`:

- `header.php`
- `chmod.php`
- `local.php`

Do not use these names for module configuration files.

### Admin Module Conventions

- Use `$afile` for admin entry routing.
- Use `setRedirect()` for redirects.
- Keep admin handlers in named functions instead of large inline switch bodies when touching a file substantially.

```php
global $afile;
setRedirect($afile.'.php?name=modules');
```

### Language Loading

Use `getLang()` to load module language files. Do not call `setLang()` from modules.

```php
getLang('news');
getLang('news', true);
getLang('admin');
```

### Page Lifecycle

Frontend modules typically follow this flow:

```php
getLang('news');
setHead(['title' => _NEWS]);
echo $cont;
setFoot();
```

Admin pages are handled by the admin runtime and do not use the frontend lifecycle in the same way.

### Content Parsers and Editors

- **Parsing:** Use `Parser::filterContent()` from `core/classes/parser.php` to render Markdown and the SLAED tags to HTML.
- **Editors:** When building forms, use `Editor::getContent()` for WYSIWYG textareas and `Editor::getCode()` for syntax highlighting fields. Do not manually output generic `<textarea>` tags with custom JS initializers.

---

## Template Runtime Guidance

The file-backed template runtime is:

- `core/classes/template.php`

No PHP file hardcodes a class attribute, an inline style or an HTML tag, and `php tools/ui-audit.php --markup` is the gate that keeps it that way — its limit is `0`, so the next one fails the run. The one named exception is `config/filetype.php`, whose attachment templates are edited by the administrator through the panel and are configuration that happens to be markup. Language files are out of scope as well: markup inside a translated sentence moves with the translation.

For new template work:

- Render through the `Template` runtime.
- Use the shared `$tpl` runtime object when available.
- Keep HTML in template files under `templates/*`.
- Place a reusable component in `partials/<name>.html` and call it with `{% component '<name>' %}…{% endcomponent %}`.
- A component may keep its CSS and JS beside the HTML file under the same name (`partials/<name>.css`, `partials/<name>.js`). `addAssetPath()` detects such a pair at compile time and adds the asset to the page, so registration stays colocated with the template. No shipped partial uses this today; it is available, not idiomatic.
- Do not introduce new PHP-side rendering paths that bypass the active `Template` runtime unless the task explicitly requires it.

Runtime methods:

```php
$tpl->getHtmlPage('message', $data);
$tpl->getHtmlPart('login-nav', $data);
$tpl->getHtmlFrag('alert', $data);
```

### SEO Head Overrides

The current frontend runtime also supports central SEO overrides through `setHead()`:

```php
setHead([
    'title' => $title,
    'canon' => 'index.php?name=forum&op=view&id='.$id,
    'robots' => 'noindex, follow',
]);
```

Rules:

- `canon` overrides the centrally generated canonical URL
- `robots` overrides the default robots meta value
- if `canon` is omitted, the runtime builds the canonical URL from normalized route parameters

---

## Commit Guidelines

### Use the Commit Template

```bash
git config commit.template .gitmessage
```

### Commit Message Format

```
Type: Short description

Extended context explaining what changed and why.
```

Common types:

- `Feature`
- `Fix`
- `Refactor`
- `Docs`
- `Style`
- `Test`
- `Chore`
- `Perf`

Keep commits focused and atomic where possible.

---

## Pull Request Process

### Before Submitting

1. Sync with upstream.
2. Run relevant tests and syntax checks.
3. Update documentation when behavior or developer workflow changes.

### Checklist

- [ ] Code follows the coding standards above
- [ ] SQL uses prepared statements
- [ ] User input is validated
- [ ] New comments are written in English
- [ ] Relevant tests were run
- [ ] Documentation was updated when needed

In the PR description, include:

- Summary
- Testing performed
- Breaking changes, if any
- Related issues or context

---

## Testing

Run the checks that match your change scope:

```bash
./vendor/bin/phpunit
./vendor/bin/phpstan analyse
./vendor/bin/php-cs-fixer fix --dry-run --diff --using-cache=no --config=.php-cs-fixer.dist.php <paths>
php -l path/to/file.php
```

Project configuration:

- PHPUnit config: `phpunit.xml`
- PHPStan config: `phpstan.neon`
- Composer dev tools: `composer.json`
- Composer scripts: `composer test`, `composer test:fast` (parallel, without the group `release`), `composer test:release`, `composer analyse`, `composer quality`

### Theme And Markup Gates

A change under `public/templates/`, `core/`, `admin/`, `modules/`, `public/plugins/`, `tests/`, or to a `tools/ui-*` file, also has to pass the theme gates:

```bash
npm run ui:gates
```

`tools/hooks/pre-commit` runs the same fast set on every commit that carries such a file. **It has to be enabled per machine**: `core.hooksPath` lives in `.git/config`, which no clone or pull carries, so `npm install` sets it through `postinstall` and `npm run ui:hooks` sets it by hand. `SLAED_SKIP_GATES=1` skips one commit. The hook refuses to pass when `php` is not on the PATH of the shell git runs hooks in, or when `vendor/` is absent, rather than stepping aside quietly.

No count can see a moved pixel, so a change to theme CSS or to a canon template additionally needs the visual pair — `npm run ui:before` **before** you start editing and `npm run ui:after` afterwards. Both require `SLAED_UI_USER` and `SLAED_UI_PASS` in the environment and refuse to start without them. See [docs/TEMPLATES.md](docs/TEMPLATES.md) for the full gate table.

---

## Documentation

### Code Comments

- Write comments in English.
- Explain intent where needed.
- Avoid comments that restate obvious code.

### File Headers

For new PHP files:

```php
<?php
# Author: Eduard Laas
# 2005 - 2026 SLAED
# License: MIT
# Website: slaed.net
```

### Public Docs

When updating public documentation:

- prefer code-backed claims
- avoid unsupported metrics and guarantees
- keep useful detail when it reflects the current repository

---

## Questions

- **Forum:** [slaed.net/forum](https://slaed.net/index.php?name=forum)
- **Documentation EN:** [slaed.info](https://slaed.info)
- **Documentation DE:** [slaed.de](https://slaed.de)
- **Email:** info@slaed.net

---

*SLAED CMS © 2005 - 2026 Eduard Laas. Released under MIT License.*
