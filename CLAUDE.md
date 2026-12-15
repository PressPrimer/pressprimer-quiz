# PressPrimer Quiz - Development Guide

## Project Overview

PressPrimer Quiz is an enterprise-grade quiz and assessment plugin for WordPress. It was approved by WordPress.org in January 2025 (v1.0.0) and version 2.0.0 was released in January 2026.

**This plugin is live and in the hands of users. All changes must be made carefully.**

---

## AI Development Workflow (CRITICAL)

These rules govern how AI assistants work on this codebase.

### Branching Strategy

**Work directly on the `develop` branch.** Feature branches are not required for solo development.

- `main` - Release branch, tagged versions, deploys to WordPress.org
- `develop` - Active development branch (DEFAULT)

### Commit Approval Required

**Do NOT commit changes without user approval.** Before committing:
1. Show the user what changes will be committed
2. Wait for explicit approval to commit
3. Only then run `git commit`

### Cross-Plugin Changes Require Approval

**WARN before modifying other plugins.** If working on an addon (Educator, School, Enterprise) and a change to the free plugin is needed:
1. STOP and notify the user
2. Explain what change is needed in the free plugin and why
3. Wait for approval before making changes to the free plugin
4. Coordinate releases - both plugins may need to be released together

### Prompt-Based Development

**STOP after completing each prompt.** When the user provides numbered prompts (e.g., "Prompt 4.1", "Prompt 4.2"), complete ONE prompt at a time and then STOP to allow the user to:
1. Review and test the implementation
2. Provide feedback or corrections
3. Decide whether to proceed to the next prompt

**DO NOT:**
- Automatically continue to the next prompt
- Batch multiple prompts together
- Assume the user wants you to proceed without confirmation

### Mandatory Code Quality Checks

**Run these checks on ALL code changes before requesting commit approval:**

All PHP commands use Local's bundled PHP. Resolve the newest available binary
first — Local's bundled version changes with app updates, so never hardcode a
versioned path:

```bash
PHP=$(ls -d ~/Library/Application\ Support/Local/lightning-services/php-8.*/bin/darwin-arm64/bin/php /Applications/Local.app/Contents/Resources/extraResources/lightning-services/php-8.*/bin/darwin-arm64/bin/php 2>/dev/null | sort -V | tail -n1)
```

1. **PHP Syntax Check** - On any new or modified PHP files:
   ```bash
   "$PHP" -l path/to/file.php
   ```

2. **PHPCS (WordPress Coding Standards)** - On modified PHP files:
   ```bash
   "$PHP" ./vendor/bin/phpcs --standard=phpcs.xml.dist --report=full path/to/file.php
   ```

3. **Security-Specific Checks** - On files handling user input, database queries, or output:
   ```bash
   "$PHP" ./vendor/bin/phpcs --standard=WordPress-Extra --sniffs=WordPress.Security.EscapeOutput,WordPress.Security.ValidatedSanitizedInput,WordPress.Security.NonceVerification,WordPress.DB.PreparedSQL --report=full path/to/file.php
   ```

4. **PHP Compatibility (7.4 - 8.5)** - On new PHP files:
   ```bash
   "$PHP" ./vendor/bin/phpcs --standard=PHPCompatibilityWP --runtime-set testVersion 7.4-8.5 --extensions=php path/to/file.php
   ```

5. **JavaScript Lint** - If JavaScript was modified:
   ```bash
   npm run lint:js
   ```

6. **Build Check** - If React components were modified:
   ```bash
   npm run build
   ```

**If any check fails, fix the issues before requesting commit approval.**

### Database Migrations

**Database changes require extra care.** When modifying database schema:

1. **Backward compatibility** - Old versions of the plugin should not break with new schema
2. **Migration path** - Include migration code in `class-ppq-migrator.php`
3. **Test both directions** - New plugin with old data, and ensure clean installs work
4. **Document changes** - Note schema changes in commit message and changelog

### Deprecation Warnings

**Features should not be removed without warning.** Before removing a feature:

1. Add deprecation notice in one version (e.g., "Feature X is deprecated and will be removed in version Y")
2. Log deprecation warnings with `_deprecated_function()` or `_deprecated_argument()`
3. Actually remove the feature in the next major version
4. Document the removal in the changelog

### Version Compatibility

**Addons must be compatible with the free plugin version they require.** When making changes:

1. Check if the change affects addon compatibility
2. If addons depend on a function/hook being changed, consider the impact
3. Update `MIN_CORE_VERSION` constants in addons if breaking changes are made
4. Coordinate releases when free plugin changes require addon updates

### Changelog Discipline

**Only certain commit types appear in public changelogs:**

| Prefix | In Changelog? | Description |
|--------|---------------|-------------|
| `feat:` | Yes | New features |
| `fix:` | Yes | Bug fixes |
| `perf:` | Yes | Performance improvements |
| `refactor:` | Yes | Code changes (if user-facing) |
| `docs:` | No | Documentation only |
| `chore:` | No | Build, tooling, maintenance |
| `wip:` | No | Work in progress |
| `test:` | No | Tests only |
| `style:` | No | Code style/formatting |

**Changelog entries need to be copy/paste friendly** for Knowledge Base articles. Write them as user-facing descriptions, not technical implementation notes.

### Testing After Merges

**After merging to main, verify the release works:**

1. Build a fresh zip from main branch
2. Test installation on a clean WordPress site
3. Test upgrade from previous version
4. Verify all features work as expected

### Coordinated Releases

**When changes span multiple plugins:**

1. Make changes to free plugin first
2. Test that addon still works with updated free plugin
3. Release free plugin
4. Then release addon updates
5. Document in both changelogs that versions are coordinated

### Cross-Plugin Investigation Required

**Always search ALL 4 plugins** when looking for patterns, implementations, or references. The PressPrimer Quiz ecosystem consists of:

1. `pressprimer-quiz/` — Free plugin (WordPress.org)
2. `pressprimer-quiz-educator/` — Educator addon ($149/yr)
3. `pressprimer-quiz-school/` — School addon ($299/yr)
4. `pressprimer-quiz-enterprise/` — Enterprise addon ($499/yr)

