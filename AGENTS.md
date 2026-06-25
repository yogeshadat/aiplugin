# Room AI Designer

A self-contained **WordPress plugin** (`room-ai-designer/`) that adds the `[room_ai_designer]`
shortcode. Visitors upload a room photo + optional reference images + a free-form text command;
the plugin forwards them to the OpenAI image-edits API (`/v1/images/edits`), stores the result in
the Media Library, and displays it. It is plain PHP + vanilla JS/CSS with **no build step, no
package manager, and no automated tests**.

## Cursor Cloud specific instructions

### Dev WordPress install
- A development WordPress lives at `~/wp` (outside the repo). It uses the **SQLite** Database
  Integration drop-in (`~/wp/wp-content/db.php`), so **no MySQL server is needed**.
- The repo plugin is symlinked into the install at `~/wp/wp-content/plugins/room-ai-designer`
  (re-created idempotently by the startup update script), so editing files in
  `/workspace/room-ai-designer/` is reflected live.
- Admin: user `admin`, password `admin123`, login at `http://localhost:8888/wp-admin`.
- Shortcode test page: `http://localhost:8888/?page_id=4`.

### Running the app (dev server)
- Start the WordPress dev server with WP-CLI's built-in PHP server (run it inside a tmux session
  so it survives the turn):
  `cd ~/wp && wp server --host=0.0.0.0 --port=8888`
- Use `wp` (WP-CLI) for admin tasks, e.g. `cd ~/wp && wp plugin list`, `wp option get ...`.

### Testing the generate flow without a real OpenAI key
- The core `POST /wp-json/room-ai/v1/generate` endpoint returns HTTP 500
  (`room_ai_designer_missing_api_key`) unless `room_ai_designer_settings['api_key']` is set, and it
  calls the real OpenAI API by default. For local end-to-end testing without a real key:
  1. A dev mu-plugin at `~/wp/wp-content/mu-plugins/room-ai-dev-mock.php` overrides the API endpoint
     (via the plugin's documented `room_ai_designer_openai_endpoint` filter) to a local mock at
     `http://127.0.0.1:9099/v1/images/edits`.
  2. The mock server lives at `~/wp-mock/server.php`; start it with
     `php -S 127.0.0.1:9099 ~/wp-mock/server.php` (in tmux). It returns an OpenAI-shaped
     `{"data":[{"b64_json": ...}]}` PNG.
  3. A dev API key is stored in options so the endpoint does not short-circuit.
  These mock files are dev-only and are NOT part of the repo plugin. To exercise the REAL OpenAI
  service, set a real key in **Settings → Room AI Designer** (or the
  `room_ai_designer_settings` option) and remove/disable the mu-plugin override.
- Quick curl smoke test:
  `curl -X POST http://localhost:8888/wp-json/room-ai/v1/generate -F "room_image=@/path/to.jpg" -F "prompt=Add curtains"`

### Lint / syntax checks
- No linter or test suite is configured. Use `php -l room-ai-designer/room-ai-designer.php` for PHP
  syntax and `node --check room-ai-designer/assets/js/room-ai-designer.js` for JS syntax.

### Gotchas
- Pretty permalinks are enabled, so plain `?page_id=` URLs 302-redirect; use `curl -L` when
  fetching pages from the shell.
- Image attachment/thumbnail generation relies on the PHP **gd** extension (installed).
- The plugin validates uploads with `is_uploaded_file()`, which works fine over the built-in
  `wp server`, but means real multipart uploads (browser or `curl -F`) are required — you cannot
  fake `$_FILES` by passing a local path.