**Before building any new feature:**
1. Search ALL 4 plugin codebases for similar existing implementations
2. Study how existing features handle the same concerns (data access, UI patterns, hooks)
3. Match the established patterns exactly — do not reinvent solutions that already exist
4. If a pattern exists in one addon, it is the reference implementation for all addons

**Never conclude something "doesn't exist" after checking only 1-2 plugins.** A feature may be implemented in any of the 4 plugins.

### Study Existing Implementations First

**Before building any new page, component, or feature, ALWAYS find and read the closest existing equivalent.** Do not start writing code until you understand the established patterns.

For example:
- Building a new **report page**? Read the School addon's `ItemAnalysisPage.jsx` AND the free plugin's `Reports.jsx` first
- Building a new **admin editor**? Read `BankEditor.jsx` or `GroupEditor.jsx` first
- Building a new **REST endpoint**? Read an existing controller in the same plugin first
- Building a new **settings panel**? Read the free plugin's `SettingsPanel.jsx` first

**What to study in existing implementations:**
1. HTML structure and CSS class names (exact wrapper elements)
2. How data is fetched (API paths, hooks, error handling)
3. How different user roles are handled (admin vs teacher vs student)
4. How the feature integrates with other plugins (filters, actions, white-label)
5. What libraries and components are used (Ant Design vs native HTML)
6. Loading states, empty states, and error states

### Role-Based Data Access (CRITICAL)

**ALL data output must consider the user's role.** The Educator addon implements a data isolation system where teachers see their students' data and the attempts on quizzes they own, while admins see everything.

#### How Data Isolation Works

The `Data_Isolation_Service::get_visible_user_ids()` method returns:
- **Admins** (`manage_all_groups` capability): `null` — no filtering, see all data
- **Teachers** (`manage_own_groups` capability): `array` — themselves plus the students of the groups they teach. Co-teachers are not included (since Educator 3.2). `Data_Isolation_Service::is_group_scoped_teacher()` tells these users apart.
- **Students**: `array( $current_user_id )` — only their own data

#### Report Scope for Quiz Attempts (Educator 3.2+)

Reports on quiz attempts show a user who isn't an admin:
- **Every attempt on the quizzes they own**, including guests and students outside their groups
- **Plus, for a group-scoped teacher,** their own and their students' attempts on any quiz
- Users without groups (an LMS instructor, say) get only the first: free's owner scope
- Guest consent shows only on quizzes the viewer owns

Free 3.2's reports apply this through the `pressprimer_quiz_report_visible_user_ids` filter, which Educator hooks. Educator reports use `get_report_user_ids( $user_id, $quiz_ids )` (one quiz, or the same students across a few quizzes; `null` = every attempt) or `get_report_scope_sql( $user_id, $user_column, $owner_column )` (a report over many quizzes). Don't scope an attempt report by `get_visible_user_ids()` alone: that drops attempts on the teacher's own quizzes by users outside their groups.

#### When Building Reports or Data Endpoints

1. **Always call `get_visible_user_ids()`** to determine which users' data to include (for attempt reports, use the report scope above)
2. **Use `build_user_clause()`** to add appropriate WHERE clauses:
   - `null` → no clause (admin sees all)
   - `array(...)` → `AND user_id IN (1, 2, 3)`
   - Empty array → `AND 1=0` (no access)
3. **Test with both admin and teacher roles** — verify teachers see only their students' data and their own quizzes' attempts
4. **Aggregate statistics** (averages, distributions) must use the same scope as the rows — a teacher should not see score distributions that include attempts they couldn't open

#### Checklist for New Reports/Endpoints

- [ ] Does the endpoint call `get_visible_user_ids()` (or, for attempt reports, the report-scope helpers)?
- [ ] Does the SQL query include the user visibility clause?
- [ ] Does the response data change appropriately for admin vs teacher?
- [ ] Are aggregate calculations scoped to visible users only?
- [ ] Are quiz/question lists filtered to only those the user can access?

---

## WordPress.org Coding Standards

These rules were established during the WordPress.org plugin review process. **All code must follow these standards.**

---

## SQL Security (CRITICAL)

### Use `%i` Placeholder for Field/Column Names

```php
// CORRECT
$query = $wpdb->prepare( "SELECT * FROM {$table} WHERE %i = %s", $field, $value );

// WRONG - Do not use esc_sql() for field names
$query = $wpdb->prepare( "SELECT * FROM {$table} WHERE " . esc_sql( $field ) . " = %s", $value );
```

### Never Interpolate Variables for ORDER Direction

```php
// CORRECT - Hardcode ASC/DESC in separate branches
$is_asc = 'ASC' === strtoupper( $args['order'] );
if ( $is_asc ) {
    $query = $wpdb->prepare( "SELECT * FROM {$table} ORDER BY %i ASC", $field );
} else {
    $query = $wpdb->prepare( "SELECT * FROM {$table} ORDER BY %i DESC", $field );
}

// WRONG - Do not interpolate $order_dir even if validated
$order_dir = in_array( $order, ['ASC', 'DESC'] ) ? $order : 'DESC';
$query = $wpdb->prepare( "SELECT * FROM {$table} ORDER BY %i {$order_dir}", $field );
```

### Always Validate Field Names Against a Whitelist

```php
$queryable_fields = static::get_queryable_fields();
if ( ! in_array( $field, $queryable_fields, true ) ) {
    $field = 'id'; // Default to safe field
}
```

### No String Manipulation on SQL

```php
// WRONG - str_replace on SQL is NEVER safe
$sql = $wpdb->prepare( "SELECT * FROM {$table} WHERE status = %s", $status );
$count_sql = str_replace( 'SELECT *', 'SELECT COUNT(*)', $sql ); // REJECTED

// CORRECT - Write separate queries
$count_sql = $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s", $status );
```

---

## Input Sanitization (CRITICAL)

### Sanitize Immediately When Receiving Input

```php
// CORRECT
$quiz_id = isset( $_POST['quiz_id'] ) ? absint( $_POST['quiz_id'] ) : 0;

// WRONG - Sanitizing later
$quiz_id = $_POST['quiz_id'];
// ... other code ...
$quiz_id = absint( $quiz_id );
```

### Sanitize Arrays Element by Element

```php
// CORRECT
$answers = isset( $_POST['answers'] )
    ? array_map( 'sanitize_text_field', wp_unslash( $_POST['answers'] ) )
    : [];

// For nested arrays with mixed types
$data_raw = isset( $_POST['data'] ) ? wp_unslash( $_POST['data'] ) : [];
$data = [
    'name'  => isset( $data_raw['name'] ) ? sanitize_text_field( $data_raw['name'] ) : '',
    'count' => isset( $data_raw['count'] ) ? absint( $data_raw['count'] ) : 0,
    'email' => isset( $data_raw['email'] ) ? sanitize_email( $data_raw['email'] ) : '',
];
```

### json_decode() Is NOT Sanitization

```php
// BAD - json_decode doesn't sanitize
$data = json_decode( wp_unslash( $_POST['data'] ), true );
// Using $data directly - NOT SAFE

// GOOD - Sanitize after decoding
$raw = json_decode( wp_unslash( $_POST['data'] ), true );
if ( ! is_array( $raw ) ) {
    $raw = [];
}
$data = [
    'title'   => isset( $raw['title'] ) ? sanitize_text_field( $raw['title'] ) : '',
    'content' => isset( $raw['content'] ) ? wp_kses_post( $raw['content'] ) : '',
];
```

### Never Iterate Over Entire Superglobals

```php
// WRONG - Processing ALL parameters
foreach ( $_GET as $key => $value ) { ... }

// CORRECT - Only process expected parameters
$filter_quiz = isset( $_GET['filter_quiz'] ) ? absint( $_GET['filter_quiz'] ) : 0;
```

### File Uploads - Always Validate

```php
// WRONG - Passing $_FILES directly
$result = $processor->process_upload( $_FILES['file'] );  // REJECTED

// CORRECT - Validate first
if ( ! isset( $_FILES['file'] ) || $_FILES['file']['error'] !== UPLOAD_ERR_OK ) {
    wp_send_json_error( [ 'message' => 'Upload failed' ] );
}

$allowed_types = [ 'pdf' => 'application/pdf' ];
$file_type = wp_check_filetype( $_FILES['file']['name'], $allowed_types );

if ( ! $file_type['ext'] ) {
    wp_send_json_error( [ 'message' => 'Invalid file type' ] );
}
```

---

## Output Escaping (CRITICAL)

### Use `wp_kses()` for Complex HTML - phpcs:ignore Is NOT Acceptable

```php
// REJECTED - phpcs:ignore for escaping
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
echo $this->render_question( $item, $index );  // REJECTED

// CORRECT - wp_kses with allowed tags
$allowed_html = wp_kses_allowed_html( 'post' );
$allowed_html['input'] = [
    'type'    => true,
    'name'    => true,
    'value'   => true,
    'checked' => true,
    'class'   => true,
    'id'      => true,
];
$allowed_html['label'] = [ 'for' => true, 'class' => true ];
echo wp_kses( $this->render_question( $item, $index ), $allowed_html );
```

### Never Use Inline Styles for Hiding Elements

```php
// WRONG - wp_kses strips inline styles
<div style="display: none;">...</div>

// CORRECT - Use CSS class
<div class="ppq-hidden">...</div>
// With CSS: .ppq-hidden { display: none !important; }
```

### wp_add_inline_style() Needs CSS Sanitization

```php
// WRONG - Unsanitized CSS
$css = $this->get_theme_css();
wp_add_inline_style( 'my-style', $css );  // REJECTED

// CORRECT - Build from validated values
$color = sanitize_hex_color( $settings['color'] ) ?: '#333333';
$size = absint( $settings['size'] ) ?: 16;
$css = sprintf( '.my-class { color: %s; font-size: %dpx; }', $color, $size );
wp_add_inline_style( 'my-style', $css );
```

### Escape Appropriately by Context

```php
esc_url( $url );           // URLs
esc_attr( $attribute );    // HTML attributes
esc_html( $text );         // Text content
wp_kses_post( $html );     // Post-like HTML content
wp_kses( $html, $allowed ); // Controlled HTML
esc_textarea( $content );  // Textarea content
wp_json_encode( $data );   // JSON in script tags
```

---

## Date/Time Handling (CRITICAL)

Getting timezones wrong here is easy and silent — a bug only shows on non-UTC
sites, so it passes testing on a default (UTC) install. Follow these rules.

### Know the storage basis

| Plugin | Stored as | Written with |
|--------|-----------|--------------|
| Free, Educator | **WordPress local time** | `current_time( 'mysql' )` |
| School, Enterprise | **GMT/UTC** (some columns) | `current_time( 'mysql', true )` |

Attempt `started_at`/`finished_at`, and `created_at`/`updated_at` on questions,
quizzes, and banks, are all **local** time. Never assume — check how the column
is written before formatting it.

### Never leave a local-time column to its default

`DEFAULT CURRENT_TIMESTAMP` and `ON UPDATE CURRENT_TIMESTAMP` use the
**database server's clock**, which is UTC on many hosts — not site time. Since
3.2.0 the code writes these columns itself:

- Free models list their timestamp columns in `get_timestamp_columns()`;
  `create()` and `save()` write them with `current_time( 'mysql' )` (a save that
  changes nothing leaves `updated_at` alone). After a raw write that changes a
  row, call the model's `touch()`.
- A raw `INSERT` sets `created_at`/`added_at`; a raw `UPDATE` that changes a row
  sets `updated_at`, or keeps it with `updated_at = updated_at` when the change
  isn't an edit (a migration, say).
- Tables: questions, question revisions, categories, banks, bank memberships
  (`added_at`), quizzes, quiz templates (free); groups, group members
  (`added_at`), assignments (Educator, once its conversion has run:
  `PressPrimer_Quiz_Educator_Migrator::writes_local_times()`).

Rows written before 3.2.0 were moved to site time once by
`PressPrimer_Quiz_Database_Clock` (free step 3.2.0.3; Educator's own run) where
the database clock had a fixed offset.

### Displaying a LOCAL-stored value

**Never** wrap `strtotime()` in `wp_date()` / `date_i18n()` for a local value:

```php
// WRONG — double shift. strtotime() parses the local string as UTC (WP pins
// PHP's default TZ to UTC), then wp_date() shifts to the site TZ again. On a
// non-UTC site the time is off by the site's UTC offset.
echo esc_html( wp_date( get_option( 'date_format' ), strtotime( $attempt->started_at ) ) );

// CORRECT — the shared helper (free plugin; addons can call it too).
echo esc_html( PressPrimer_Quiz_Helpers::format_local_datetime( $attempt->started_at ) );

// CORRECT — a specific format (date only, custom format, etc.).
echo esc_html( PressPrimer_Quiz_Helpers::format_local_datetime( $attempt->started_at, get_option( 'date_format' ) ) );

// CORRECT — plain WordPress equivalent when the helper is unavailable.
echo esc_html( mysql2date( get_option( 'date_format' ), $attempt->started_at ) );
```

`mysql2date()` interprets the string as site-local (`wp_timezone()`) and formats
it in the site timezone — exactly what "show the time in the user's WordPress
settings" means. `PressPrimer_Quiz_Helpers::format_local_datetime( $value, $format = '' )`
wraps it, defaults to the site date + time format, and returns `''` for empty
values.

### Needing the TIMESTAMP of a local-stored value

There is exactly ONE correct way. Use the shared helper (free plugin, since
3.1.0; addons whose minimum core version includes it call it too):

```php
$timestamp = PressPrimer_Quiz_Helpers::local_datetime_to_timestamp( $item->created_at ); // real epoch
```

In an addon that cannot assume free 3.1+, use the WordPress equivalent the
helper wraps:

```php
$timestamp = (int) get_gmt_from_date( $item->created_at, 'U' ); // real epoch
```

**Both alternatives are WRONG and are off by the site's UTC offset on non-UTC
sites** (fixed across free + addons in Aug 2026 — do not reintroduce):

```php
// WRONG — since WP 5.3, mysql2date( 'U', ... ) returns timestamp PLUS the
// site's UTC offset (core: a value that "should never be used"). Comparing it
// against time() drifts by the offset.
$timestamp = mysql2date( 'U', $item->created_at );

// WRONG — strtotime() parses the local string as UTC (WP pins PHP's default
// TZ to UTC), also drifting by the offset.
$timestamp = strtotime( $item->created_at );
```

### The current time: `time()`, never `current_time( 'timestamp' )`

`current_time( 'timestamp' )` is NOT the current Unix time — it is
`time() + site offset` (a "WordPress timestamp"). Never compare it against a
real epoch (`time()`, `strtotime()` of a UTC string,
`local_datetime_to_timestamp()`, `get_gmt_from_date( ..., 'U' )`) — the
comparison drifts by the site offset. Standard: all epoch math uses **real
epochs** — `time()` for now, the helper for stored local values.

**Shifted-pair caution:** legacy code sometimes pairs two equally-shifted
values (e.g. `strtotime( $local_a ) - strtotime( $local_b )`, or
`strtotime( current_time( 'mysql' ) )` vs `strtotime( $local_stored )`). The
difference is coincidentally correct, but the intermediate values are not real
epochs — never store, emit, or compare them outside the pair. When touching
such code, convert both sides to real epochs via the helper.

### GMT-stored values (School / Enterprise)

Do **not** use `mysql2date()` (it assumes local). Convert from GMT:

```php
echo esc_html( get_date_from_gmt( $row->created_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) );
```

For the timestamp of a GMT-stored value, `strtotime( $row->created_at )` IS
correct (the string is UTC and PHP's default TZ is pinned to UTC) — compare it
against `time()`.

### React / front-end

Parse the MySQL string as local wall-clock and do **not** append `'Z'` (which
marks it UTC and reintroduces the offset). See the reference implementation in
`src/reports/utils/dateUtils.js` (`formatDate`).

---

## Prefixing (CRITICAL)

### 4+ Character Prefix Required

WordPress.org requires **minimum 4 characters** for global namespace identifiers.

```php
// CORRECT - 4+ character prefix
define( 'PRESSPRIMER_QUIZ_VERSION', '1.0.0' );
function pressprimer_quiz_init() {}
set_transient( 'pressprimer_quiz_cache', $data );
wp_localize_script( 'ppq-quiz', 'pressprimer_quiz_data', $data );

// WRONG - 3 character prefix (REJECTED)
define( 'PPQ_VERSION', '1.0.0' );
function ppq_init() {}
set_transient( 'ppq_cache', $data );
wp_localize_script( 'ppq-quiz', 'ppqData', $data );
```

### Items That Need 4+ Char Prefix

- All `define()` constants
- All global functions
- All classes (class names)
- All hook names (do_action, apply_filters)
- All AJAX action names
- All option names
- **All transient names** (commonly missed!)
- All user/post meta keys
- All shortcode names
- All menu slugs
- **All wp_localize_script object names** (commonly missed!)
- All registered scripts/styles handles

---

## Prohibited Code Patterns

### Never Use These

```php
eval()           // Security risk - REJECTED
create_function() // Deprecated - REJECTED
extract()        // Security risk - REJECTED
goto             // REJECTED
```

### Heredoc/Nowdoc Syntax Is Prohibited

```php
// WRONG - Heredoc not allowed
$html = <<<HTML
<div class="my-class">Content</div>
HTML;

// CORRECT - Use string concatenation or sprintf
$html = '<div class="' . esc_attr( $class ) . '">' . esc_html( $content ) . '</div>';
```

### No Inline Script/Style Tags in PHP

```php
// WRONG - Inline tags rejected
?>
<script>var data = <?php echo wp_json_encode( $data ); ?>;</script>
<?php

// CORRECT - Use WordPress functions
wp_localize_script( 'my-script', 'myData', $data );
wp_add_inline_script( 'my-script', 'console.log("loaded");' );
wp_add_inline_style( 'my-style', '.class { color: red; }' );
```

---

## Required in Distribution

### External Services Disclosure

If plugin connects to external services (OpenAI, etc.), readme.txt MUST include:

```
== External Services ==

This plugin connects to [Service Name] for [purpose].
- When: [When data is sent]
- What data: [What is transmitted]
- Terms of Service: [URL]
- Privacy Policy: [URL]
```

### Minified/Compiled Assets

For any `.min.js`, `.min.css`, or build output:
- Include source files in plugin, OR
- Link to public repository in readme.txt
- Document build instructions

### Files That Must NOT Be in Release ZIP

- `.git`, `.gitignore`, `.gitattributes`
- `node_modules`, `package-lock.json`
- `.wordpress-org` folder
- Test directories (`tests/`, `spec/`)
- Config files (`phpunit.xml`, `phpcs.xml.dist`, `webpack.config.js`)
- IDE folders (`.idea`, `.vscode`)
- `.env` files
- `.dist`, `.bak`, `.sample` files

---

## Admin UI Development (CRITICAL)

**All WordPress admin pages MUST use React with Ant Design for consistency.** Do not use plain PHP forms or vanilla JavaScript for admin interfaces.

### Required Stack for Admin UIs

- **React** - Via `@wordpress/element`
- **Ant Design** - UI component library (Form, Input, Button, Table, Select, etc.)
- **@wordpress/i18n** - For translations (`__()`, `sprintf()`)
- **@wordpress/api-fetch** - For REST API calls

### Admin Page Types and Their React Patterns

| Page Type | Example | Key Components |
|-----------|---------|----------------|
| **Editor** (create/edit) | Question Editor, Quiz Editor, Bank Editor | Form, Input, Select, Button, Card |
| **List + Detail** | Banks list → Bank questions | WP_List_Table (PHP) + React detail view |
| **Dashboard** | Main dashboard | Cards, Charts, Tables |
| **Settings** | Settings page | Tabs, Form, Switch, Select |
| **Wizard** | Import wizard | Steps, Form, Table (preview) |
| **Reports** | Quiz reports | DatePicker, Table, Charts |

### File Structure for React Components

```
src/
├── {feature}/
│   ├── components/
│   │   ├── {Feature}Editor.jsx    # Main component
│   │   ├── {SubComponent}.jsx     # Child components
│   │   └── index.js               # Exports
│   ├── hooks/
│   │   └── use{Feature}.js        # Custom hooks
│   └── index.js                   # Entry point
```

### Standard React Component Template

```jsx
/**
 * {Feature} Editor - Main Component
 *
 * @package PressPrimer_Quiz
 * @since 1.0.0
 */

import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import {
    Layout,
    Form,
    Input,
    Button,
    message,
    Spin,
    Card,
} from 'antd';
import { SaveOutlined, CloseOutlined } from '@ant-design/icons';

const { Content } = Layout;

const FeatureEditor = ({ initialData = {} }) => {
    const [form] = Form.useForm();
    const [loading, setLoading] = useState(false);
    const [saving, setSaving] = useState(false);

    // ... component logic

    return (
        <Layout className="ppq-feature-editor">
            <Content style={{ padding: '24px 0' }}>
                {/* Component JSX */}
            </Content>
        </Layout>
    );
};

export default FeatureEditor;
```

### PHP Side: Mounting React Components

```php
// In admin class - render page with mount point
public function render_page() {
    ?>
    <div class="wrap">
        <div id="ppq-feature-editor-root"></div>
    </div>
    <?php
}

// Enqueue the built script
wp_enqueue_script(
    'ppq-feature-editor',
    PRESSPRIMER_QUIZ_PLUGIN_URL . 'build/feature-editor.js',
    array( 'wp-element', 'wp-i18n', 'wp-api-fetch' ),
    PRESSPRIMER_QUIZ_VERSION,
    true
);

// Pass initial data to React
wp_localize_script(
    'ppq-feature-editor',
    'pressprimer_quiz_feature_data',
    array(
        'initialData' => $data,
        'restUrl'     => rest_url( 'ppq/v1/' ),
        'nonce'       => wp_create_nonce( 'wp_rest' ),
    )
);
```

### Webpack Entry Points

Each admin feature needs an entry in `webpack.config.js`:

```js
entry: {
    'question-editor': './src/question-editor/index.js',
    'quiz-editor': './src/quiz-editor/index.js',
    'bank-editor': './src/bank-editor/index.js',
    'dashboard': './src/dashboard/index.js',
    'settings': './src/settings-panel/index.js',
    'reports': './src/reports/index.js',
    // Add new features here
},
```

### What NOT to Do

```php
// WRONG - Plain PHP form
<form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
    <input type="text" name="title" />
    <button type="submit">Save</button>
</form>

// WRONG - Inline JavaScript
<script>
jQuery('#my-button').click(function() { ... });
</script>

// WRONG - Inline styles in PHP
<style>.my-class { color: red; }</style>
```

### When WP_List_Table Is Acceptable

WP_List_Table (PHP) is acceptable for **list views** that:
- Show tabular data with standard WordPress styling
- Need bulk actions, pagination, and sorting
- Link to React-based edit/detail pages

Example: Banks list uses WP_List_Table, but clicking "Edit" opens the React BankEditor.

### apiFetch Path Convention (CRITICAL)

**Always use relative paths with `apiFetch`.** The `@wordpress/api-fetch` package automatically prepends the site's REST root URL.

```jsx
// CORRECT — relative path
apiFetch({ path: '/ppq/v1/quizzes' });
apiFetch({ path: `/ppq/v1/quizzes/${quizId}` });

// WRONG — full URL from rest_url() (apiFetch will double-prepend the root)
apiFetch({ path: restUrl + 'quizzes' });      // Results in /wp-json/wp-json/...
apiFetch({ path: window.myData.restUrl });     // Same problem

// WRONG — using localized restUrl as path
const { restUrl } = window.pressprimer_quiz_data;
apiFetch({ path: `${restUrl}endpoint` });      // BROKEN
```

**REST namespace paths by plugin:**
- Free plugin: `/ppq/v1/*`
- Educator addon: `/ppqe/v1/*`
- School addon: `/ppqs/v1/*` (uses `/ppq/v1/*` for core endpoints)
- Enterprise addon: `/ppqe/v1/*`

**Do NOT pass `rest_url()` output to React components as an API base URL.** If localized data includes a `restUrl` field, it should only be used for reference/display, never as an `apiFetch` path.

### Report Page Anatomy (CRITICAL)

All report pages across all plugins MUST follow this exact structure. The CSS classes are defined in the free plugin's `src/reports/style.css`.

#### Required HTML Structure

```jsx
<div className="ppq-reports-container ppqe-your-report-name">
    {/* Dark header bar */}
    <div className="ppq-reports-header">
        <div className="ppq-reports-header-content">
            <Button
                type="link"
                icon={<ArrowLeftOutlined />}
                href="admin.php?page=pressprimer-quiz-reports"
                className="ppq-reports-back-link"
            >
                {__('All Reports', 'your-text-domain')}
            </Button>
            <h1>
                <SomeIcon style={{ marginRight: 12, color: '#14b8a6' }} />
                {__('Report Title', 'your-text-domain')}
            </h1>
            <p>{__('Report description.', 'your-text-domain')}</p>
        </div>
        {reportsMascot && (
            <img
                src={reportsMascot}
                alt=""
                className="ppq-reports-header-mascot"
            />
        )}
    </div>

    {/* Report content below */}
</div>
```

#### Key Rules

1. **Outer wrapper MUST include `ppq-reports-container`** — provides gray `#f0f2f5` background, min-height, padding
2. **Header uses native `<h1>` and `<p>`** — NOT Ant Design `<Typography.Title>` or `<Typography.Text>` (the header has white text on dark background; Ant Design Typography applies its own dark colors)
3. **Back link uses Ant Design `<Button type="link">`** with `className="ppq-reports-back-link"` — the CSS provides white-on-dark styling
4. **Mascot image** comes from PHP via `wp_localize_script` and must be filtered through `pressprimer_quiz_reports_header_mascot` so Enterprise white-label can replace it
5. **Header icon color** is `#14b8a6` (teal) by convention

#### Addon Report Mounting

Addon reports mount into the free plugin's Reports page via this event system:

```javascript
// In addon's index.js:
document.addEventListener('ppq-addon-report-ready', (event) => {
    if (event.detail?.reportType === 'your-report-type') {
        const mountPoint = document.getElementById('ppq-addon-report-root');
        if (!mountPoint || mountPoint.dataset.mounted === 'true') return;
        const root = createRoot(mountPoint);
        const initialData = window.your_localized_data || {};
        root.render(<YourReport initialData={initialData} />);
        mountPoint.dataset.mounted = 'true';
    }
});
```

The free plugin creates `#ppq-addon-report-root` and dispatches `ppq-addon-report-ready` with `{ reportType }` in the event detail. The addon is responsible for providing its own `.ppq-reports-container` wrapper.

#### PHP Side: Mascot URL With White-Label Support

```php
// Get mascot URL via filter so Enterprise white-label can override it.
$mascot_url = defined( 'PRESSPRIMER_QUIZ_PLUGIN_URL' )
    ? PRESSPRIMER_QUIZ_PLUGIN_URL . 'assets/images/reports-mascot.png'
    : '';
$mascot_url = apply_filters( 'pressprimer_quiz_reports_header_mascot', $mascot_url );

wp_localize_script( 'your-script-handle', 'your_localized_data', array(
    'reportsMascot' => $mascot_url,
    // ... other data
) );
```

#### CSS Key Values (from `src/reports/style.css`)

| Class | Key Properties |
|-------|---------------|
| `.ppq-reports-container` | `background: #f0f2f5; min-height: calc(100vh - 32px); padding: 24px` |
| `.ppq-reports-header` | `background: #334155; border-radius: 12px; color: #fff; display: flex` |
| `.ppq-reports-header-content` | `flex: 1; padding: 20px 0` |
| `.ppq-reports-header-mascot` | `height: 130px; width: auto; flex-shrink: 0` |
| `.ppq-reports-back-link` | `color: rgba(255,255,255,0.75); margin-bottom: 8px` |

#### Enterprise White-Label Compatibility

The Enterprise addon overrides the header background via CSS `!important` and replaces the mascot via the `pressprimer_quiz_reports_header_mascot` filter. No addon-specific code is needed — just:
1. Use the standard CSS classes above
2. Pass the mascot URL through the filter in PHP before localizing

---

## Settings Tab & React Admin Surface Conventions (CRITICAL)

These rules keep behaviour consistent across every settings tab and React admin
mount. They are established in the free plugin's `SettingsPage.jsx` and apply to
all addons. Follow them when adding any settings tab or admin React surface.

### Settings tab save behaviour

A settings tab uses **exactly one** of two save models — never leave editable
fields with no way to persist them:

1. **Batch-save (the default for core tabs).** The tab edits the shared
   `settings` state via `updateSetting`, and `SettingsPage` renders the single
   **"Save Settings"** button (disabled until `hasChanges`). Do **not** also
   save on change. These are the editable core tabs (General, Appearance, Email,
   Integrations, Advanced).

2. **Save-on-change / action tabs.** The tab persists immediately (toggles,
   per-row actions) or manages its own CRUD, and therefore **omits** the shared
   Save button. Two cases:
   - **Core read-only/action tabs** must be listed in `READ_ONLY_TABS`
     (`status`, `templates`, `data-tools`) so `SettingsPage` hides the Save
     button.
   - **Addon tabs** register with `isAddon: true` and render their own React
     into `#ppq-settings-addon-{id}`. They are responsible for their **own** save
     mechanism **and** their own user feedback.

   Any save-on-change or own-save control MUST give immediate feedback on both
   success and failure — either an Ant Design `message.success()` /
   `message.error()` toast, **or** an inline `<Alert type="success">` /
   `<Alert type="error">` banner. Both are in use (the Educator tab uses toasts;
   the License, Audit Log, and Proctoring settings tabs use inline Alerts) — pick
   one, but never leave a save with no visible result.

### Confirmation toast placement (`message.config`)

Every React **entry point** that can emit `message.*` toasts MUST configure the
global message placement so confirmations sit **below** the WordPress admin bar
(antd's default `top: 8` is hidden behind it). Put this in the entry `index.js`
(or a component guaranteed to load on mount):

```js
import { message } from 'antd';

message.config( {
	top: 50, // Position below WordPress admin bar (32px height + some padding)
	duration: 5, // Show messages for 5 seconds
	maxCount: 3, // Show max 3 messages at once
} );
```

Use these exact values — they are the ecosystem-wide convention.

### Ant Design Select in wp-admin (do NOT re-fix per surface)

WordPress `forms.css` leaks a border + blue `:focus` box-shadow into Ant Design's
Select search `<input>`, rendering an oversized offset blue box. This is reset
**once, centrally**, in the free plugin's `assets/css/admin.css` (un-scoped
`.ant-select input` reset), which loads on every `pressprimer-quiz-*` admin page
— free **and** addons. **Do not add per-component `.ant-select input` resets**;
rely on the central one.

---

## UI Component Patterns (CRITICAL)

**All addon plugins MUST follow these exact patterns for visual consistency.** These patterns are established in the free plugin and cannot be changed without updating all instances.

### Color Palette

| Use Case | Color | Example |
|----------|-------|---------|
| Primary/Active border | `#1890ff` | Selected cards, focused inputs |
| Primary/Active background | `#e6f7ff` | Selected card background |
| Default border | `#d9d9d9` | Unselected cards, inputs |
| Default background | `#fff` | Unselected cards |
| Success | `#52c41a` | Success messages, completed steps |
| Warning | `#faad14` | Warning messages |
| Error/Danger | `#ff4d4f` | Error messages, required asterisks |
| Secondary text | `#8c8c8c` | Help text, descriptions |
| WordPress admin blue | `#2271b1` | Links, active menu items |

### Radio Card Selector Pattern

Used for: Question type selection, export format selection, quiz mode selection.

Reference: `src/question-editor/components/QuestionTypeSelector.jsx`

```jsx
<Card
    hoverable
    style={{
        border: isSelected ? '2px solid #1890ff' : '1px solid #d9d9d9',
        backgroundColor: isSelected ? '#e6f7ff' : '#fff',
        cursor: 'pointer',
    }}
    onClick={() => onChange(value)}
>
    <Radio value={value} style={{ width: '100%' }}>
        <Space align="center" size={10}>
            <Icon style={{ fontSize: 24 }} />
            <div>
                <div style={{ fontWeight: 600, fontSize: 16 }}>
                    {label}
                </div>
                <Text type="secondary" style={{ fontSize: 14 }}>
                    {description}
                </Text>
            </div>
        </Space>
    </Radio>
</Card>
```

**Key values:**
- Selected: `2px solid #1890ff` border, `#e6f7ff` background
- Unselected: `1px solid #d9d9d9` border, `#fff` background
- Icon: `fontSize: 24`
- Label: `fontWeight: 600`, `fontSize: 16`
- Description: `type="secondary"`, `fontSize: 14`

### Settings Section Pattern

Used for: Settings tabs, form sections, grouped options.

Reference: `src/settings-panel/style.css`

```jsx
<div className="ppq-settings-section">
    <Title level={4} className="ppq-settings-section-title">
        {__('Section Title', 'pressprimer-quiz')}
    </Title>
    <Paragraph className="ppq-settings-section-description">
        {__('Section description text.', 'pressprimer-quiz')}
    </Paragraph>

    <div className="ppq-settings-field">
        <Form.Item label={__('Field Label', 'pressprimer-quiz')}>
            {/* Form control */}
        </Form.Item>
    </div>
</div>
```

**Key CSS:**
```css
.ppq-settings-section { margin-bottom: 32px; }
.ppq-settings-section-title {
    font-size: 16px; font-weight: 600; color: #1d2327;
    padding-bottom: 12px; border-bottom: 1px solid #f0f0f0;
}
.ppq-settings-section-description { color: #646970; font-size: 13px; }
.ppq-settings-field { margin-bottom: 20px; }
```

### Simple Radio Group (No Cards)

Used for: Settings options where card styling is overkill.

```jsx
<Radio.Group value={value} onChange={(e) => onChange(e.target.value)}>
    <Space direction="vertical">
        <Radio value="option1">{__('Option 1', 'pressprimer-quiz')}</Radio>
        <Radio value="option2">{__('Option 2', 'pressprimer-quiz')}</Radio>
    </Space>
</Radio.Group>
```

### Card Spacing

| Card Type | marginBottom |
|-----------|--------------|
| Major section card | `24px` |
| Sub-section card | `16px` |
| List item card | `12px` |

### Typography Hierarchy

| Element | Level | Font Size | Weight |
|---------|-------|-----------|--------|
| Page title | `Title level={2}` | 24px | 600 |
| Section heading | `Title level={4}` | 16px | 600 |
| Subsection | `Title level={5}` | 14px | 600 |
| Body text | `Text` | 14px | 400 |
| Help/description | `Text type="secondary"` | 13px | 400 |
| Small labels | `Text style={{ fontSize: 12 }}` | 12px | 400 |

### Button Patterns

```jsx
// Primary action (save, submit, export)
<Button type="primary" icon={<SaveOutlined />}>
    {__('Save', 'pressprimer-quiz')}
</Button>

// Secondary action (cancel, back)
<Button onClick={handleCancel}>
    {__('Cancel', 'pressprimer-quiz')}
</Button>

// Danger action (delete)
<Button danger onClick={handleDelete}>
    {__('Delete', 'pressprimer-quiz')}
</Button>

// Loading state
<Button type="primary" loading={saving}>
    {saving ? __('Saving...', 'pressprimer-quiz') : __('Save', 'pressprimer-quiz')}
</Button>
```

### Form Field Widths

| Field Type | Width |
|------------|-------|
| Short text (name) | `300px` or `style={{ width: 300 }}` |
| Long text (description) | `500px` or `maxWidth: 500` |
| Number inputs | `150px` |
| Select dropdowns | `300px` (match related text inputs) |
| Full width | `style={{ width: '100%' }}` |

### Alert/Notice Patterns

```jsx
// Info notice
<Alert type="info" message="Information" showIcon />

// Warning notice
<Alert type="warning" message="Warning" showIcon />

// Error notice
<Alert type="error" message="Error" showIcon />

// Success with description
<Alert
    type="success"
    message="Success Title"
    description="Additional details here."
    showIcon
/>
```

### Empty States

```jsx
<Empty
    description={__('No items found.', 'pressprimer-quiz')}
/>

// With action
<Empty description={__('No quizzes yet.', 'pressprimer-quiz')}>
    <Button type="primary">{__('Create Quiz', 'pressprimer-quiz')}</Button>
</Empty>
```

### Loading States

```jsx
// Full page loading
<div style={{ textAlign: 'center', padding: '48px' }}>
    <Spin size="large" />
</div>

// Inline loading
<Spin size="small" />

// Button loading (see Button Patterns above)
```

---

## File Structure

```
pressprimer-quiz/
├── assets/
│   ├── css/           # Stylesheets
│   ├── js/            # JavaScript files
│   └── images/        # Images
├── build/             # Compiled React/JS (generated)
├── blocks/            # Gutenberg blocks
├── includes/
│   ├── admin/         # Admin classes
│   ├── api/           # REST API
│   ├── blocks/        # Block registration
│   ├── database/      # Schema and migrations
│   ├── frontend/      # Frontend rendering
│   ├── integrations/  # LMS integrations
│   ├── models/        # Data models
│   ├── services/      # Business logic
│   └── utilities/     # Helper classes
├── languages/         # Translation files
├── src/               # React source files (SEE ADMIN UI SECTION)
├── vendor/            # Composer dependencies
└── .wordpress-org/    # WordPress.org assets (banners, icons, screenshots)
```

## Database

- Tables use prefix: `{wp_prefix}ppq_`
- Schema defined in: `includes/database/class-ppq-schema.php`
- Migrations in: `includes/database/class-ppq-migrator.php`
- Current DB version: Check `PRESSPRIMER_QUIZ_DB_VERSION` constant

---

## Running Code Quality Checks

```bash
# Resolve the newest Local PHP binary (never hardcode the version)
PHP=$(ls -d ~/Library/Application\ Support/Local/lightning-services/php-8.*/bin/darwin-arm64/bin/php /Applications/Local.app/Contents/Resources/extraResources/lightning-services/php-8.*/bin/darwin-arm64/bin/php 2>/dev/null | sort -V | tail -n1)

# PHP Syntax check
"$PHP" -l path/to/file.php

# PHPCS (WordPress coding standards)
"$PHP" ./vendor/bin/phpcs --standard=phpcs.xml.dist --report=full path/to/file.php

# Security-specific checks
"$PHP" ./vendor/bin/phpcs --standard=WordPress-Extra --sniffs=WordPress.Security.EscapeOutput,WordPress.Security.ValidatedSanitizedInput,WordPress.Security.NonceVerification,WordPress.DB.PreparedSQL --report=full path/to/file.php

# PHP Compatibility (7.4 - 8.5)
"$PHP" ./vendor/bin/phpcs --standard=PHPCompatibilityWP --runtime-set testVersion 7.4-8.5 --extensions=php path/to/file.php
```

---

## Building and Releasing

### Build Plugin ZIP
```bash
npm run plugin-zip
```
This creates `dist/pressprimer-quiz.zip`

### Release Process
1. Update version in `pressprimer-quiz.php` and `readme.txt`
2. Commit to `main`
3. Create tag: `git tag v1.0.1 && git push origin v1.0.1`
4. Create GitHub Release from the tag
5. Workflow automatically deploys to WordPress.org

### GitHub Actions Workflow
- Location: `.github/workflows/deploy-to-wordpress-org.yml`
- Triggers on: GitHub Release publish OR manual workflow_dispatch
- Deploys to: WordPress.org SVN (`/trunk/` and `/tags/{version}`)

---

## Branching Strategy

- `main` - Release branch, tagged versions, deploys to WordPress.org
- `develop` - Default branch for active development (work directly here)

**Note:** Feature branches (`feature/*`, `release/*`) are optional and typically not needed for solo development. Work directly on `develop` and merge to `main` when ready to release.

---

## Commit Message Conventions

Use these prefixes for commit messages:

### Changelog-Worthy (User-Facing Changes)

| Prefix | Changelog Shows As | Example |
|--------|-------------------|---------|
| `feat:` | **Added** | `feat: add user groups` |
| `fix:` | **Fixed** | `fix: correct score display` |
| `perf:` | **Improved** | `perf: speed up results loading` |
| `refactor:` | **Changed** | `refactor: simplify scoring logic` |

### Non-Changelog (Internal/Maintenance)

| Prefix | Purpose | Example |
|--------|---------|---------|
| `docs:` | Documentation changes | `docs: update readme installation steps` |
| `chore:` | Build, tooling, maintenance | `chore: bump version to 2.0.1` |
| `wip:` | Work in progress | `wip: branching logic - incomplete` |
| `test:` | Test changes only | `test: add unit tests for scoring` |
| `style:` | Code formatting only | `style: fix indentation in quiz.js` |

### Writing Good Changelog Entries

Changelog entries will be copied to Knowledge Base articles. Write them as **user-facing descriptions**:

```bash
# GOOD - User understands the benefit
git commit -m "feat: add option to require login before taking quizzes"
git commit -m "fix: timer now correctly shows warning colors at 5 and 1 minute"

# BAD - Too technical, not user-friendly
git commit -m "feat: add pressprimer_quiz_require_login option"
git commit -m "fix: apply warning/danger classes to timer container"
```

### Examples

```bash
# Feature addition (appears in changelog)
git commit -m "feat: add require login option for quizzes"

# Bug fix (appears in changelog)
git commit -m "fix: prevent duplicate quiz submissions"

# Performance improvement (appears in changelog)
git commit -m "perf: cache quiz statistics queries"

# Documentation (does NOT appear in changelog)
git commit -m "docs: update installation instructions"

# Version bump (does NOT appear in changelog)
git commit -m "chore: bump version to 2.0.1"

# Work in progress (does NOT appear in changelog)
git commit -m "wip: branching logic - question routing incomplete"
```

---

## Pre-Release Checklist

Before creating a release ZIP:

1. **Prefixes** - Search for `ppq_` in transients, wp_localize_script object names, options
2. **SQL** - No variable interpolation in ORDER BY, use `%i` for field names
3. **Escaping** - No `phpcs:ignore` for EscapeOutput, use `wp_kses()` instead
4. **Inline code** - No `<script>` or `<style>` tags in PHP
5. **External services** - All disclosed in readme.txt
6. **Prohibited files** - No `.git`, `node_modules`, test files in ZIP
7. **Heredoc** - None used anywhere
8. **Array sanitization** - All $_POST arrays sanitized element by element

---

## Important Reminders

1. **Always run PHPCS before committing** - Pre-commit hook does this automatically
2. **Test with WP_DEBUG enabled** - Catches notices and warnings
3. **Sanitize early, escape late** - Core WordPress security principle
4. **No variable interpolation in SQL** - Use placeholders exclusively
5. **4+ character prefixes** - For all global identifiers
6. **Use CSS classes instead of inline styles** - For elements that need wp_kses
7. **phpcs:ignore for escaping = REJECTION** - Always use wp_kses() instead
